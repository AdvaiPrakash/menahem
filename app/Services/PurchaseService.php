<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        protected AccountingService $accountingService
    ) {}

    /**
     * Generate a unique purchase reference number.
     */
    public function generateReferenceNumber(): string
    {
        $prefix = 'PUR-'.Carbon::now()->format('Ymd').'-';
        $countToday = Purchase::where('reference_number', 'like', $prefix.'%')->count() + 1;

        do {
            $candidate = $prefix.str_pad((string) $countToday, 4, '0', STR_PAD_LEFT);
            $countToday++;
        } while (Purchase::where('reference_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Create a new purchase entry, update product stock & cost price, record movements, and post accounting.
     *
     * @param  array<string, mixed>  $data
     */
    public function createPurchase(array $data, ?int $userId = null): Purchase
    {
        return DB::transaction(function () use ($data, $userId): Purchase {
            $items = $this->normalizeItems($data['items'] ?? []);
            if (empty($items)) {
                throw ValidationException::withMessages(['items' => 'At least one product is required for a purchase entry.']);
            }

            $subtotal = 0.0;
            foreach ($items as $item) {
                $subtotal += $item['line_total'];
            }
            $subtotal = round($subtotal, 2);
            $additionalExpenses = round((float) ($data['additional_expenses'] ?? 0), 2);
            $totalAmount = round($subtotal + $additionalExpenses, 2);

            $referenceNumber = trim((string) ($data['reference_number'] ?? ''));
            if ($referenceNumber === '') {
                $referenceNumber = $this->generateReferenceNumber();
            }

            $purchase = Purchase::create([
                'reference_number' => $referenceNumber,
                'purchase_date' => $data['purchase_date'],
                'supplier_name' => $data['supplier_name'] ?? null,
                'supplier_contact' => $data['supplier_contact'] ?? null,
                'payment_method' => $data['payment_method'] ?? 'Cash',
                'payment_status' => ($data['payment_method'] ?? 'Cash') === 'Credit / Payable'
                    ? 'unpaid'
                    : ($data['payment_status'] ?? 'paid'),
                'subtotal' => $subtotal,
                'additional_expenses' => $additionalExpenses,
                'additional_expense_notes' => $data['additional_expense_notes'] ?? null,
                'total_amount' => $totalAmount,
                'status' => 'completed',
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            foreach ($items as $item) {
                $product = Product::where('id', $item['product_id'])->lockForUpdate()->firstOrFail();

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'line_total' => $item['line_total'],
                ]);

                $prevQty = (int) $product->stock_quantity;
                $newQty = $prevQty + $item['quantity'];
                $newCost = $this->calculateWeightedCost(
                    $prevQty,
                    (float) $product->cost_price,
                    $item['quantity'],
                    $item['unit_price']
                );

                $product->update([
                    'stock_quantity' => $newQty,
                    'cost_price' => $newCost,
                    'in_stock' => $newQty > 0,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'purchase',
                    'previous_quantity' => $prevQty,
                    'quantity_changed' => $item['quantity'],
                    'updated_quantity' => $newQty,
                    'unit_cost' => $item['unit_price'],
                    'total_cost' => $item['line_total'],
                    'user_id' => $userId,
                    'purchase_id' => $purchase->id,
                    'reason' => "Purchase #{$purchase->reference_number}",
                    'notes' => $purchase->supplier_name ? "Supplier: {$purchase->supplier_name}" : null,
                ]);
            }

            $this->accountingService->recordPurchase($purchase, $userId);

            return $purchase->load(['items.product']);
        });
    }

    /**
     * Edit an existing purchase entry safely by computing stock deltas and posting accounting adjustments.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePurchase(Purchase $purchase, array $data, ?int $userId = null): Purchase
    {
        return DB::transaction(function () use ($purchase, $data, $userId): Purchase {
            $lockedPurchase = Purchase::where('id', $purchase->id)->with('items')->lockForUpdate()->firstOrFail();

            if ($lockedPurchase->isCancelled()) {
                throw ValidationException::withMessages(['purchase' => 'Cancelled purchase entries cannot be edited.']);
            }

            $newItems = $this->normalizeItems($data['items'] ?? []);
            if (empty($newItems)) {
                throw ValidationException::withMessages(['items' => 'At least one product is required for a purchase entry.']);
            }

            // Aggregate old quantities and values per product
            $oldByProduct = [];
            foreach ($lockedPurchase->items as $oldItem) {
                if (! $oldItem->product_id) {
                    continue;
                }
                $pid = (int) $oldItem->product_id;
                $oldByProduct[$pid] = ($oldByProduct[$pid] ?? 0) + (int) $oldItem->quantity;
            }

            $newByProduct = [];
            $newCostByProduct = [];
            foreach ($newItems as $newItem) {
                $pid = (int) $newItem['product_id'];
                $newByProduct[$pid] = ($newByProduct[$pid] ?? 0) + (int) $newItem['quantity'];
                $newCostByProduct[$pid] = $newItem['unit_price'];
            }

            $allProductIds = array_unique(array_merge(array_keys($oldByProduct), array_keys($newByProduct)));

            foreach ($allProductIds as $pid) {
                $oldQty = $oldByProduct[$pid] ?? 0;
                $newQty = $newByProduct[$pid] ?? 0;
                $delta = $newQty - $oldQty;

                $product = Product::where('id', $pid)->lockForUpdate()->firstOrFail();
                $prevStock = (int) $product->stock_quantity;
                $updatedStock = $prevStock + $delta;

                if ($updatedStock < 0) {
                    throw ValidationException::withMessages([
                        'items' => "Cannot reduce '{$product->name}' by ".abs($delta)." units; only {$prevStock} units remain in stock.",
                    ]);
                }

                $updatedCost = (float) $product->cost_price;
                if (isset($newCostByProduct[$pid])) {
                    $updatedCost = $newCostByProduct[$pid];
                }

                $product->update([
                    'stock_quantity' => $updatedStock,
                    'cost_price' => $updatedCost,
                    'in_stock' => $updatedStock > 0,
                ]);

                if ($delta !== 0) {
                    StockMovement::create([
                        'product_id' => $product->id,
                        'movement_type' => 'purchase_edit',
                        'previous_quantity' => $prevStock,
                        'quantity_changed' => $delta,
                        'updated_quantity' => $updatedStock,
                        'unit_cost' => $updatedCost,
                        'total_cost' => round(abs($delta) * $updatedCost, 2),
                        'user_id' => $userId,
                        'purchase_id' => $lockedPurchase->id,
                        'reason' => "Purchase #{$lockedPurchase->reference_number} edited",
                    ]);
                }
            }

            // Replace items
            $lockedPurchase->items()->delete();
            $subtotal = 0.0;

            foreach ($newItems as $item) {
                $product = Product::findOrFail($item['product_id']);
                $subtotal += $item['line_total'];

                PurchaseItem::create([
                    'purchase_id' => $lockedPurchase->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_sku' => $product->sku,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'line_total' => $item['line_total'],
                ]);
            }

            $subtotal = round($subtotal, 2);
            $additionalExpenses = round((float) ($data['additional_expenses'] ?? 0), 2);
            $totalAmount = round($subtotal + $additionalExpenses, 2);

            $lockedPurchase->update([
                'purchase_date' => $data['purchase_date'],
                'supplier_name' => $data['supplier_name'] ?? null,
                'supplier_contact' => $data['supplier_contact'] ?? null,
                'payment_method' => $data['payment_method'] ?? $lockedPurchase->payment_method,
                'payment_status' => ($data['payment_method'] ?? $lockedPurchase->payment_method) === 'Credit / Payable'
                    ? 'unpaid'
                    : ($data['payment_status'] ?? $lockedPurchase->payment_status),
                'subtotal' => $subtotal,
                'additional_expenses' => $additionalExpenses,
                'additional_expense_notes' => $data['additional_expense_notes'] ?? null,
                'total_amount' => $totalAmount,
                'notes' => $data['notes'] ?? null,
                'updated_by' => $userId,
            ]);

            $this->accountingService->updatePurchaseAccounting($lockedPurchase->fresh(['items']), $userId);

            return $lockedPurchase->fresh(['items.product']);
        });
    }

    /**
     * Cancel / reverse a purchase entry, deduct stock safely, and post reversal accounting entries.
     */
    public function cancelPurchase(Purchase $purchase, string $reason, ?int $userId = null): Purchase
    {
        return DB::transaction(function () use ($purchase, $reason, $userId): Purchase {
            $locked = Purchase::where('id', $purchase->id)->with('items')->lockForUpdate()->firstOrFail();

            if ($locked->isCancelled()) {
                throw ValidationException::withMessages(['purchase' => 'This purchase entry is already cancelled.']);
            }

            foreach ($locked->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $product = Product::where('id', $item->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }

                if ($product->stock_quantity < $item->quantity) {
                    throw ValidationException::withMessages([
                        'purchase' => "Cannot cancel purchase: '{$product->name}' only has {$product->stock_quantity} units available (purchased {$item->quantity}).",
                    ]);
                }

                $prevQty = (int) $product->stock_quantity;
                $newQty = $prevQty - (int) $item->quantity;

                $product->update([
                    'stock_quantity' => $newQty,
                    'in_stock' => $newQty > 0,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'purchase_reversal',
                    'previous_quantity' => $prevQty,
                    'quantity_changed' => -$item->quantity,
                    'updated_quantity' => $newQty,
                    'unit_cost' => $item->unit_price,
                    'total_cost' => $item->line_total,
                    'user_id' => $userId,
                    'purchase_id' => $locked->id,
                    'reason' => "Purchase #{$locked->reference_number} cancelled: {$reason}",
                ]);
            }

            $locked->update([
                'status' => 'cancelled',
                'updated_by' => $userId,
                'notes' => trim(($locked->notes ? $locked->notes."\n" : '')."[Cancelled: {$reason}]"),
            ]);

            $this->accountingService->cancelPurchaseAccounting($locked, $reason, $userId);

            return $locked->fresh(['items']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array{product_id: int, quantity: int, unit_price: float, line_total: float}>
     */
    protected function normalizeItems(array $rawItems): array
    {
        $normalized = [];
        foreach ($rawItems as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);
            $unitPrice = round((float) ($item['unit_price'] ?? 0), 2);

            if ($productId <= 0 || $quantity <= 0 || $unitPrice < 0) {
                continue;
            }

            $normalized[] = [
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => round($quantity * $unitPrice, 2),
            ];
        }

        return $normalized;
    }

    protected function calculateWeightedCost(int $existingQty, float $existingCost, int $addedQty, float $addedUnitCost): float
    {
        if ($existingQty <= 0 || $existingCost <= 0) {
            return round($addedUnitCost, 2);
        }

        $totalQty = $existingQty + $addedQty;
        if ($totalQty <= 0) {
            return round($addedUnitCost, 2);
        }

        return round((($existingQty * $existingCost) + ($addedQty * $addedUnitCost)) / $totalQty, 2);
    }
}
