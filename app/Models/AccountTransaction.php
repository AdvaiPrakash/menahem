<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'entry_group_id',
        'transaction_date',
        'reference_number',
        'source_type',
        'source_id',
        'account_name',
        'account_type',
        'entry_type',
        'debit_amount',
        'credit_amount',
        'payment_method',
        'description',
        'notes',
        'is_reversal',
        'reversed_entry_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'debit_amount' => 'float',
            'credit_amount' => 'float',
            'is_reversal' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
