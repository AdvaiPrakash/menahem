<?php

namespace App\Services;

use App\Models\AccountTransaction;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountingService
{
    /**
     * Post a balanced set of debit and credit ledger lines inside a transaction.
     *
     * @param  array<int, array{account_name: string, account_type: string, entry_type: string, amount: float, payment_method?: ?string, description: string, notes?: ?string}>  $lines
     */
    public function postEntryGroup(
        string $transactionDate,
        string $referenceNumber,
        string $sourceType,
        ?int $sourceId,
        array $lines,
        ?int $userId = null,
        bool $isReversal = false,
        ?int $reversedEntryId = null
    ): string {
        $groupId = (string) Str::uuid();

        DB::transaction(function () use ($groupId, $transactionDate, $referenceNumber, $sourceType, $sourceId, $lines, $userId, $isReversal, $reversedEntryId): void {
            foreach ($lines as $line) {
                $amount = round((float) ($line['amount'] ?? 0), 2);
                if ($amount <= 0) {
                    continue;
                }

                $isDebit = $line['entry_type'] === 'debit';

                AccountTransaction::create([
                    'entry_group_id' => $groupId,
                    'transaction_date' => $transactionDate,
                    'reference_number' => $referenceNumber,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'account_name' => $line['account_name'],
                    'account_type' => $line['account_type'],
                    'entry_type' => $line['entry_type'],
                    'debit_amount' => $isDebit ? $amount : 0,
                    'credit_amount' => $isDebit ? 0 : $amount,
                    'payment_method' => $line['payment_method'] ?? null,
                    'description' => $line['description'],
                    'notes' => $line['notes'] ?? null,
                    'is_reversal' => $isReversal,
                    'reversed_entry_id' => $reversedEntryId,
                    'created_by' => $userId,
                ]);
            }
        });

        return $groupId;
    }

    /**
     * Reverse all active (un-reversed) ledger entries for a given source.
     *
     * @param  array<int, string>  $sourceTypes
     */
    public function reverseSourceEntries(
        array $sourceTypes,
        int $sourceId,
        string $reversalSourceType,
        string $reason,
        ?int $userId = null,
        ?string $transactionDate = null
    ): void {
        DB::transaction(function () use ($sourceTypes, $sourceId, $reversalSourceType, $reason, $userId, $transactionDate): void {
            $alreadyReversedIds = AccountTransaction::where('source_id', $sourceId)
                ->whereNotNull('reversed_entry_id')
                ->pluck('reversed_entry_id')
                ->all();

            $activeEntries = AccountTransaction::whereIn('source_type', $sourceTypes)
                ->where('source_id', $sourceId)
                ->where('is_reversal', false)
                ->when(! empty($alreadyReversedIds), fn ($q) => $q->whereNotIn('id', $alreadyReversedIds))
                ->get();

            if ($activeEntries->isEmpty()) {
                return;
            }

            $groupId = (string) Str::uuid();
            $date = $transactionDate ?? Carbon::now()->toDateString();

            foreach ($activeEntries as $orig) {
                $isOrigDebit = $orig->entry_type === 'debit';
                $amount = $isOrigDebit ? (float) $orig->debit_amount : (float) $orig->credit_amount;

                AccountTransaction::create([
                    'entry_group_id' => $groupId,
                    'transaction_date' => $date,
                    'reference_number' => $orig->reference_number.'-REV',
                    'source_type' => $reversalSourceType,
                    'source_id' => $sourceId,
                    'account_name' => $orig->account_name,
                    'account_type' => $orig->account_type,
                    'entry_type' => $isOrigDebit ? 'credit' : 'debit',
                    'debit_amount' => $isOrigDebit ? 0 : $amount,
                    'credit_amount' => $isOrigDebit ? $amount : 0,
                    'payment_method' => $orig->payment_method,
                    'description' => "Reversal: {$orig->description} ({$reason})",
                    'notes' => $reason,
                    'is_reversal' => true,
                    'reversed_entry_id' => $orig->id,
                    'created_by' => $userId,
                ]);
            }
        });
    }

    /**
     * Record sale revenue and cash/bank receipt for an active paid order (idempotent).
     */
    public function recordSaleForOrder(Order $order, ?int $userId = null): void
    {
        if ($order->isCancelled() || ! $order->isPaid() || (float) $order->grand_total <= 0) {
            return;
        }

        $exists = AccountTransaction::where('source_type', 'order')
            ->where('source_id', $order->id)
            ->where('is_reversal', false)
            ->exists();

        if ($exists) {
            return;
        }

        $date = ($order->paid_at ?? $order->created_at ?? Carbon::now())->toDateString();
        $amount = round((float) $order->grand_total, 2);
        $method = $order->payment_method ?: 'Razorpay';

        $this->postEntryGroup(
            transactionDate: $date,
            referenceNumber: (string) $order->order_number,
            sourceType: 'order',
            sourceId: $order->id,
            lines: [
                [
                    'account_name' => 'Cash / Bank',
                    'account_type' => 'asset',
                    'entry_type' => 'debit',
                    'amount' => $amount,
                    'payment_method' => $method,
                    'description' => "Sale Receipt — Order #{$order->order_number} ({$order->customer_name})",
                ],
                [
                    'account_name' => 'Sales Revenue',
                    'account_type' => 'revenue',
                    'entry_type' => 'credit',
                    'amount' => $amount,
                    'payment_method' => $method,
                    'description' => "Sales Revenue — Order #{$order->order_number} ({$order->customer_name})",
                ],
            ],
            userId: $userId ?? $order->user_id
        );
    }

    /**
     * Reverse sale ledger entries when an order is cancelled or refunded.
     */
    public function reverseSaleForOrder(Order $order, string $reason = 'Order cancelled', ?int $userId = null): void
    {
        $this->reverseSourceEntries(
            sourceTypes: ['order'],
            sourceId: $order->id,
            reversalSourceType: 'order_cancellation',
            reason: $reason,
            userId: $userId
        );
    }

    /**
     * Idempotently backfill existing paid orders into the accounting ledger.
     */
    public function syncExistingOrders(): void
    {
        $recordedOrderIds = AccountTransaction::where('source_type', 'order')
            ->where('is_reversal', false)
            ->pluck('source_id')
            ->all();

        $orders = Order::where('order_status', '!=', 'cancelled')
            ->where('payment_status', 'paid')
            ->when(! empty($recordedOrderIds), fn ($q) => $q->whereNotIn('id', $recordedOrderIds))
            ->get();

        foreach ($orders as $order) {
            $this->recordSaleForOrder($order);
        }
    }

    /**
     * Record a new purchase entry in the accounting ledger and expenses table.
     */
    public function recordPurchase(Purchase $purchase, ?int $userId = null): void
    {
        $this->postPurchaseLedgerEntries($purchase, 'purchase', $userId);
        $this->syncPurchaseExpenseRecord($purchase, $userId);
    }

    /**
     * Update accounting when an existing purchase entry is edited (reverses old + posts new, no duplicate expense).
     */
    public function updatePurchaseAccounting(Purchase $purchase, ?int $userId = null): void
    {
        $this->reverseSourceEntries(
            sourceTypes: ['purchase', 'purchase_edit'],
            sourceId: $purchase->id,
            reversalSourceType: 'purchase_edit',
            reason: "Purchase #{$purchase->reference_number} edited",
            userId: $userId,
            transactionDate: $purchase->purchase_date?->toDateString()
        );

        $this->postPurchaseLedgerEntries($purchase, 'purchase_edit', $userId);
        $this->syncPurchaseExpenseRecord($purchase, $userId);
    }

    /**
     * Reverse accounting entries and void expense record when a purchase is cancelled.
     */
    public function cancelPurchaseAccounting(Purchase $purchase, string $reason, ?int $userId = null): void
    {
        $this->reverseSourceEntries(
            sourceTypes: ['purchase', 'purchase_edit'],
            sourceId: $purchase->id,
            reversalSourceType: 'purchase_cancellation',
            reason: $reason,
            userId: $userId
        );

        Expense::where('purchase_id', $purchase->id)->update([
            'status' => 'voided',
            'updated_by' => $userId,
            'notes' => trim(($purchase->expense?->notes ? $purchase->expense->notes."\n" : '')."[Voided: {$reason}]"),
        ]);
    }

    /**
     * Record a manual operating expense in the ledger.
     */
    public function recordManualExpense(Expense $expense, ?int $userId = null): void
    {
        $this->postEntryGroup(
            transactionDate: $expense->expense_date->toDateString(),
            referenceNumber: $expense->reference_number,
            sourceType: 'expense',
            sourceId: $expense->id,
            lines: [
                [
                    'account_name' => "Operating Expense — {$expense->category}",
                    'account_type' => 'expense',
                    'entry_type' => 'debit',
                    'amount' => (float) $expense->amount,
                    'payment_method' => $expense->payment_method,
                    'description' => $expense->description,
                    'notes' => $expense->notes,
                ],
                [
                    'account_name' => 'Cash / Bank',
                    'account_type' => 'asset',
                    'entry_type' => 'credit',
                    'amount' => (float) $expense->amount,
                    'payment_method' => $expense->payment_method,
                    'description' => "Expense Payment ({$expense->category}): {$expense->description}",
                    'notes' => $expense->notes,
                ],
            ],
            userId: $userId
        );
    }

    /**
     * Void a manual expense with a reversal entry.
     */
    public function voidManualExpense(Expense $expense, string $reason, ?int $userId = null): void
    {
        $this->reverseSourceEntries(
            sourceTypes: ['expense', 'expense_edit'],
            sourceId: $expense->id,
            reversalSourceType: 'expense_void',
            reason: $reason,
            userId: $userId
        );

        $expense->update([
            'status' => 'voided',
            'updated_by' => $userId,
        ]);
    }

    /**
     * Record financial impact of a stock adjustment (damage, loss, write-off, or manual adjustment).
     */
    public function recordStockAdjustmentAccounting(StockAdjustment $adjustment, ?int $userId = null): void
    {
        $impact = round((float) $adjustment->financial_impact, 2);
        if ($impact <= 0) {
            return;
        }

        $date = $adjustment->adjustment_date->toDateString();
        $productName = $adjustment->product?->name ?? "Product #{$adjustment->product_id}";

        if ($adjustment->quantity_changed < 0) {
            // Inventory Loss / Write-off
            $this->postEntryGroup(
                transactionDate: $date,
                referenceNumber: $adjustment->reference_number,
                sourceType: 'stock_adjustment',
                sourceId: $adjustment->id,
                lines: [
                    [
                        'account_name' => 'Inventory Loss / Write-off',
                        'account_type' => 'expense',
                        'entry_type' => 'debit',
                        'amount' => $impact,
                        'description' => "{$adjustment->typeLabel()}: {$productName} ({$adjustment->quantity_changed} units) — {$adjustment->reason}",
                        'notes' => $adjustment->notes,
                    ],
                    [
                        'account_name' => 'Inventory / Stock Asset',
                        'account_type' => 'asset',
                        'entry_type' => 'credit',
                        'amount' => $impact,
                        'description' => "Inventory Reduction ({$adjustment->typeLabel()}): {$productName}",
                        'notes' => $adjustment->notes,
                    ],
                ],
                userId: $userId
            );

            Expense::updateOrCreate(
                ['stock_adjustment_id' => $adjustment->id],
                [
                    'reference_number' => $adjustment->reference_number,
                    'expense_type' => 'inventory_loss',
                    'category' => 'Damaged / Lost Stock',
                    'description' => "{$adjustment->typeLabel()}: {$productName} (".abs($adjustment->quantity_changed)." units) — {$adjustment->reason}",
                    'amount' => $impact,
                    'expense_date' => $date,
                    'payment_method' => 'Inventory Write-off',
                    'status' => 'active',
                    'notes' => $adjustment->notes,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]
            );
        } else {
            // Manual Stock Addition
            $this->postEntryGroup(
                transactionDate: $date,
                referenceNumber: $adjustment->reference_number,
                sourceType: 'stock_adjustment',
                sourceId: $adjustment->id,
                lines: [
                    [
                        'account_name' => 'Inventory / Stock Asset',
                        'account_type' => 'asset',
                        'entry_type' => 'debit',
                        'amount' => $impact,
                        'description' => "{$adjustment->typeLabel()}: {$productName} (+{$adjustment->quantity_changed} units) — {$adjustment->reason}",
                        'notes' => $adjustment->notes,
                    ],
                    [
                        'account_name' => 'Inventory Adjustment Reserve',
                        'account_type' => 'liability',
                        'entry_type' => 'credit',
                        'amount' => $impact,
                        'description' => "Stock Adjustment Credit: {$productName}",
                        'notes' => $adjustment->notes,
                    ],
                ],
                userId: $userId
            );
        }
    }

    /**
     * Post balanced debit/credit lines for a purchase.
     */
    protected function postPurchaseLedgerEntries(Purchase $purchase, string $sourceType, ?int $userId = null): void
    {
        $date = $purchase->purchase_date->toDateString();
        $creditAccount = $purchase->payment_method === 'Credit / Payable' || $purchase->payment_status === 'unpaid'
            ? 'Accounts Payable'
            : 'Cash / Bank';
        $creditAccountType = $creditAccount === 'Accounts Payable' ? 'liability' : 'asset';

        $supplierSuffix = $purchase->supplier_name ? " ({$purchase->supplier_name})" : '';

        $lines = [
            [
                'account_name' => 'Inventory / Stock Asset',
                'account_type' => 'asset',
                'entry_type' => 'debit',
                'amount' => (float) $purchase->subtotal,
                'payment_method' => $purchase->payment_method,
                'description' => "Inventory Purchase #{$purchase->reference_number}{$supplierSuffix}",
                'notes' => $purchase->notes,
            ],
        ];

        if ((float) $purchase->additional_expenses > 0) {
            $lines[] = [
                'account_name' => 'Purchase Additional Expense',
                'account_type' => 'expense',
                'entry_type' => 'debit',
                'amount' => (float) $purchase->additional_expenses,
                'payment_method' => $purchase->payment_method,
                'description' => "Purchase Expense #{$purchase->reference_number}".($purchase->additional_expense_notes ? " — {$purchase->additional_expense_notes}" : ''),
                'notes' => $purchase->notes,
            ];
        }

        $lines[] = [
            'account_name' => $creditAccount,
            'account_type' => $creditAccountType,
            'entry_type' => 'credit',
            'amount' => (float) $purchase->total_amount,
            'payment_method' => $purchase->payment_method,
            'description' => "Purchase Settlement #{$purchase->reference_number}{$supplierSuffix}",
            'notes' => $purchase->notes,
        ];

        $this->postEntryGroup(
            transactionDate: $date,
            referenceNumber: $purchase->reference_number,
            sourceType: $sourceType,
            sourceId: $purchase->id,
            lines: $lines,
            userId: $userId
        );
    }

    /**
     * Create or update the single expense record linked to a purchase (prevents duplicates on edit).
     */
    protected function syncPurchaseExpenseRecord(Purchase $purchase, ?int $userId = null): void
    {
        $supplierSuffix = $purchase->supplier_name ? " from {$purchase->supplier_name}" : '';

        Expense::updateOrCreate(
            ['purchase_id' => $purchase->id],
            [
                'reference_number' => $purchase->reference_number,
                'expense_type' => 'inventory_purchase',
                'category' => 'Inventory Purchase',
                'description' => "Stock Purchase #{$purchase->reference_number}{$supplierSuffix} ({$purchase->items()->count()} item(s))",
                'amount' => (float) $purchase->total_amount,
                'expense_date' => $purchase->purchase_date->toDateString(),
                'payment_method' => $purchase->payment_method,
                'status' => $purchase->status === 'cancelled' ? 'voided' : 'active',
                'notes' => $purchase->notes,
                'created_by' => $purchase->created_by ?? $userId,
                'updated_by' => $userId,
            ]
        );
    }
}
