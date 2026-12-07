<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'movement_type',
        'previous_quantity',
        'quantity_changed',
        'updated_quantity',
        'user_id',
        'order_id',
        'purchase_id',
        'stock_adjustment_id',
        'unit_cost',
        'total_cost',
        'reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'previous_quantity' => 'integer',
            'quantity_changed' => 'integer',
            'updated_quantity' => 'integer',
            'order_id' => 'integer',
            'purchase_id' => 'integer',
            'stock_adjustment_id' => 'integer',
            'unit_cost' => 'float',
            'total_cost' => 'float',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function stockAdjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class);
    }

    public function movementTypeLabel(): string
    {
        return match ($this->movement_type) {
            'initial' => 'Initial Stock',
            'restock' => 'Stock Added',
            'purchase' => 'Purchase Entry',
            'purchase_edit' => 'Purchase Edited',
            'purchase_reversal' => 'Purchase Reversal',
            'sold' => 'Product Sold',
            'order_cancelled' => 'Order Cancelled Restock',
            'order_returned' => 'Returned Product',
            'damaged' => 'Damaged / Discarded',
            'lost' => 'Lost / Missing',
            'write_off' => 'Stock Write-off',
            'manual_adjustment' => 'Manual Adjustment',
            default => ucfirst(str_replace('_', ' ', $this->movement_type)),
        };
    }
}
