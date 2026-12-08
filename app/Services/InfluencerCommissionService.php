<?php

namespace App\Services;

use App\Models\Influencer;
use App\Models\InfluencerCommission;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InfluencerCommissionService
{
    /**
     * Synchronize influencer commission attribution for an order without creating duplicates.
     */
    public function syncOrderStatus(Order $order): void
    {
        if (! Schema::hasTable('influencers') || ! Schema::hasTable('influencer_commissions')) {
            return;
        }

        if (empty($order->coupon_id)) {
            return;
        }

        $influencer = Influencer::where('coupon_id', $order->coupon_id)->first();
        if (! $influencer) {
            return;
        }

        $isCancelledOrRefunded = in_array($order->order_status, ['cancelled', 'refunded', 'failed'], true)
            || in_array($order->payment_status, ['refunded', 'failed'], true);
        $isPaidAndValid = $order->payment_status === 'paid' && ! $isCancelledOrRefunded;

        DB::transaction(function () use ($order, $influencer, $isCancelledOrRefunded, $isPaidAndValid): void {
            $existing = InfluencerCommission::where('order_id', $order->id)->lockForUpdate()->first();

            if ($existing) {
                if ($isCancelledOrRefunded && ! in_array($existing->status, ['cancelled', 'refunded'], true)) {
                    $newStatus = ($order->order_status === 'refunded' || $order->payment_status === 'refunded')
                        ? 'refunded'
                        : 'cancelled';

                    $existing->update([
                        'status' => $newStatus,
                        'commission_amount' => 0.0,
                        'adjusted_at' => now(),
                    ]);
                } elseif ($isPaidAndValid && $existing->status !== 'eligible' && $influencer->is_active) {
                    $existing->update([
                        'status' => 'eligible',
                        'order_amount' => round((float) $order->grand_total, 2),
                        'discount_amount' => round((float) $order->discount_amount, 2),
                        'commission_amount' => $this->calculateCommissionAmount($influencer, (float) $order->grand_total),
                        'adjusted_at' => null,
                    ]);
                }

                return;
            }

            if (! $isPaidAndValid || ! $influencer->is_active) {
                return;
            }

            InfluencerCommission::create([
                'influencer_id' => $influencer->id,
                'coupon_id' => $influencer->coupon_id,
                'order_id' => $order->id,
                'order_amount' => round((float) $order->grand_total, 2),
                'discount_amount' => round((float) $order->discount_amount, 2),
                'commission_amount' => $this->calculateCommissionAmount($influencer, (float) $order->grand_total),
                'status' => 'eligible',
            ]);
        });
    }

    public function calculateCommissionAmount(Influencer $influencer, float $orderAmount): float
    {
        if ($orderAmount <= 0 || $influencer->commission_rate <= 0) {
            return 0.0;
        }

        if ($influencer->commission_type === 'fixed') {
            return round((float) $influencer->commission_rate, 2);
        }

        return round(($orderAmount * (float) $influencer->commission_rate) / 100.0, 2);
    }

    /**
     * Compute distinct usage, sales, and commission metrics for an influencer.
     *
     * @return array<string, int|float>
     */
    public function getInfluencerSummary(Influencer $influencer, ?string $fromDate = null, ?string $toDate = null): array
    {
        $ordersQuery = Order::query()->where('coupon_id', $influencer->coupon_id);
        $commissionsQuery = $influencer->commissions();
        $paymentsQuery = $influencer->payments();

        if ($fromDate) {
            $ordersQuery->whereDate('created_at', '>=', $fromDate);
            $commissionsQuery->whereDate('created_at', '>=', $fromDate);
            $paymentsQuery->whereDate('payment_date', '>=', $fromDate);
        }
        if ($toDate) {
            $ordersQuery->whereDate('created_at', '<=', $toDate);
            $commissionsQuery->whereDate('created_at', '<=', $toDate);
            $paymentsQuery->whereDate('payment_date', '<=', $toDate);
        }

        $orders = $ordersQuery->get(['id', 'customer_phone', 'customer_email', 'grand_total', 'discount_amount', 'payment_status', 'order_status']);

        $uniqueCustomers = $orders
            ->map(static fn (Order $o): string => strtolower(trim((string) ($o->customer_phone ?: $o->customer_email ?: $o->id))))
            ->unique()
            ->count();

        $totalUsageCount = $orders->count();

        $successfulOrdersCollection = $orders->filter(static function (Order $o): bool {
            return $o->payment_status === 'paid'
                && ! in_array($o->order_status, ['cancelled', 'refunded', 'failed'], true);
        });

        $successfulOrders = $successfulOrdersCollection->count();
        $totalSalesAmount = round((float) $successfulOrdersCollection->sum('grand_total'), 2);
        $totalDiscountGiven = round((float) $orders->sum('discount_amount'), 2);

        $eligibleCommissions = (clone $commissionsQuery)->where('status', 'eligible')->get();
        $totalEligibleSales = round((float) $eligibleCommissions->sum('order_amount'), 2);
        $totalCommission = round((float) $eligibleCommissions->sum('commission_amount'), 2);
        $paidCommission = round((float) $paymentsQuery->sum('amount'), 2);
        $pendingCommission = max(0.0, round($totalCommission - $paidCommission, 2));

        return [
            'unique_customers' => $uniqueCustomers,
            'total_usage_count' => $totalUsageCount,
            'successful_orders' => $successfulOrders,
            'total_sales_amount' => $totalSalesAmount,
            'total_discount_given' => $totalDiscountGiven,
            'total_eligible_sales' => $totalEligibleSales,
            'total_commission' => $totalCommission,
            'paid_commission' => $paidCommission,
            'pending_commission' => $pendingCommission,
        ];
    }
}
