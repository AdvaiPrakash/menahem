<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference_number',
        'purchase_id',
        'stock_adjustment_id',
        'expense_type',
        'category',
        'description',
        'amount',
        'expense_date',
        'payment_method',
        'status',
        'notes',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'expense_date' => 'date',
        ];
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function stockAdjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isVoided(): bool
    {
        return $this->status === 'voided';
    }

    /**
     * Operating expenses and inventory write-offs count as P&L expenses.
     * Inventory acquisition records are tracked separately to avoid double counting.
     */
    public function isInventoryPurchase(): bool
    {
        return $this->expense_type === 'inventory_purchase';
    }
}
