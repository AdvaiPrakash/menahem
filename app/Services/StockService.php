<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    /**
     * Validate that all requested items are in stock and have sufficient quantities.
     *
     * @param  array<int, array{id: int, quantity: int}>  $items
     * @return array{success: bool, errors: array<string>}
     */
    public function validateStockAvailability(array $items): array
    {
        $errors = [];

        foreach ($items as $item) {
            $rawId = $item['product_id'] ?? $item['id'] ?? null;
            $productId = is_numeric($rawId)
                ? (int) $rawId
                : (is_string($rawId) && preg_match('/^(\d+)-/', $rawId, $m) === 1 ? (int) $m[1] : null);
            $qty = (int) ($item['quantity'] ?? 1);

            if (! $productId) {
                $errors[] = 'One or more selected products are invalid.';

                continue;
            }

            $product = Product::find($productId);

            if (! $product) {
                $errors[] = "Product #{$productId} is no longer available.";

                continue;
            }

            if (! $product->in_stock || $product->stock_quantity <= 0) {
                $errors[] = "'{$product->name}' is currently out of stock.";

                continue;
            }

            if ($product->stock_quantity < $qty) {
                $errors[] = "Only {$product->stock_quantity} units of '{$product->name}' are currently available in stock (you requested {$qty}).";
            }
        }

        return [
            'success' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Deduct stock for a successfully confirmed order inside a transaction with row locking.
     */
    public function deductStockForOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            if (StockMovement::where('order_id', $order->id)->where('movement_type', 'sold')->exists()) {
                return;
            }

            foreach ($order->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                // Pessimistic locking to prevent race conditions and overselling
                $product = Product::where('id', $item->product_id)->lockForUpdate()->first();

                if (! $product) {
                    continue;
                }

                $prevQty = $product->stock_quantity;
                $deductQty = (int) $item->quantity;
                $newQty = max(0, $prevQty - $deductQty);

                $product->update([
                    'stock_quantity' => $newQty,
                    'sold_quantity' => $product->sold_quantity + $deductQty,
                    'in_stock' => $newQty > 0,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'sold',
                    'previous_quantity' => $prevQty,
                    'quantity_changed' => -$deductQty,
                    'updated_quantity' => $newQty,
                    'user_id' => $order->user_id,
                    'order_id' => $order->id,
                    'reason' => "Customer Order #{$order->order_number}",
                ]);
            }

            app(AccountingService::class)->recordSaleForOrder($order);
        });
    }

    /**
     * Restore stock when an order is cancelled or refunded.
     */
    public function restoreStockForOrder(Order $order, string $reason = 'Order cancelled'): void
    {
        DB::transaction(function () use ($order, $reason) {
            if (StockMovement::where('order_id', $order->id)->where('movement_type', 'order_cancelled')->exists()) {
                return;
            }

            foreach ($order->items as $item) {
                if (! $item->product_id) {
                    continue;
                }

                $product = Product::where('id', $item->product_id)->lockForUpdate()->first();

                if (! $product) {
                    continue;
                }

                $prevQty = $product->stock_quantity;
                $restoreQty = (int) $item->quantity;
                $newQty = $prevQty + $restoreQty;

                $product->update([
                    'stock_quantity' => $newQty,
                    'sold_quantity' => max(0, $product->sold_quantity - $restoreQty),
                    'in_stock' => true,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'order_cancelled',
                    'previous_quantity' => $prevQty,
                    'quantity_changed' => $restoreQty,
                    'updated_quantity' => $newQty,
                    'order_id' => $order->id,
                    'reason' => "Restock: {$reason} (#{$order->order_number})",
                ]);
            }

            app(AccountingService::class)->reverseSaleForOrder($order, $reason);
        });
    }

    /**
     * Manually adjust stock for a product with audit trail.
     */
    public function adjustStock(
        Product $product,
        int $delta,
        string $movementType,
        ?int $userId = null,
        ?string $reason = null
    ): StockMovement {
        return DB::transaction(function () use ($product, $delta, $movementType, $userId, $reason) {
            // Lock product record
            $locked = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();
            $prevQty = $locked->stock_quantity;
            $newQty = max(0, $prevQty + $delta);

            $locked->update([
                'stock_quantity' => $newQty,
                'in_stock' => $newQty > 0,
            ]);

            return StockMovement::create([
                'product_id' => $locked->id,
                'movement_type' => $movementType,
                'previous_quantity' => $prevQty,
                'quantity_changed' => $delta,
                'updated_quantity' => $newQty,
                'user_id' => $userId,
                'reason' => $reason ?: ucfirst(str_replace('_', ' ', $movementType)),
            ]);
        });
    }

    /**
     * Record a structured stock adjustment (damaged, lost, write-off, or manual add/reduce)
     * with financial impact, stock movement audit trail, and accounting ledger entry.
     *
     * @param  array<string, mixed>  $data
     */
    public function createStockAdjustment(Product $product, array $data, ?int $userId = null): StockAdjustment
    {
        return DB::transaction(function () use ($product, $data, $userId): StockAdjustment {
            $locked = Product::where('id', $product->id)->lockForUpdate()->firstOrFail();

            $type = (string) $data['adjustment_type'];
            $qty = abs((int) $data['quantity']);
            if ($qty <= 0) {
                throw ValidationException::withMessages(['quantity' => 'Quantity must be at least 1.']);
            }

            $isReduction = in_array($type, ['damaged', 'lost', 'write_off', 'manual_reduce'], true);
            $delta = $isReduction ? -$qty : $qty;

            $prevQty = (int) $locked->stock_quantity;
            $newQty = $prevQty + $delta;

            if ($newQty < 0) {
                throw ValidationException::withMessages([
                    'quantity' => "Cannot reduce '{$locked->name}' by {$qty} units; only {$prevQty} units are in stock.",
                ]);
            }

            $unitCost = isset($data['unit_cost']) && (float) $data['unit_cost'] > 0
                ? round((float) $data['unit_cost'], 2)
                : (float) $locked->cost_price;

            $financialImpact = isset($data['financial_impact']) && $data['financial_impact'] !== '' && $data['financial_impact'] !== null
                ? round((float) $data['financial_impact'], 2)
                : round($qty * $unitCost, 2);

            $locked->update([
                'stock_quantity' => $newQty,
                'in_stock' => $newQty > 0,
            ]);

            $refPrefix = 'ADJ-'.Carbon::now()->format('Ymd').'-';
            $seq = StockAdjustment::where('reference_number', 'like', $refPrefix.'%')->count() + 1;
            do {
                $reference = $refPrefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                $seq++;
            } while (StockAdjustment::where('reference_number', $reference)->exists());

            $adjustment = StockAdjustment::create([
                'reference_number' => $reference,
                'product_id' => $locked->id,
                'adjustment_type' => $type,
                'quantity_changed' => $delta,
                'unit_cost' => $unitCost,
                'financial_impact' => $financialImpact,
                'adjustment_date' => $data['adjustment_date'] ?? Carbon::now()->toDateString(),
                'reason' => trim((string) ($data['reason'] ?? '')),
                'notes' => $data['notes'] ?? null,
                'user_id' => $userId,
            ]);

            $movementType = match ($type) {
                'damaged' => 'damaged',
                'lost' => 'lost',
                'write_off' => 'write_off',
                'restock' => 'restock',
                'returned' => 'order_returned',
                default => 'manual_adjustment',
            };

            StockMovement::create([
                'product_id' => $locked->id,
                'movement_type' => $movementType,
                'previous_quantity' => $prevQty,
                'quantity_changed' => $delta,
                'updated_quantity' => $newQty,
                'unit_cost' => $unitCost,
                'total_cost' => $financialImpact,
                'user_id' => $userId,
                'stock_adjustment_id' => $adjustment->id,
                'reason' => "[{$adjustment->reference_number}] {$adjustment->reason}",
                'notes' => $adjustment->notes,
            ]);

            app(AccountingService::class)->recordStockAdjustmentAccounting($adjustment, $userId);

            return $adjustment;
        });
    }
}
