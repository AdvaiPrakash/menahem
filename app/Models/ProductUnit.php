<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProductUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'purchase_id',
        'purchase_item_id',
        'unit_code',
        'status',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    /**
     * Generate a guaranteed-unique unit identification code.
     */
    public static function generateUniqueCode(int $productId): string
    {
        do {
            $code = sprintf('MNH-U-%d-%s', $productId, strtoupper(Str::random(8)));
        } while (static::where('unit_code', $code)->exists());

        return $code;
    }
}
