<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Stock Management Dashboard & Product Stock List.
     */
    public function index(Request $request): View
    {
        $query = Product::query()->with(['categoryItem']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('hsn_code', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('stock_status')) {
            if ($status === 'out_of_stock') {
                $query->where('stock_quantity', '<=', 0);
            } elseif ($status === 'low_stock') {
                $query->where('stock_quantity', '>', 0)
                    ->whereColumn('stock_quantity', '<=', 'low_stock_threshold');
            } elseif ($status === 'in_stock') {
                $query->whereColumn('stock_quantity', '>', 'low_stock_threshold');
            }
        }

        $products = $query->orderBy('stock_quantity', 'asc')->paginate(15)->withQueryString();

        // Stock Dashboard Statistics
        $totalProducts = Product::count();
        $totalAvailableStock = (int) Product::sum('stock_quantity');
        $totalSoldQuantity = (int) Product::sum('sold_quantity');
        $lowStockProducts = Product::where('stock_quantity', '>', 0)
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->count();
        $outOfStockProducts = Product::where('stock_quantity', '<=', 0)->count();
        $totalStockValue = Schema::hasColumn('products', 'cost_price')
            ? round((float) Product::sum(DB::raw('stock_quantity * cost_price')), 2)
            : 0.0;

        $recentlyAddedStock = StockMovement::whereIn('movement_type', ['initial', 'restock', 'purchase'])
            ->latest()
            ->take(5)
            ->with(['product', 'user'])
            ->get();

        return view('admin.stock.index', [
            'products' => $products,
            'totalProducts' => $totalProducts,
            'totalAvailableStock' => $totalAvailableStock,
            'totalSoldQuantity' => $totalSoldQuantity,
            'lowStockProducts' => $lowStockProducts,
            'outOfStockProducts' => $outOfStockProducts,
            'totalStockValue' => $totalStockValue,
            'recentlyAddedStock' => $recentlyAddedStock,
            'search' => $search,
            'statusFilter' => $status,
        ]);
    }

    /**
     * Adjust stock for a product (add, reduce, record damaged, manual adjustment).
     */
    public function adjust(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'movement_type' => ['required', 'in:restock,damaged,manual_adjustment,returned'],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $qty = (int) $validated['quantity'];
        $movementType = $validated['movement_type'];
        $userId = auth()->id();

        if ($movementType === 'damaged') {
            $adjustment = $this->stockService->createStockAdjustment($product, [
                'adjustment_type' => 'damaged',
                'quantity' => $qty,
                'adjustment_date' => Carbon::now()->toDateString(),
                'reason' => $validated['reason'] ?: 'Damaged stock recorded',
            ], $userId);

            return back()->with('success', "Damaged stock recorded for '{$product->name}' (-{$qty} units, Ref: {$adjustment->reference_number}).");
        }

        if ($movementType === 'manual_adjustment') {
            $direction = $request->input('adjustment_direction', 'add');
            $adjType = $direction === 'reduce' ? 'manual_reduce' : 'manual_add';
            $adjustment = $this->stockService->createStockAdjustment($product, [
                'adjustment_type' => $adjType,
                'quantity' => $qty,
                'adjustment_date' => Carbon::now()->toDateString(),
                'reason' => $validated['reason'] ?: 'Manual stock adjustment',
            ], $userId);

            $deltaStr = $adjustment->quantity_changed > 0 ? "+{$adjustment->quantity_changed}" : "{$adjustment->quantity_changed}";

            return back()->with('success', "Stock adjusted for '{$product->name}' ({$deltaStr} units, Ref: {$adjustment->reference_number}).");
        }

        $this->stockService->adjustStock($product, $qty, $movementType, $userId, $validated['reason'] ?? null);

        return back()->with('success', "Stock updated for '{$product->name}'. Quantity change: +{$qty}");
    }

    /**
     * Stock Adjustments & Damage / Loss History Page.
     */
    public function adjustments(Request $request): View
    {
        $query = StockAdjustment::query()->with(['product', 'user']);

        if ($type = trim((string) $request->input('adjustment_type', ''))) {
            $query->where('adjustment_type', $type);
        }

        if ($productId = trim((string) $request->input('product_id', ''))) {
            $query->where('product_id', (int) $productId);
        }

        if ($dateFrom = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('adjustment_date', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('adjustment_date', '<=', $dateTo);
        }

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
            });
        }

        $adjustments = (clone $query)->orderByDesc('adjustment_date')->orderByDesc('id')->paginate(20)->withQueryString();
        $products = Product::orderBy('name')->get(['id', 'name', 'sku', 'stock_quantity', 'cost_price']);

        $lossTotal = round((float) StockAdjustment::whereIn('adjustment_type', ['damaged', 'lost', 'write_off'])->sum('financial_impact'), 2);
        $lossUnits = (int) abs((int) StockAdjustment::whereIn('adjustment_type', ['damaged', 'lost', 'write_off'])->sum('quantity_changed'));

        return view('admin.stock.adjustments', [
            'adjustments' => $adjustments,
            'products' => $products,
            'lossTotal' => $lossTotal,
            'lossUnits' => $lossUnits,
            'filters' => [
                'adjustment_type' => (string) $request->input('adjustment_type', ''),
                'product_id' => (string) $request->input('product_id', ''),
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'search' => (string) $request->input('search', ''),
            ],
        ]);
    }

    /**
     * Store a structured stock adjustment (damaged, lost, write-off, manual add/reduce).
     */
    public function storeAdjustment(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'adjustment_type' => ['required', 'in:damaged,lost,write_off,manual_add,manual_reduce'],
            'quantity' => ['required', 'integer', 'min:1'],
            'adjustment_date' => ['required', 'date'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'financial_impact' => ['nullable', 'numeric', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $product = Product::findOrFail((int) $validated['product_id']);
        $adjustment = $this->stockService->createStockAdjustment($product, $validated, auth()->id());

        return back()->with('success', "Adjustment #{$adjustment->reference_number} recorded for '{$product->name}'. Stock and Accounts updated.");
    }

    /**
     * Stock Movements Audit Trail.
     */
    public function movements(Request $request): View
    {
        $query = StockMovement::query()->with(['product', 'user', 'order']);

        if ($type = $request->input('movement_type')) {
            $query->where('movement_type', $type);
        }

        if ($productId = $request->input('product_id')) {
            $query->where('product_id', $productId);
        }

        if ($search = $request->input('search')) {
            $query->whereHas('product', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $movements = $query->orderBy('id', 'desc')->paginate(20)->withQueryString();
        $products = Product::orderBy('name')->get(['id', 'name', 'sku']);

        return view('admin.stock.movements', [
            'movements' => $movements,
            'products' => $products,
            'typeFilter' => $type,
            'productFilter' => $productId,
            'search' => $search,
        ]);
    }

    /**
     * Stock Analytics & Performance View.
     */
    public function analysis(Request $request): View
    {
        $bestSellers = Product::orderBy('sold_quantity', 'desc')->take(10)->get();
        $slowMoving = Product::where('stock_quantity', '>', 0)
            ->orderBy('sold_quantity', 'asc')
            ->take(10)
            ->get();

        $totalUnitsSold = (int) Product::sum('sold_quantity');
        $totalCurrentStock = (int) Product::sum('stock_quantity');
        $totalStockAdded = (int) StockMovement::whereIn('movement_type', ['initial', 'restock', 'purchase'])->sum('quantity_changed');
        $totalStockValuation = round((float) Product::sum(DB::raw('stock_quantity * cost_price')), 2);
        $totalPurchaseValue = round((float) Purchase::where('status', 'completed')->sum('total_amount'), 2);
        $totalDamagedUnits = (int) abs((int) StockAdjustment::whereIn('adjustment_type', ['damaged', 'lost', 'write_off'])->sum('quantity_changed'));
        $totalDamagedValue = round((float) StockAdjustment::whereIn('adjustment_type', ['damaged', 'lost', 'write_off'])->sum('financial_impact'), 2);

        return view('admin.stock.analysis', [
            'bestSellers' => $bestSellers,
            'slowMoving' => $slowMoving,
            'totalUnitsSold' => $totalUnitsSold,
            'totalCurrentStock' => $totalCurrentStock,
            'totalStockAdded' => $totalStockAdded,
            'totalStockValuation' => $totalStockValuation,
            'totalPurchaseValue' => $totalPurchaseValue,
            'totalDamagedUnits' => $totalDamagedUnits,
            'totalDamagedValue' => $totalDamagedValue,
        ]);
    }
}
