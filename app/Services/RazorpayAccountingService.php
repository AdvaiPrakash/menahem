<?php

namespace App\Services;

use App\Models\Order;
use App\Models\RazorpayTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RazorpayAccountingService
{
    public const EXPENSE_CATEGORY = 'Razorpay Payment Gateway Charges';

    /**
     * Record a Razorpay payment with pending reconciliation status when actual fee is not yet available.
     * Prevents duplicate expense records by locking on order_id / razorpay_payment_id.
     */
    public function recordPendingFromOrder(Order $order): ?RazorpayTransaction
    {
        if (! Schema::hasTable('razorpay_transactions')) {
            return null;
        }

        if ($order->payment_status !== 'paid') {
            return null;
        }

        return DB::transaction(function () use ($order): RazorpayTransaction {
            $existing = RazorpayTransaction::query()
                ->where('order_id', $order->id)
                ->when($order->razorpay_payment_id, static fn ($q, $pid) => $q->orWhere('razorpay_payment_id', $pid))
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $orderAmount = round((float) $order->grand_total, 2);

            return RazorpayTransaction::create([
                'order_id' => $order->id,
                'razorpay_payment_id' => $order->razorpay_payment_id ?: null,
                'payment_date' => $order->paid_at ?: now(),
                'expense_category' => self::EXPENSE_CATEGORY,
                'order_amount' => $orderAmount,
                'gateway_fee' => 0.0,
                'gateway_tax' => 0.0,
                'total_deduction' => 0.0,
                'settlement_adjustment' => 0.0,
                'net_settlement_amount' => $orderAmount,
                'reconciliation_status' => 'pending',
            ]);
        });
    }

    /**
     * Reconcile using actual Razorpay payment entity payload (fee and tax in paise).
     * Note: Razorpay's `fee` in paise already includes `tax` in paise.
     *
     * @param  array<string, mixed>  $paymentEntity
     */
    public function reconcileFromRazorpayPaymentEntity(Order $order, array $paymentEntity): ?RazorpayTransaction
    {
        if (! Schema::hasTable('razorpay_transactions')) {
            return null;
        }

        if (! isset($paymentEntity['fee'])) {
            return $this->recordPendingFromOrder($order);
        }

        $totalDeduction = round(((float) $paymentEntity['fee']) / 100.0, 2);
        $gatewayTax = round(((float) ($paymentEntity['tax'] ?? 0)) / 100.0, 2);
        $gatewayFee = round(max(0.0, $totalDeduction - $gatewayTax), 2);

        return $this->reconcileTransaction($order, [
            'razorpay_payment_id' => $paymentEntity['id'] ?? $order->razorpay_payment_id,
            'gateway_fee' => $gatewayFee,
            'gateway_tax' => $gatewayTax,
            'settlement_id' => $paymentEntity['settlement_id'] ?? null,
            'settlement_adjustment' => 0.0,
            'notes' => 'Reconciled from Razorpay payment payload.',
        ]);
    }

    /**
     * Reconcile or update a Razorpay transaction with actual gateway deductions and settlement info.
     * Enforces: Customer Payment Amount - Actual Gateway Deductions (- Adjustments) = Net Settlement Amount.
     *
     * @param  array<string, mixed>  $data
     */
    public function reconcileTransaction(Order $order, array $data): RazorpayTransaction
    {
        return DB::transaction(function () use ($order, $data): RazorpayTransaction {
            $paymentId = $data['razorpay_payment_id'] ?? $order->razorpay_payment_id;

            $tx = RazorpayTransaction::query()
                ->where('order_id', $order->id)
                ->when($paymentId, static fn ($q, $pid) => $q->orWhere('razorpay_payment_id', $pid))
                ->lockForUpdate()
                ->first();

            $orderAmount = round((float) $order->grand_total, 2);
            $gatewayFee = round((float) ($data['gateway_fee'] ?? 0), 2);
            $gatewayTax = round((float) ($data['gateway_tax'] ?? 0), 2);
            $totalDeduction = round($gatewayFee + $gatewayTax, 2);
            $adjustment = round((float) ($data['settlement_adjustment'] ?? 0), 2);
            $netSettlement = round($orderAmount - $totalDeduction - $adjustment, 2);

            $payload = [
                'order_id' => $order->id,
                'razorpay_payment_id' => $paymentId ?: null,
                'payment_date' => $order->paid_at ?: now(),
                'expense_category' => self::EXPENSE_CATEGORY,
                'order_amount' => $orderAmount,
                'gateway_fee' => $gatewayFee,
                'gateway_tax' => $gatewayTax,
                'total_deduction' => $totalDeduction,
                'settlement_adjustment' => $adjustment,
                'net_settlement_amount' => $netSettlement,
                'settlement_id' => ! empty($data['settlement_id']) ? trim((string) $data['settlement_id']) : ($tx?->settlement_id),
                'reconciliation_status' => 'reconciled',
                'reconciled_at' => now(),
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : ($tx?->notes),
            ];

            if ($tx) {
                $tx->update($payload);

                return $tx->fresh();
            }

            return RazorpayTransaction::create($payload);
        });
    }
}
