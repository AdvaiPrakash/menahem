<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InfluencerCommission extends Model
{
    protected $fillable = [
        'influencer_id',
        'coupon_id',
        'order_id',
        'order_amount',
        'discount_amount',
        'commission_amount',
        'status',
        'adjusted_at',
    ];

    protected function casts(): array
    {
        return [
            'order_amount' => 'float',
            'discount_amount' => 'float',
            'commission_amount' => 'float',
            'adjusted_at' => 'datetime',
        ];
    }

    public function influencer(): BelongsTo
    {
        return $this->belongsTo(Influencer::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
