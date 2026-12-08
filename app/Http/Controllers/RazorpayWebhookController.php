<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderPaymentCompletionService;
use App\Services\RazorpayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RazorpayWebhookController extends Controller
{
    public function __construct(
        protected RazorpayService $razorpayService,
        protected OrderPaymentCompletionService $paymentCompletionService,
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

        $eventId = trim((string) $request->header('X-Razorpay-Event-Id', ''));
        if ($eventId !== '' && ! Cache::add("razorpay_webhook_event:{$eventId}", true, now()->addDays(3))) {
            return response()->json(['status' => 'duplicate_ignored']);
        }

        $data = json_decode($rawPayload, true);
        if (! is_array($data)) {
            return response()->json(['status' => 'invalid_payload'], 400);
        }

        $event = (string) ($data['event'] ?? '');
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];

        Log::info("Razorpay webhook event received: {$event}", array_filter([
            'event_id' => $eventId ?: null,
        ]));

        if ($event === 'payment.captured' || $event === 'order.paid') {
            $paymentEntity = is_array($payload['payment']['entity'] ?? null) ? $payload['payment']['entity'] : [];
            $razorpayOrderId = $paymentEntity['order_id'] ?? ($payload['order']['entity']['id'] ?? null);
            $razorpayPaymentId = $paymentEntity['id'] ?? null;

            if ($razorpayOrderId) {
                $order = Order::where('razorpay_order_id', $razorpayOrderId)->first();

                if ($order) {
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

                    $this->paymentCompletionService->completePaidOrder(
                        $order,
                        $razorpayPaymentId ? (string) $razorpayPaymentId : null,
                        null,
                        false,
                        $paymentEntity,
                    );
                }
            }
        } elseif ($event === 'payment.failed') {
            $paymentEntity = is_array($payload['payment']['entity'] ?? null) ? $payload['payment']['entity'] : [];
            $razorpayOrderId = $paymentEntity['order_id'] ?? null;

            if ($razorpayOrderId) {
                $order = Order::where('razorpay_order_id', $razorpayOrderId)->first();
                if ($order) {
                    $errorDesc = (string) ($paymentEntity['error_description'] ?? 'Unknown error');
                    $this->paymentCompletionService->markFailed(
                        $order,
                        'Payment failed via webhook notification: '.$errorDesc
                    );
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }
}
