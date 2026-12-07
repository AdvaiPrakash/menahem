<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountTransaction;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\PurchaseService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PurchaseController extends Controller
{
    public function __construct(
        protected PurchaseService $purchaseService
    ) {}

    /**
     * Purchase Entry History & Summary.
     */
    public function index(Request $request): View
    {
        $query = Purchase::query()->with(['items', 'creator', 'updater']);

        if ($dateFrom = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('purchase_date', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('purchase_date', '<=', $dateTo);
        }

        if ($status = trim((string) $request->input('status', ''))) {
            $query->where('status', $status);
        }

        if ($productId = trim((string) $request->input('product_id', ''))) {
            $query->whereHas('items', fn ($q) => $q->where('product_id', (int) $productId));
        }

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%")
                    ->orWhereHas('items', fn ($iq) => $iq->where('product_name', 'like', "%{$search}%"));
            });
        }

        $purchases = (clone $query)
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $activeSummary = (clone $query)->where('status', 'completed')->get(['subtotal', 'additional_expenses', 'total_amount']);

        return view('admin.purchases.index', [
            'purchases' => $purchases,
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku']),
            'summary' => [
                'count' => $activeSummary->count(),
                'subtotal' => round((float) $activeSummary->sum('subtotal'), 2),
                'additional_expenses' => round((float) $activeSummary->sum('additional_expenses'), 2),
                'total_amount' => round((float) $activeSummary->sum('total_amount'), 2),
            ],
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'status' => (string) $request->input('status', ''),
                'product_id' => (string) $request->input('product_id', ''),
                'search' => (string) $request->input('search', ''),
            ],
        ]);
    }

    /**
     * Show the Create Purchase Entry form.
     */
    public function create(): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $products = Product::orderBy('name')->get(['id', 'name', 'sku', 'stock_quantity', 'cost_price', 'numeric_price']);

        return view('admin.purchases.form', [
            'purchase' => null,
            'products' => $products,
            'suggestedReference' => $this->purchaseService->generateReferenceNumber(),
            'defaultDate' => Carbon::now()->toDateString(),
        ]);
    }

    /**
     * Store a new purchase entry.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'reference_number' => ['required', 'string', 'max:64', Rule::unique('purchases', 'reference_number')],
            'purchase_date' => ['required', 'date'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'supplier_contact' => ['nullable', 'string', 'max:100'],
            'payment_method' => ['required', 'in:Cash,UPI,Bank Transfer,Card,Credit / Payable'],
            'payment_status' => ['nullable', 'in:paid,unpaid,partial'],
            'additional_expenses' => ['nullable', 'numeric', 'min:0'],
            'additional_expense_notes' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $purchase = $this->purchaseService->createPurchase($validated, auth()->id());

        return redirect()
            ->route('admin.purchases.show', $purchase)
            ->with('success', "Purchase Entry #{$purchase->reference_number} saved. Stock and Accounts updated.");
    }

    /**
     * View a single purchase entry with its items, stock movements, and accounting impact.
     */
    public function show(Purchase $purchase): View
    {
        $purchase->load(['items.product', 'expense', 'stockMovements.product', 'creator', 'updater']);

        $ledgerEntries = AccountTransaction::whereIn('source_type', ['purchase', 'purchase_edit', 'purchase_cancellation'])
            ->where('source_id', $purchase->id)
            ->orderBy('id')
            ->get();

        return view('admin.purchases.show', [
            'purchase' => $purchase,
            'ledgerEntries' => $ledgerEntries,
        ]);
    }

    /**
     * Show the Edit Purchase Entry form.
     */
    public function edit(Purchase $purchase): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        if ($purchase->isCancelled()) {
            abort(403, 'Cancelled purchase entries cannot be edited.');
        }

        $purchase->load('items');
        $products = Product::orderBy('name')->get(['id', 'name', 'sku', 'stock_quantity', 'cost_price', 'numeric_price']);

        return view('admin.purchases.form', [
            'purchase' => $purchase,
            'products' => $products,
            'suggestedReference' => $purchase->reference_number,
            'defaultDate' => $purchase->purchase_date?->toDateString() ?? Carbon::now()->toDateString(),
        ]);
    }

    /**
     * Update an existing purchase entry with stock & accounting delta reconciliation.
     */
    public function update(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'purchase_date' => ['required', 'date'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'supplier_contact' => ['nullable', 'string', 'max:100'],
            'payment_method' => ['required', 'in:Cash,UPI,Bank Transfer,Card,Credit / Payable'],
            'payment_status' => ['nullable', 'in:paid,unpaid,partial'],
            'additional_expenses' => ['nullable', 'numeric', 'min:0'],
            'additional_expense_notes' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $updated = $this->purchaseService->updatePurchase($purchase, $validated, auth()->id());

        return redirect()
            ->route('admin.purchases.show', $updated)
            ->with('success', "Purchase Entry #{$updated->reference_number} updated. Stock & Accounts reconciled.");
    }

    /**
     * Cancel / reverse a purchase entry.
     */
    public function cancel(Request $request, Purchase $purchase): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:255'],
        ]);

        $this->purchaseService->cancelPurchase($purchase, $validated['cancellation_reason'], auth()->id());

        return redirect()
            ->route('admin.purchases.show', $purchase)
            ->with('success', "Purchase Entry #{$purchase->reference_number} cancelled with stock & accounting reversal.");
    }
}
