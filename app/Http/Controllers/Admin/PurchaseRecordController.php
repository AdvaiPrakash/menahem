<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Vendor;
use App\Rules\PhoneNumber;
use App\Services\BarcodeGeneratorService;
use App\Services\StockService;
use App\Support\PhoneNumberNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PurchaseRecordController extends Controller
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Display the Purchase Records table with search and summary totals.
     */
    public function index(Request $request): View
    {
        $hasPaymentsTable = Schema::hasTable('purchase_payments');
        $hasTotalPaid = Schema::hasColumn('purchases', 'total_paid');
        $hasBalanceDue = Schema::hasColumn('purchases', 'balance_due');

        $relations = ['creator:id,name'];
        if ($hasPaymentsTable) {
            $relations[] = 'payments';
        }

        $query = Purchase::query()
            ->with($relations)
            ->withCount('items')
            ->latest('purchase_date')
            ->latest('id');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('purchase_number', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%")
                    ->orWhere('invoice_number', 'like', "%{$search}%")
                    ->orWhere('supplier_phone', 'like', "%{$search}%");
            });
        }

        if ($status = trim((string) $request->query('payment_status', ''))) {
            $query->where('payment_status', $status);
        }

        $purchases = $query->paginate(20)->withQueryString();

        $totalSpend = (float) Purchase::sum('total_amount');
        $totalPaid = $hasTotalPaid
            ? (float) Purchase::sum('total_paid')
            : (float) Purchase::where('payment_status', 'paid')->sum('total_amount');
        $balanceDue = $hasBalanceDue
            ? (float) Purchase::sum('balance_due')
            : (float) Purchase::whereIn('payment_status', ['pending', 'partial'])->sum('total_amount');

        $summary = [
            'total_count' => Purchase::count(),
            'total_spend' => $totalSpend,
            'total_paid' => $totalPaid,
            'balance_due' => $balanceDue,
        ];

        return view('admin.purchases.index', [
            'purchases' => $purchases,
            'summary' => $summary,
        ]);
    }

    /**
     * Show the Purchase Entry form with searchable/barcode product selection,
     * vendor reuse, split/partial payments, and sticky summary.
     */
    public function create(): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $productColumns = ['id', 'name', 'sku', 'price', 'numeric_price', 'stock_quantity', 'category'];
        if (Schema::hasColumn('products', 'barcode')) {
            $productColumns[] = 'barcode';
        }
        if (Schema::hasColumn('products', 'cost_price')) {
            $productColumns[] = 'cost_price';
        }

        $products = Product::query()
            ->orderBy('name')
            ->get($productColumns)
            ->map(fn (Product $p): array => $this->formatProductForJs($p))
            ->values();

        $vendors = Schema::hasTable('vendors')
            ? Vendor::query()->orderBy('name')->get(['id', 'name', 'phone', 'email', 'gstin'])
            : collect();

        $categories = Category::query()
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return view('admin.purchases.create', [
            'products' => $products,
            'vendors' => $vendors,
            'categories' => $categories,
        ]);
    }

    /**
     * Store a new Purchase Record, vendor details, payment splits, and stock movements.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'supplier_name' => ['required', 'string', 'max:255'],
            'supplier_phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'supplier_email' => ['nullable', 'email', 'max:255'],
            'vendor_gstin' => ['nullable', 'string', 'max:30'],
            'invoice_number' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['required', 'date'],
            'is_split_payment' => ['nullable', 'boolean'],
            'payment_method' => ['required_unless:is_split_payment,1', 'nullable', 'string', 'in:Cash,UPI,Card,Bank Transfer'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'split_payments' => ['nullable', 'array'],
            'split_payments.*.method' => ['required_with:split_payments', 'string', 'in:Cash,UPI,Card,Bank Transfer'],
            'split_payments.*.amount' => ['required_with:split_payments', 'numeric', 'gt:0'],
            'split_payments.*.reference' => ['nullable', 'string', 'max:120'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'edited_total_amount' => ['nullable', 'numeric', 'min:0'],
            'total_paid' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'sync_stock' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        $validated['supplier_phone'] = PhoneNumberNormalizer::normalize($validated['supplier_phone'])
            ?? trim((string) $validated['supplier_phone']);

        $productIds = collect($validated['items'])->pluck('product_id')->unique()->values();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $preparedItems = [];
        $subtotal = 0.0;

        foreach ($validated['items'] as $row) {
            $product = $products->get((int) $row['product_id']);
            if (! $product) {
                continue;
            }

            $qty = (int) $row['quantity'];
            $unitCost = round((float) $row['unit_cost'], 2);
            $lineTotal = round($qty * $unitCost, 2);
            $subtotal += $lineTotal;

            $preparedItems[] = [
                'product' => $product,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $qty,
                'unit_cost' => $unitCost,
                'line_total' => $lineTotal,
            ];
        }

        if ($preparedItems === []) {
            return back()->withInput()->withErrors(['items' => 'Please add at least one valid product.']);
        }

        $subtotal = round($subtotal, 2);
        $discountAmount = min($subtotal, round((float) ($validated['discount_amount'] ?? 0), 2));
        $taxableAmount = max(0, round($subtotal - $discountAmount, 2));
        $taxAmount = round((float) ($validated['tax_amount'] ?? 0), 2);
        $calculatedTotal = round($taxableAmount + $taxAmount, 2);

        $totalAmount = isset($validated['edited_total_amount']) && $validated['edited_total_amount'] !== ''
            ? max(0, round((float) $validated['edited_total_amount'], 2))
            : $calculatedTotal;

        $isSplit = (bool) ($validated['is_split_payment'] ?? false);
        $paymentRows = [];

        if ($isSplit) {
            $splits = collect($validated['split_payments'] ?? [])
                ->filter(fn (array $s): bool => (float) ($s['amount'] ?? 0) > 0)
                ->values();

            if ($splits->isEmpty()) {
                return back()->withInput()->withErrors(['split_payments' => 'Add at least one split payment amount.']);
            }

            $totalPaid = round((float) $splits->sum('amount'), 2);
            if ($totalPaid > $totalAmount + 0.01) {
                return back()->withInput()->withErrors(['split_payments' => 'Split payment total cannot exceed the Total Purchase Amount.']);
            }

            foreach ($splits as $split) {
                $paymentRows[] = [
                    'payment_method' => $split['method'],
                    'amount' => round((float) $split['amount'], 2),
                    'payment_reference' => $split['reference'] ?? null,
                ];
            }
            $primaryMethod = 'Split';
        } else {
            $primaryMethod = (string) ($validated['payment_method'] ?? 'Cash');
            $totalPaid = isset($validated['total_paid']) && $validated['total_paid'] !== ''
                ? round((float) $validated['total_paid'], 2)
                : $totalAmount;

            if ($totalPaid > $totalAmount + 0.01) {
                return back()->withInput()->withErrors(['total_paid' => 'Total Paid cannot exceed Total Purchase Amount.']);
            }

            if ($totalPaid > 0) {
                $paymentRows[] = [
                    'payment_method' => $primaryMethod,
                    'amount' => $totalPaid,
                    'payment_reference' => $validated['payment_reference'] ?? null,
                ];
            }
        }

        $totalPaid = min($totalAmount, max(0, round($totalPaid, 2)));
        $balanceDue = max(0, round($totalAmount - $totalPaid, 2));
        $paymentStatus = $balanceDue <= 0.009 ? 'paid' : ($totalPaid > 0 ? 'partial' : 'pending');
        $syncStock = (bool) ($validated['sync_stock'] ?? true);

        $purchase = DB::transaction(function () use (
            $validated,
            $preparedItems,
            $subtotal,
            $discountAmount,
            $taxableAmount,
            $taxAmount,
            $totalAmount,
            $totalPaid,
            $balanceDue,
            $primaryMethod,
            $paymentStatus,
            $isSplit,
            $paymentRows,
            $syncStock
        ): Purchase {
            $vendor = $this->resolveOrCreateVendor($validated);

            $purchaseNumber = 'PUR-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
            while (Purchase::where('purchase_number', $purchaseNumber)->exists()) {
                $purchaseNumber = 'PUR-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
            }

            $purchase = Purchase::create([
                'purchase_number' => $purchaseNumber,
                'vendor_id' => $vendor->id,
                'supplier_name' => $vendor->name,
                'supplier_phone' => $vendor->phone,
                'supplier_email' => $vendor->email,
                'vendor_gstin' => $vendor->gstin,
                'invoice_number' => $validated['invoice_number'] ?? null,
                'purchase_date' => $validated['purchase_date'],
                'payment_method' => $primaryMethod,
                'payment_status' => $paymentStatus,
                'is_split_payment' => $isSplit,
                'payment_reference' => $isSplit ? null : ($validated['payment_reference'] ?? null),
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'taxable_amount' => $taxableAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'total_paid' => $totalPaid,
                'balance_due' => $balanceDue,
                'notes' => $validated['notes'] ?? null,
                'stock_synced' => $syncStock,
                'created_by' => auth()->id(),
            ]);

            foreach ($preparedItems as $item) {
                $purchase->items()->create([
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'sku' => $item['sku'],
                    'quantity' => $item['quantity'],
                    'unit_cost' => $item['unit_cost'],
                    'line_total' => $item['line_total'],
                ]);

                // Update latest cost_price on product without altering stock directly
                $item['product']->update(['cost_price' => $item['unit_cost']]);

                if ($syncStock) {
                    $this->stockService->adjustStock(
                        $item['product'],
                        $item['quantity'],
                        'restock',
                        auth()->id(),
                        "Purchase #{$purchase->purchase_number}"
                    );
                }
            }

            foreach ($paymentRows as $pRow) {
                $purchase->payments()->create([
                    'payment_method' => $pRow['payment_method'],
                    'amount' => $pRow['amount'],
                    'payment_reference' => $pRow['payment_reference'],
                    'paid_at' => $validated['purchase_date'],
                    'created_by' => auth()->id(),
                ]);
            }

            return $purchase;
        });

        return redirect()
            ->route('admin.purchases.show', $purchase)
            ->with('success', "Purchase record {$purchase->purchase_number} saved successfully.");
    }

    /**
     * Quick-create a minimal product from Purchase Entry without adding unintended stock.
     */
    public function quickStoreProduct(Request $request): JsonResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'numeric_price' => ['nullable', 'integer', 'min:0'],
            'original_price' => ['nullable', 'numeric', 'min:0'],
            'sku' => ['nullable', 'string', 'max:100'],
            'barcode' => ['nullable', 'string', 'max:64', 'unique:products,barcode'],
        ]);

        $category = ! empty($validated['category_id'])
            ? Category::find($validated['category_id'])
            : null;

        $product = DB::transaction(function () use ($validated, $category): Product {
            $barcodeService = app(BarcodeGeneratorService::class);
            $slug = $barcodeService->generateUniqueSlug($validated['name']);
            $sku = ! empty($validated['sku'])
                ? trim((string) $validated['sku'])
                : $barcodeService->generateUniqueSku();

            $sellingPrice = (int) ($validated['numeric_price'] ?? 0);
            $costPrice = isset($validated['cost_price']) && $validated['cost_price'] !== ''
                ? round((float) $validated['cost_price'], 2)
                : null;
            $mrp = isset($validated['original_price']) && $validated['original_price'] !== ''
                ? (int) round((float) $validated['original_price'])
                : null;

            $data = [
                'name' => trim($validated['name']),
                'slug' => $slug,
                'sku' => $sku,
                'category_id' => $category?->id,
                'category' => $category?->name ?? 'Uncategorized',
                'category_slug' => $category?->slug ?? 'uncategorized',
                'category_slugs' => $category ? [$category->slug] : [],
                'price' => '₹'.number_format($sellingPrice),
                'numeric_price' => $sellingPrice,
                'original_price' => $mrp ? '₹'.number_format($mrp) : ($costPrice !== null ? '₹'.number_format($costPrice, 0) : null),
                'image' => null,
                'stock_quantity' => 0,
                'opening_stock' => 0,
                'in_stock' => false,
                'gst_rate' => 5.0,
                'hsn_code' => '6304',
            ];

            if (Schema::hasColumn('products', 'barcode')) {
                $data['barcode'] = ! empty($validated['barcode'])
                    ? trim((string) $validated['barcode'])
                    : $barcodeService->generateUniqueBarcode($category);
            }
            if (Schema::hasColumn('products', 'cost_price')) {
                $data['cost_price'] = $costPrice;
            }
            if (Schema::hasColumn('products', 'is_active')) {
                $data['is_active'] = false;
            }

            $product = Product::create($data);

            return $product->fresh();
        });

        return response()->json([
            'product' => $this->formatProductForJs($product),
        ], 201);
    }

    /**
     * Show a single Purchase Record, its itemized breakdown, and payment history.
     */
    public function show(Purchase $purchase): View
    {
        $purchase->load(['items.product', 'payments.creator:id,name', 'vendor', 'creator:id,name']);

        return view('admin.purchases.show', [
            'purchase' => $purchase,
        ]);
    }

    /**
     * Record an additional partial/balance payment against an existing Purchase Record.
     */
    public function storePayment(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:Cash,UPI,Card,Bank Transfer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'paid_at' => ['required', 'date'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $amount = round((float) $validated['amount'], 2);
        $currentBalance = round((float) $purchase->balance_due, 2);

        if ($amount > $currentBalance + 0.01) {
            return back()
                ->withInput()
                ->withErrors(['amount' => "Payment amount (₹{$amount}) cannot exceed remaining balance due (₹{$currentBalance})."]);
        }

        DB::transaction(function () use ($purchase, $validated, $amount): void {
            PurchasePayment::create([
                'purchase_id' => $purchase->id,
                'payment_method' => $validated['payment_method'],
                'amount' => $amount,
                'payment_reference' => $validated['payment_reference'] ?? null,
                'paid_at' => $validated['paid_at'],
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $newTotalPaid = min((float) $purchase->total_amount, round((float) $purchase->total_paid + $amount, 2));
            $newBalanceDue = max(0, round((float) $purchase->total_amount - $newTotalPaid, 2));
            $newStatus = $newBalanceDue <= 0.009 ? 'paid' : 'partial';

            $purchase->update([
                'total_paid' => $newTotalPaid,
                'balance_due' => $newBalanceDue,
                'payment_status' => $newStatus,
            ]);
        });

        return redirect()
            ->route('admin.purchases.show', $purchase)
            ->with('success', 'Additional payment recorded and balance updated.');
    }

    /**
     * Delete a Purchase Record (Admin only).
     */
    public function destroy(Purchase $purchase): RedirectResponse
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $number = $purchase->purchase_number;
        $purchase->delete();

        return redirect()
            ->route('admin.purchases.index')
            ->with('success', "Purchase record {$number} deleted.");
    }

    /**
     * Reuse an existing vendor or create/update one from the purchase form.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function resolveOrCreateVendor(array $validated): Vendor
    {
        if (! empty($validated['vendor_id'])) {
            $vendor = Vendor::findOrFail((int) $validated['vendor_id']);
            $vendor->update([
                'name' => trim((string) $validated['supplier_name']),
                'phone' => trim((string) $validated['supplier_phone']),
                'email' => $validated['supplier_email'] ?: $vendor->email,
                'gstin' => $validated['vendor_gstin'] ?: $vendor->gstin,
            ]);

            return $vendor;
        }

        $existing = Vendor::where('phone', trim((string) $validated['supplier_phone']))
            ->orWhere('name', trim((string) $validated['supplier_name']))
            ->first();

        if ($existing) {
            $existing->update([
                'name' => trim((string) $validated['supplier_name']),
                'phone' => trim((string) $validated['supplier_phone']),
                'email' => $validated['supplier_email'] ?: $existing->email,
                'gstin' => $validated['vendor_gstin'] ?: $existing->gstin,
            ]);

            return $existing;
        }

        return Vendor::create([
            'name' => trim((string) $validated['supplier_name']),
            'phone' => trim((string) $validated['supplier_phone']),
            'email' => $validated['supplier_email'] ?? null,
            'gstin' => $validated['vendor_gstin'] ?? null,
        ]);
    }

    /**
     * Format a Product model for the Purchase Entry JS search/barcode state.
     *
     * @return array<string, mixed>
     */
    protected function formatProductForJs(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku ?? '',
            'barcode' => $product->barcodeValue(),
            'category' => $product->category ?? '',
            'cost_price' => (float) ($product->cost_price ?? $product->numeric_price ?? 0),
            'selling_price' => (float) ($product->numeric_price ?? 0),
            'stock_quantity' => (int) $product->stock_quantity,
        ];
    }
}
