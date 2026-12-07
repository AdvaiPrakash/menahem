<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseService
{
    /**
     * Create a new purchase entry, persist vendor & line items, increment stock, and generate unit IDs.
     *
     * @param  array<string, mixed>  $data
     */
    public function createPurchase(array $data, int $userId): Purchase
    {
        return DB::transaction(function () use ($data, $userId): Purchase {
            $token = isset($data['submission_token']) && is_string($data['submission_token'])
                ? trim($data['submission_token'])
                : null;

            if ($token !== null && $token !== '') {
                $existing = Purchase::where('submission_token', $token)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $vendor = $this->resolveVendor($data);
            $normalizedItems = $this->normalizeItems($data['items'] ?? []);

            $totalAmount = round(collect($normalizedItems)->sum('total_cost'), 2);
            $amountPaid = round((float) ($data['amount_paid'] ?? 0), 2);
            $balanceAmount = max(0.0, round($totalAmount - $amountPaid, 2));

            $purchase = Purchase::create([
                'purchase_number' => $this->generatePurchaseNumber(),
                'submission_token' => $token !== '' ? $token : (string) Str::uuid(),
                'vendor_id' => $vendor?->id,
                'vendor_name' => trim((string) $data['vendor_name']),
                'vendor_gst' => $this->nullIfEmpty($data['vendor_gst'] ?? null),
                'vendor_address' => $this->nullIfEmpty($data['vendor_address'] ?? null),
                'vendor_phone' => $this->nullIfEmpty($data['vendor_phone'] ?? null),
                'purchase_date' => $data['purchase_date'] ?? Carbon::today()->toDateString(),
                'payment_method' => (string) ($data['payment_method'] ?? 'Cash'),
                'total_amount' => $totalAmount,
                'amount_paid' => $amountPaid,
                'balance_amount' => $balanceAmount,
                'notes' => $this->nullIfEmpty($data['notes'] ?? null),
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $qtyByProduct = [];
            $itemsByProduct = [];

            foreach ($normalizedItems as $row) {
                $item = PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $row['product_id'],
                    'product_name' => $row['product_name'],
                    'product_details' => $row['product_details'],
                    'cost_price' => $row['cost_price'],
                    'quantity' => $row['quantity'],
                    'total_cost' => $row['total_cost'],
                ]);

                $pid = $row['product_id'];
                $qtyByProduct[$pid] = ($qtyByProduct[$pid] ?? 0) + $row['quantity'];
                $itemsByProduct[$pid][] = $item;
            }

            // Guard against duplicate stock-in movements for the same purchase
            if (! StockMovement::where('purchase_id', $purchase->id)->where('movement_type', 'purchase')->exists()) {
                foreach ($qtyByProduct as $productId => $qty) {
                    $product = Product::where('id', $productId)->lockForUpdate()->first();
                    if (! $product) {
                        continue;
                    }

                    $product->ensureUniqueCode();

                    $prevQty = (int) $product->stock_quantity;
                    $newQty = $prevQty + $qty;

                    $product->update([
                        'stock_quantity' => $newQty,
                        'in_stock' => $newQty > 0,
                    ]);

                    StockMovement::create([
                        'product_id' => $product->id,
                        'movement_type' => 'purchase',
                        'previous_quantity' => $prevQty,
                        'quantity_changed' => $qty,
                        'updated_quantity' => $newQty,
                        'user_id' => $userId,
                        'purchase_id' => $purchase->id,
                        'reason' => "Purchase #{$purchase->purchase_number} from {$purchase->vendor_name}",
                    ]);
                }
            }

            foreach ($itemsByProduct as $productId => $createdItems) {
                foreach ($createdItems as $item) {
                    $this->createProductUnits($purchase->id, $item->id, (int) $productId, (int) $item->quantity);
                }
            }

            return $purchase->load(['items.product', 'items.units', 'stockMovements']);
        });
    }

    /**
     * Update an existing purchase entry and apply only the quantity delta to stock.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePurchase(Purchase $purchase, array $data, int $userId): Purchase
    {
        return DB::transaction(function () use ($purchase, $data, $userId): Purchase {
            $lockedPurchase = Purchase::where('id', $purchase->id)->lockForUpdate()->firstOrFail();
            $lockedPurchase->load('items');

            $oldQtyByProduct = [];
            foreach ($lockedPurchase->items as $existingItem) {
                $pid = (int) $existingItem->product_id;
                $oldQtyByProduct[$pid] = ($oldQtyByProduct[$pid] ?? 0) + (int) $existingItem->quantity;
            }

            $vendor = $this->resolveVendor($data);
            $normalizedItems = $this->normalizeItems($data['items'] ?? []);

            $totalAmount = round(collect($normalizedItems)->sum('total_cost'), 2);
            $amountPaid = round((float) ($data['amount_paid'] ?? 0), 2);
            $balanceAmount = max(0.0, round($totalAmount - $amountPaid, 2));

            $lockedPurchase->update([
                'vendor_id' => $vendor?->id,
                'vendor_name' => trim((string) $data['vendor_name']),
                'vendor_gst' => $this->nullIfEmpty($data['vendor_gst'] ?? null),
                'vendor_address' => $this->nullIfEmpty($data['vendor_address'] ?? null),
                'vendor_phone' => $this->nullIfEmpty($data['vendor_phone'] ?? null),
                'purchase_date' => $data['purchase_date'] ?? $lockedPurchase->purchase_date?->toDateString(),
                'payment_method' => (string) ($data['payment_method'] ?? $lockedPurchase->payment_method),
                'total_amount' => $totalAmount,
                'amount_paid' => $amountPaid,
                'balance_amount' => $balanceAmount,
                'notes' => $this->nullIfEmpty($data['notes'] ?? null),
                'updated_by' => $userId,
            ]);

            // Rebuild line items cleanly while preserving purchase-level unit tracking
            $lockedPurchase->items()->delete();

            $newQtyByProduct = [];
            $firstNewItemByProduct = [];

            foreach ($normalizedItems as $row) {
                $item = PurchaseItem::create([
                    'purchase_id' => $lockedPurchase->id,
                    'product_id' => $row['product_id'],
                    'product_name' => $row['product_name'],
                    'product_details' => $row['product_details'],
                    'cost_price' => $row['cost_price'],
                    'quantity' => $row['quantity'],
                    'total_cost' => $row['total_cost'],
                ]);

                $pid = $row['product_id'];
                $newQtyByProduct[$pid] = ($newQtyByProduct[$pid] ?? 0) + $row['quantity'];
                $firstNewItemByProduct[$pid] ??= $item;
            }

            $affectedProductIds = array_unique(array_merge(array_keys($oldQtyByProduct), array_keys($newQtyByProduct)));

            foreach ($affectedProductIds as $productId) {
                $oldQty = $oldQtyByProduct[$productId] ?? 0;
                $newQty = $newQtyByProduct[$productId] ?? 0;
                $delta = $newQty - $oldQty;

                if ($delta === 0) {
                    continue;
                }

                $product = Product::where('id', $productId)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }

                $product->ensureUniqueCode();

                $prevStock = (int) $product->stock_quantity;
                $updatedStock = max(0, $prevStock + $delta);

                $product->update([
                    'stock_quantity' => $updatedStock,
                    'in_stock' => $updatedStock > 0,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'purchase_edit',
                    'previous_quantity' => $prevStock,
                    'quantity_changed' => $delta,
                    'updated_quantity' => $updatedStock,
                    'user_id' => $userId,
                    'purchase_id' => $lockedPurchase->id,
                    'reason' => "Purchase #{$lockedPurchase->purchase_number} edited (qty {$oldQty} → {$newQty})",
                ]);

                if ($delta > 0) {
                    $targetItem = $firstNewItemByProduct[$productId] ?? null;
                    $this->createProductUnits($lockedPurchase->id, $targetItem?->id, (int) $productId, $delta);
                } else {
                    $removeCount = abs($delta);
                    ProductUnit::where('purchase_id', $lockedPurchase->id)
                        ->where('product_id', $productId)
                        ->where('status', 'in_stock')
                        ->orderByDesc('id')
                        ->limit($removeCount)
                        ->delete();
                }
            }

            return $lockedPurchase->load(['items.product', 'items.units', 'stockMovements']);
        });
    }

    /**
     * Resolve an existing vendor or create/update one for reuse.
     *
     * @param  array<string, mixed>  $data
     */
    protected function resolveVendor(array $data): ?Vendor
    {
        $vendorName = trim((string) ($data['vendor_name'] ?? ''));
        if ($vendorName === '') {
            return null;
        }

        $vendorId = isset($data['vendor_id']) && is_numeric($data['vendor_id']) ? (int) $data['vendor_id'] : null;

        if ($vendorId) {
            $vendor = Vendor::find($vendorId);
            if ($vendor) {
                $vendor->update([
                    'name' => $vendorName,
                    'gst_number' => $this->nullIfEmpty($data['vendor_gst'] ?? null) ?? $vendor->gst_number,
                    'address' => $this->nullIfEmpty($data['vendor_address'] ?? null) ?? $vendor->address,
                    'phone' => $this->nullIfEmpty($data['vendor_phone'] ?? null) ?? $vendor->phone,
                ]);

                return $vendor;
            }
        }

        $phone = $this->nullIfEmpty($data['vendor_phone'] ?? null);
        $existing = Vendor::query()
            ->where('name', $vendorName)
            ->when($phone !== null, fn ($q) => $q->where('phone', $phone))
            ->first();

        if ($existing) {
            $existing->update([
                'gst_number' => $this->nullIfEmpty($data['vendor_gst'] ?? null) ?? $existing->gst_number,
                'address' => $this->nullIfEmpty($data['vendor_address'] ?? null) ?? $existing->address,
            ]);

            return $existing;
        }

        return Vendor::create([
            'name' => $vendorName,
            'gst_number' => $this->nullIfEmpty($data['vendor_gst'] ?? null),
            'address' => $this->nullIfEmpty($data['vendor_address'] ?? null),
            'phone' => $phone,
        ]);
    }

    /**
     * Normalize validated item rows and calculate line totals server-side.
     *
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array{product_id: int, product_name: string, product_details: ?string, cost_price: float, quantity: int, total_cost: float}>
     */
    protected function normalizeItems(array $rawItems): array
    {
        $productIds = collect($rawItems)->pluck('product_id')->filter()->unique()->values();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $normalized = [];
        foreach ($rawItems as $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            $product = $products->get($productId);
            if (! $product) {
                continue;
            }

            $qty = max(1, (int) ($row['quantity'] ?? 1));
            $costPrice = round(max(0, (float) ($row['cost_price'] ?? 0)), 2);
            $totalCost = round($costPrice * $qty, 2);

            $normalized[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'product_details' => $this->nullIfEmpty($row['product_details'] ?? null),
                'cost_price' => $costPrice,
                'quantity' => $qty,
                'total_cost' => $totalCost,
            ];
        }

        return $normalized;
    }

    /**
     * Create individual physical unit records with unique QR codes.
     */
    protected function createProductUnits(int $purchaseId, ?int $purchaseItemId, int $productId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            ProductUnit::create([
                'product_id' => $productId,
                'purchase_id' => $purchaseId,
                'purchase_item_id' => $purchaseItemId,
                'unit_code' => ProductUnit::generateUniqueCode($productId),
                'status' => 'in_stock',
            ]);
        }
    }

    protected function generatePurchaseNumber(): string
    {
        $prefix = 'PUR-'.Carbon::now()->format('Ymd').'-';

        do {
            $number = $prefix.strtoupper(Str::random(4));
        } while (Purchase::where('purchase_number', $number)->exists());

        return $number;
    }

    protected function nullIfEmpty(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
