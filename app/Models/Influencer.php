<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Influencer extends Model
{
    protected $fillable = [
        'name',
        'contact_info',
        'coupon_id',
        'commission_type',
        'commission_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'commission_rate' => 'float',
            'is_active' => 'boolean',
        ];
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function commissions(): HasMany
    {
        return $this->hasMany(InfluencerCommission::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(InfluencerPayment::class);
    }
}
