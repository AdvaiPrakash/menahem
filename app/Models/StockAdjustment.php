<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StockAdjustment extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference_number',
        'product_id',
        'adjustment_type',
        'quantity_changed',
        'unit_cost',
        'financial_impact',
        'adjustment_date',
        'reason',
        'notes',
        'user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity_changed' => 'integer',
            'unit_cost' => 'float',
            'financial_impact' => 'float',
            'adjustment_date' => 'date',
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

    public function expense(): HasOne
    {
        return $this->hasOne(Expense::class);
    }

    public function typeLabel(): string
    {
        return match ($this->adjustment_type) {
            'damaged' => 'Damaged Stock',
            'lost' => 'Lost / Missing',
            'write_off' => 'Write-off',
            'manual_add' => 'Manual Addition',
            'manual_reduce' => 'Manual Reduction',
            'restock' => 'Restock',
            'returned' => 'Returned Stock',
            default => ucfirst(str_replace('_', ' ', $this->adjustment_type)),
        };
    }

    public function isLossType(): bool
    {
        return in_array($this->adjustment_type, ['damaged', 'lost', 'write_off'], true);
    }
}
