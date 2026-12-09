<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'user_id',
        'customer_type',
        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_address',
        'billing_address',
        'customer_gstin',
        'subtotal',
        'coupon_id',
        'coupon_code',
        'discount_amount',
        'taxable_amount',
        'cgst_amount',
        'sgst_amount',
        'igst_amount',
        'total_tax',
        'shipping_fee',
        'gateway_fee',
        'grand_total',
        'currency',
        'payment_status',
        'order_status',
        'billing_type',
        'payment_method',
        'is_simulated_payment',
        'payment_details',
        'razorpay_order_id',
        'razorpay_payment_id',
        'razorpay_signature',
        'paid_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'shipping_address' => 'array',
            'billing_address' => 'array',
            'payment_details' => 'array',
            'is_simulated_payment' => 'boolean',
            'subtotal' => 'float',
            'discount_amount' => 'float',
            'taxable_amount' => 'float',
            'cgst_amount' => 'float',
            'sgst_amount' => 'float',
            'igst_amount' => 'float',
            'total_tax' => 'float',
            'shipping_fee' => 'float',
            'gateway_fee' => 'float',
            'grand_total' => 'float',
            'paid_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isCancelled(): bool
    {
        return $this->order_status === 'cancelled';
    }

    public function isSimulatedPayment(): bool
    {
        return (bool) $this->is_simulated_payment
            || str_starts_with((string) $this->razorpay_order_id, 'order_sim_')
            || str_starts_with((string) $this->razorpay_payment_id, 'pay_sim_')
            || str_contains(strtolower((string) $this->payment_method), 'simulated');
    }

    public function resolvedBillingType(): string
    {
        if (in_array($this->billing_type, ['walk_in', 'manual_order', 'website'], true)) {
            return (string) $this->billing_type;
        }

        $mode = (string) ($this->shipping_address['billing_mode'] ?? '');
        if ($mode === 'walk_in' || str_starts_with(strtolower((string) $this->customer_email), 'walkin+')) {
            return 'walk_in';
        }

        if ($mode === 'manual_order') {
            return 'manual_order';
        }

        return 'website';
    }

    public function isWalkIn(): bool
    {
        return $this->resolvedBillingType() === 'walk_in';
    }

    public function billingTypeLabel(): string
    {
        return match ($this->resolvedBillingType()) {
            'walk_in' => 'Walk-in Purchase',
            'manual_order' => 'Manual Order',
            default => 'Website Order',
        };
    }

    /**
     * Return non-zero split payment entries only when at least two distinct payment methods received funds.
     *
     * @return array<int, array{method: string, amount: float}>
     */
    public function splitPaymentBreakdown(): array
    {
        if (! is_array($this->payment_details) || ! array_is_list($this->payment_details)) {
            return [];
        }

        $entries = [];
        foreach ($this->payment_details as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $method = trim((string) ($entry['method'] ?? ''));
            $amount = round((float) ($entry['amount'] ?? 0), 2);
            if ($method === '' || $amount <= 0.0) {
                continue;
            }
            $entries[] = [
                'method' => $method,
                'amount' => $amount,
            ];
        }

        if (count($entries) < 2) {
            return [];
        }

        return $entries;
    }
}
