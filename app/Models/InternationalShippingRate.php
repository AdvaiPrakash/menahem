<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InternationalShippingRate extends Model
{
    protected $fillable = [
        'country_code',
        'country_name',
        'shipping_rate',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'shipping_rate' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
