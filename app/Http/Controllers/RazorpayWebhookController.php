<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\CustomerLeadService;
use App\Services\InfluencerCommissionService;
use App\Services\InvoiceService;
use App\Services\RazorpayAccountingService;
use App\Services\RazorpayService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RazorpayWebhookController extends Controller
{
    public function __construct(
        protected RazorpayService $razorpayService,
        protected StockService $stockService,
        protected InvoiceService $invoiceService,
        protected CustomerLeadService $leadService
    ) {}

    /**
     * Handle incoming Razorpay Webhook notifications.
     */
    public function handle(Request $request): JsonResponse
    {
        $signature = $request->header('X-Razorpay-Signature');
        $rawPayload = $request->getContent();

        if (empty($signature) || ! $this->razorpayService->verifyWebhookSignature($rawPayload, $signature)) {
            Log::warning('Razorpay webhook invalid signature attempt.');

            return response()->json(['status' => 'invalid_signature'], 400);
        }

        $data = json_decode($rawPayload, true);
        $event = $data['event'] ?? '';
        $payload = $data['payload'] ?? [];

        Log::info("Razorpay webhook event received: {$event}");

        if ($event === 'payment.captured' || $event === 'order.paid') {
            $paymentEntity = $payload['payment']['entity'] ?? [];
            $razorpayOrderId = $paymentEntity['order_id'] ?? null;
            $razorpayPaymentId = $paymentEntity['id'] ?? null;

            if ($razorpayOrderId) {
                $order = Order::where('razorpay_order_id', $razorpayOrderId)->first();

                if ($order && ! $order->isPaid()) {
                    $paidPaise = isset($paymentEntity['amount']) ? (int) $paymentEntity['amount'] : null;
                    $expectedPaise = (int) round($order->grand_total * 100);
                    $currency = strtoupper((string) ($paymentEntity['currency'] ?? $order->currency ?? 'INR'));

                    if (($paidPaise !== null && $paidPaise < $expectedPaise) || $currency !== strtoupper((string) ($order->currency ?: 'INR'))) {
                        Log::warning('Razorpay webhook amount or currency mismatch.', [
                            'order_number' => $order->order_number,
                            'expected_paise' => $expectedPaise,
                            'paid_paise' => $paidPaise,
                            'currency' => $currency,
                        ]);

                        return response()->json(['status' => 'amount_mismatch'], 400);
                    }

                    DB::transaction(function () use ($order, $razorpayPaymentId, $paymentEntity) {
                        $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
                        if (! $lockedOrder || $lockedOrder->isPaid()) {
                            return;
                        }

                        $lockedOrder->update([
                            'payment_status' => 'paid',
                            'order_status' => 'confirmed',
                            'razorpay_payment_id' => $razorpayPaymentId ?: $lockedOrder->razorpay_payment_id,
                            'paid_at' => Carbon::now(),
                        ]);

                        if ($lockedOrder->coupon) {
                            $lockedOrder->coupon->increment('used_count');
                        }

                        $this->stockService->deductStockForOrder($lockedOrder);
                        $this->invoiceService->generateForOrder($lockedOrder);
                        $this->leadService->recordLeadFromOrder($lockedOrder);
                        app(InfluencerCommissionService::class)->syncOrderStatus($lockedOrder);
                        app(RazorpayAccountingService::class)->reconcileFromRazorpayPaymentEntity($lockedOrder, $paymentEntity);
                    });
                }
            }
        } elseif ($event === 'payment.failed') {
            $paymentEntity = $payload['payment']['entity'] ?? [];
            $razorpayOrderId = $paymentEntity['order_id'] ?? null;

            if ($razorpayOrderId) {
                $order = Order::where('razorpay_order_id', $razorpayOrderId)->first();
                if ($order && ! $order->isPaid()) {
                    $order->update([
                        'payment_status' => 'failed',
                        'notes' => 'Payment failed via webhook notification: '.($paymentEntity['error_description'] ?? 'Unknown error'),
                    ]);
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
