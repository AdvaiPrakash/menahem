<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class OrderPaymentCompletionService
{
    public function __construct(
        protected RazorpayService $razorpayService,
        protected CouponService $couponService,
        protected StockService $stockService,
        protected InvoiceService $invoiceService,
        protected CustomerLeadService $leadService,
        protected InfluencerCommissionService $influencerCommissionService,
        protected RazorpayAccountingService $razorpayAccountingService,
        protected OrderEmailService $orderEmailService,
    ) {}

    /**
     * Atomically mark an order as paid and run all post-payment side effects exactly once.
     *
     * @param  array<string, mixed>  $paymentEntity
     */
    public function completePaidOrder(
        Order $order,
        ?string $razorpayPaymentId = null,
        ?string $razorpaySignature = null,
        bool $isSimulated = false,
        array $paymentEntity = [],
    ): Order {
        return DB::transaction(function () use ($order, $razorpayPaymentId, $razorpaySignature, $isSimulated, $paymentEntity): Order {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->isPaid()) {
                // If webhook arrives after callback with fee details, reconcile fees idempotently
                if (! empty($paymentEntity) && isset($paymentEntity['fee'])) {
                    $this->razorpayAccountingService->reconcileFromRazorpayPaymentEntity($lockedOrder, $paymentEntity);
                }

                return $lockedOrder;
            }

            $sanitizedDetails = ! empty($paymentEntity)
                ? $this->razorpayService->sanitizePaymentDetails($paymentEntity)
                : ($lockedOrder->payment_details ?? null);

            $paymentMethod = $this->razorpayService->formatPaymentMethod($paymentEntity, $isSimulated);

            $lockedOrder->update([
                'payment_status' => 'paid',
                'order_status' => 'confirmed',
                'is_simulated_payment' => $isSimulated,
                'payment_method' => $paymentMethod,
                'payment_details' => $sanitizedDetails,
                'razorpay_payment_id' => $razorpayPaymentId ?: $lockedOrder->razorpay_payment_id,
                'razorpay_signature' => $razorpaySignature ?: $lockedOrder->razorpay_signature,
                'paid_at' => $lockedOrder->paid_at ?: Carbon::now(),
            ]);

            if ($lockedOrder->coupon) {
                $this->couponService->incrementUsage($lockedOrder->coupon);
            }

            $this->influencerCommissionService->syncOrderStatus($lockedOrder);

            if (! empty($paymentEntity) && isset($paymentEntity['fee'])) {
                $this->razorpayAccountingService->reconcileFromRazorpayPaymentEntity($lockedOrder, $paymentEntity);
            } else {
                $this->razorpayAccountingService->recordPendingFromOrder($lockedOrder);
            }

            $this->stockService->deductStockForOrder($lockedOrder);
            $this->invoiceService->generateForOrder($lockedOrder);
            $this->leadService->recordLeadFromOrder($lockedOrder);
            $this->orderEmailService->sendNewOrderAdminNotification($lockedOrder);

            return $lockedOrder->fresh();
        });
    }

    /**
     * Record a failed payment attempt on an unpaid order without overwriting an already-paid order.
     */
    public function markFailed(Order $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason): void {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();

            if (! $lockedOrder || $lockedOrder->isPaid() || $lockedOrder->isCancelled()) {
                return;
            }

            $lockedOrder->update([
                'payment_status' => 'failed',
                'notes' => mb_substr($reason, 0, 500),
            ]);
        });
    }
}
