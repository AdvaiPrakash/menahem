<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'gst_number',
        'address',
        'phone',
    ];

    /**
     * Purchases recorded from this vendor.
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class)->latest('purchase_date');
    }
}
