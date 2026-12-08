<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RazorpayTransaction extends Model
{
    protected $fillable = [
        'order_id',
        'razorpay_payment_id',
        'payment_date',
        'expense_category',
        'order_amount',
        'gateway_fee',
        'gateway_tax',
        'total_deduction',
        'settlement_adjustment',
        'net_settlement_amount',
        'settlement_id',
        'reconciliation_status',
        'reconciled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'datetime',
            'order_amount' => 'float',
            'gateway_fee' => 'float',
            'gateway_tax' => 'float',
            'total_deduction' => 'float',
            'settlement_adjustment' => 'float',
            'net_settlement_amount' => 'float',
            'reconciled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
