<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\Vendor;
use App\Services\PurchaseService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public const PAYMENT_METHODS = [
        'Cash',
        'UPI',
        'Card',
        'Bank Transfer',
        'Cheque',
        'Credit / Pay Later',
    ];

    public function __construct(
        protected PurchaseService $purchaseService,
        protected QrCodeService $qrCodeService
    ) {}

    /**
     * List all saved purchase entries.
     */
    public function index(Request $request): View
    {
        if (! Schema::hasTable('purchases')) {
            return view('admin.purchases.index', [
                'purchases' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15),
                'totalPurchases' => 0,
                'totalAmount' => 0.0,
                'totalPaid' => 0.0,
                'totalBalance' => 0.0,
                'search' => '',
                'paymentStatus' => null,
                'fromDate' => null,
                'toDate' => null,
            ]);
        }

        $query = Purchase::query()->withCount('items');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('purchase_number', 'like', "%{$search}%")
                    ->orWhere('vendor_name', 'like', "%{$search}%")
                    ->orWhere('vendor_phone', 'like', "%{$search}%")
                    ->orWhere('vendor_gst', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('payment_status')) {
            if ($status === 'paid') {
                $query->where('balance_amount', '<=', 0);
            } elseif ($status === 'partial') {
                $query->where('amount_paid', '>', 0)->where('balance_amount', '>', 0);
            } elseif ($status === 'unpaid') {
                $query->where('amount_paid', '<=', 0)->where('balance_amount', '>', 0);
            }
        }

        if ($from = $request->input('from_date')) {
            $query->whereDate('purchase_date', '>=', $from);
        }

        if ($to = $request->input('to_date')) {
            $query->whereDate('purchase_date', '<=', $to);
        }

        $purchases = $query
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $totalPurchases = Purchase::count();
        $totalAmount = (float) Purchase::sum('total_amount');
        $totalPaid = (float) Purchase::sum('amount_paid');
        $totalBalance = (float) Purchase::sum('balance_amount');

        return view('admin.purchases.index', [
            'purchases' => $purchases,
            'totalPurchases' => $totalPurchases,
            'totalAmount' => $totalAmount,
            'totalPaid' => $totalPaid,
            'totalBalance' => $totalBalance,
            'search' => $search,
            'paymentStatus' => $status,
            'fromDate' => $from,
            'toDate' => $to,
        ]);
    }

    /**
     * Show the Purchase Entry creation form.
     */
    public function create(): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        return view('admin.purchases.form', [
            'purchase' => null,
            'products' => $this->productOptions(),
            'vendors' => $this->vendorOptions(),
            'paymentMethods' => self::PAYMENT_METHODS,
            'submissionToken' => (string) Str::uuid(),
        ]);
    }

    /**
     * Store a new purchase entry and update stock inside a transaction.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $this->validatePurchaseRequest($request, true);
        $purchase = $this->purchaseService->createPurchase($validated, (int) auth()->id());

        return redirect()
            ->route('admin.purchases.show', $purchase)
            ->with('success', "Purchase {$purchase->purchase_number} recorded and stock updated successfully.");
    }

    /**
     * Display complete details for a saved purchase.
     */
    public function show(Purchase $purchase): View
    {
        $purchase->load([
            'vendor',
            'items.product',
            'items.units',
            'stockMovements.product',
            'stockMovements.user',
            'creator',
            'updater',
        ]);

        $productQrSvgs = [];
        foreach ($purchase->items as $item) {
            if ($item->product) {
                $code = $item->product->ensureUniqueCode();
                $url = route('admin.qr.resolve', ['code' => $code]);
                $productQrSvgs[$item->product->id] = $this->qrCodeService->svg($url, 112, 2);
            }
        }

        return view('admin.purchases.show', [
            'purchase' => $purchase,
            'productQrSvgs' => $productQrSvgs,
        ]);
    }

    /**
     * Show the edit form for a saved purchase.
     */
    public function edit(Purchase $purchase): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $purchase->load(['items.product', 'vendor']);

        return view('admin.purchases.form', [
            'purchase' => $purchase,
            'products' => $this->productOptions(),
            'vendors' => $this->vendorOptions(),
            'paymentMethods' => self::PAYMENT_METHODS,
            'submissionToken' => null,
        ]);
    }

    /**
     * Update a saved purchase and apply only the stock quantity delta.
     */
    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $this->validatePurchaseRequest($request, false);
        $updated = $this->purchaseService->updatePurchase($purchase, $validated, (int) auth()->id());

        return redirect()
            ->route('admin.purchases.show', $updated)
            ->with('success', "Purchase {$updated->purchase_number} updated and stock difference applied.");
    }

    /**
     * Print-friendly QR Code label sheet for a purchase (product-level or unit-level).
     */
    public function printQr(Request $request, Purchase $purchase): View
    {
        $purchase->load(['items.product', 'items.units']);
        $mode = $request->input('mode', 'unit') === 'product' ? 'product' : 'unit';

        $labels = [];

        if ($mode === 'product') {
            foreach ($purchase->items as $item) {
                if (! $item->product) {
                    continue;
                }
                $code = $item->product->ensureUniqueCode();
                $url = route('admin.qr.resolve', ['code' => $code]);
                $labels[] = [
                    'title' => $item->product->name,
                    'subtitle' => $item->product->sku ? "SKU: {$item->product->sku}" : 'Product Model',
                    'code' => $code,
                    'meta' => "Qty Purchased: {$item->quantity} • Purchase: {$purchase->purchase_number}",
                    'svg' => $this->qrCodeService->svg($url, 140, 2),
                ];
            }
        } else {
            foreach ($purchase->items as $item) {
                if (! $item->product) {
                    continue;
                }
                foreach ($item->units as $unit) {
                    $url = route('admin.qr.resolve', ['code' => $unit->unit_code]);
                    $labels[] = [
                        'title' => $item->product->name,
                        'subtitle' => $item->product->sku ? "SKU: {$item->product->sku}" : 'Physical Stock Unit',
                        'code' => $unit->unit_code,
                        'meta' => "Purchase: {$purchase->purchase_number}",
                        'svg' => $this->qrCodeService->svg($url, 140, 2),
                    ];
                }
            }
        }

        return view('admin.purchases.qr', [
            'purchase' => $purchase,
            'product' => null,
            'mode' => $mode,
            'labels' => $labels,
        ]);
    }

    /**
     * Print-friendly QR Code view for a single product (model + in-stock units).
     */
    public function productQr(Request $request, Product $product): View
    {
        $productCode = $product->ensureUniqueCode();
        $mode = $request->input('mode', 'product') === 'unit' ? 'unit' : 'product';

        $labels = [];
        if ($mode === 'unit') {
            $units = $product->units()->where('status', 'in_stock')->orderBy('id')->get();
            foreach ($units as $unit) {
                $url = route('admin.qr.resolve', ['code' => $unit->unit_code]);
                $labels[] = [
                    'title' => $product->name,
                    'subtitle' => $product->sku ? "SKU: {$product->sku}" : 'Physical Stock Unit',
                    'code' => $unit->unit_code,
                    'meta' => 'Unit Status: '.ucfirst(str_replace('_', ' ', $unit->status)),
                    'svg' => $this->qrCodeService->svg($url, 140, 2),
                ];
            }
        } else {
            $url = route('admin.qr.resolve', ['code' => $productCode]);
            $labels[] = [
                'title' => $product->name,
                'subtitle' => $product->sku ? "SKU: {$product->sku}" : 'Product Model',
                'code' => $productCode,
                'meta' => "Current Stock: {$product->stock_quantity} • Price: {$product->effectiveFormattedPrice()}",
                'svg' => $this->qrCodeService->svg($url, 160, 2),
            ];
        }

        return view('admin.purchases.qr', [
            'purchase' => null,
            'product' => $product,
            'mode' => $mode,
            'labels' => $labels,
        ]);
    }

    /**
     * Resolve a scanned QR code (Product unique_code or ProductUnit unit_code).
     */
    public function resolveQr(string $code): View
    {
        $unit = ProductUnit::with(['product.categoryItem', 'purchase.vendor', 'purchaseItem'])
            ->where('unit_code', $code)
            ->first();

        $product = $unit?->product ?? Product::with('categoryItem')
            ->where('unique_code', $code)
            ->orWhere('sku', $code)
            ->first();

        abort_if(! $product, 404, 'No product or stock unit matches this QR identification code.');

        $productCode = $product->ensureUniqueCode();
        $qrSvg = $this->qrCodeService->svg(route('admin.qr.resolve', ['code' => $unit?->unit_code ?? $productCode]), 150, 2);

        return view('admin.purchases.qr-resolve', [
            'code' => $code,
            'unit' => $unit,
            'product' => $product,
            'qrSvg' => $qrSvg,
        ]);
    }

    /**
     * Validate Purchase Entry create/update requests.
     *
     * @return array<string, mixed>
     */
    protected function validatePurchaseRequest(Request $request, bool $isCreate): array
    {
        $rules = [
            'vendor_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'vendor_name' => ['required', 'string', 'max:255'],
            'vendor_gst' => ['nullable', 'string', 'max:50'],
            'vendor_address' => ['nullable', 'string', 'max:1000'],
            'vendor_phone' => ['nullable', 'string', 'max:30'],
            'purchase_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'in:'.implode(',', self::PAYMENT_METHODS)],
            'amount_paid' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.product_details' => ['nullable', 'string', 'max:500'],
            'items.*.cost_price' => ['required', 'numeric', 'min:0'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];

        if ($isCreate) {
            $rules['submission_token'] = ['nullable', 'string', 'max:100'];
        }

        $validated = $request->validate($rules);

        $total = collect($validated['items'])->sum(
            static fn (array $row): float => round((float) $row['cost_price'] * (int) $row['quantity'], 2)
        );

        if ((float) $validated['amount_paid'] > round($total, 2)) {
            $request->validate([
                'amount_paid' => ['lte:'.round($total, 2)],
            ], [
                'amount_paid.lte' => 'Amount paid cannot exceed the total purchase amount.',
            ]);
        }

        return $validated;
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function productOptions()
    {
        $hasUniqueCode = Schema::hasColumn('products', 'unique_code');
        $columns = ['id', 'name', 'sku', 'category', 'numeric_price', 'stock_quantity', 'material'];
        if ($hasUniqueCode) {
            $columns[] = 'unique_code';
        }

        return Product::query()
            ->orderBy('name')
            ->get($columns)
            ->map(static fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'unique_code' => $hasUniqueCode ? $p->ensureUniqueCode() : ($p->sku ?: 'MNH-PRD-'.$p->id),
                'category' => $p->category,
                'material' => $p->material,
                'selling_price' => (float) $p->numeric_price,
                'stock_quantity' => (int) $p->stock_quantity,
            ])
            ->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function vendorOptions()
    {
        if (! Schema::hasTable('vendors')) {
            return collect();
        }

        return Vendor::query()
            ->orderBy('name')
            ->get(['id', 'name', 'gst_number', 'address', 'phone'])
            ->map(static fn (Vendor $v): array => [
                'id' => $v->id,
                'name' => $v->name,
                'gst_number' => $v->gst_number ?? '',
                'address' => $v->address ?? '',
                'phone' => $v->phone ?? '',
            ])
            ->values();
    }
}
