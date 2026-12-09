<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockService;
use App\Support\SimpleXlsxExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $query = $this->buildFilteredStockQuery($request);
        $search = $request->input('search');
        $status = $request->input('stock_status');

        $products = $query->orderBy('stock_quantity', 'asc')->paginate(15)->withQueryString();

        // Stock Dashboard Statistics
        $totalProducts = Product::count();
        $totalAvailableStock = (int) Product::sum('stock_quantity');
        $totalSoldQuantity = (int) Product::sum('sold_quantity');
        $lowStockProducts = Product::where('stock_quantity', '>', 0)
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->count();
        $outOfStockProducts = Product::where('stock_quantity', '<=', 0)->count();

        $recentlyAddedStock = StockMovement::whereIn('movement_type', ['initial', 'restock'])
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
            'recentlyAddedStock' => $recentlyAddedStock,
            'search' => $search,
            'statusFilter' => $status,
        ]);
    }

    /**
     * Adjust stock by setting the new balance count with an audit reason.
     */
    public function adjust(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $newBalance = (int) $validated['stock_quantity'];
        $delta = $newBalance - (int) $product->stock_quantity;

        if ($delta !== 0) {
            $this->stockService->adjustStock(
                $product,
                $delta,
                'manual_adjustment',
                auth()->id(),
                $validated['reason'] ?: 'Manual balance adjustment'
            );
        }

        return back()->with('success', "Stock updated for '{$product->name}'. Balance set to {$newBalance} (".($delta >= 0 ? "+{$delta}" : "{$delta}").').');
    }

    /**
     * Stock Movements Audit Trail.
     */
    public function movements(Request $request): View
    {
        $movements = $this->buildFilteredMovementsQuery($request)
            ->orderBy('id', 'desc')
            ->paginate(20)
            ->withQueryString();
        $products = Product::orderBy('name')->get(['id', 'name', 'sku']);

        return view('admin.stock.movements', [
            'movements' => $movements,
            'products' => $products,
            'typeFilter' => $request->input('movement_type'),
            'productFilter' => $request->input('product_id'),
            'search' => $request->input('search'),
        ]);
    }

    /**
     * Export filtered stock movement history as Excel (.xlsx).
     */
    public function exportMovementsExcel(Request $request): Response
    {
        $movements = $this->buildFilteredMovementsQuery($request)
            ->orderBy('id', 'desc')
            ->get();

        $headers = [
            'Date & Time',
            'Product Name',
            'SKU',
            'Movement Type',
            'Previous Qty',
            'Change',
            'Updated Qty',
            'Attributed To',
            'Reason / Ref',
        ];

        $rows = $movements->map(static function (StockMovement $m): array {
            $attributed = $m->user
                ? $m->user->name.' ('.ucfirst($m->user->role->value ?? 'Staff').')'
                : ($m->order ? 'Order #'.$m->order->order_number : 'System');

            return [
                $m->created_at ? $m->created_at->format('d M Y, h:i A') : '',
                $m->product ? (string) $m->product->name : 'Deleted Product',
                (string) ($m->product?->sku ?? ''),
                strtoupper(str_replace('_', ' ', (string) $m->movement_type)),
                (int) $m->previous_quantity,
                $m->quantity_changed > 0 ? '+'.$m->quantity_changed : (string) $m->quantity_changed,
                (int) $m->updated_quantity,
                $attributed,
                (string) ($m->reason ?? ''),
            ];
        })->all();

        $binary = SimpleXlsxExporter::build($headers, $rows, 'Stock Movements');
        $filename = 'stock-movements-'.now()->format('Y-m-d-His').'.xlsx';

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Export filtered stock movement history as PDF (.pdf).
     */
    public function exportMovementsPdf(Request $request): Response
    {
        $movements = $this->buildFilteredMovementsQuery($request)
            ->orderBy('id', 'desc')
            ->get();

        $pdf = Pdf::loadView('admin.stock.movements-pdf', [
            'movements' => $movements,
            'generatedAt' => now(),
            'search' => $request->input('search'),
            'typeFilter' => $request->input('movement_type'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('stock-movements-'.now()->format('Y-m-d-His').'.pdf');
    }

    protected function buildFilteredMovementsQuery(Request $request): Builder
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

        return $query;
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
        $totalStockAdded = (int) StockMovement::whereIn('movement_type', ['initial', 'restock'])->sum('quantity_changed');

        return view('admin.stock.analysis', [
            'bestSellers' => $bestSellers,
            'slowMoving' => $slowMoving,
            'totalUnitsSold' => $totalUnitsSold,
            'totalCurrentStock' => $totalCurrentStock,
            'totalStockAdded' => $totalStockAdded,
        ]);
    }

    /**
     * Export current/filtered stock report as Excel (.xlsx).
     */
    public function exportExcel(Request $request): Response
    {
        $products = $this->buildFilteredStockQuery($request)
            ->orderBy('stock_quantity', 'asc')
            ->get();

        $headers = [
            'Product ID',
            'SKU',
            'Product Name',
            'Category',
            'Subcategory',
            'HSN Code',
            'Current Stock Qty',
            'Low Stock Threshold',
            'Units Sold',
            'Unit Price (INR)',
            'Available Stock Status',
        ];

        $rows = $products->map(function (Product $p): array {
            [$mainCat, $subCat] = $this->resolveCategoryAndSubcategory($p);

            return [
                (int) $p->id,
                (string) ($p->sku ?? ''),
                (string) $p->name,
                $mainCat,
                $subCat,
                (string) ($p->hsn_code ?? ''),
                (int) $p->stock_quantity,
                (int) ($p->low_stock_threshold ?: 10),
                (int) $p->sold_quantity,
                (float) $p->numeric_price,
                $this->stockStatusLabel($p),
            ];
        })->all();

        $binary = SimpleXlsxExporter::build($headers, $rows, 'Stock Report');
        $filename = 'stock-report-'.now()->format('Y-m-d-His').'.xlsx';

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Export current/filtered stock report as PDF (.pdf).
     */
    public function exportPdf(Request $request): Response
    {
        $products = $this->buildFilteredStockQuery($request)
            ->orderBy('stock_quantity', 'asc')
            ->get();

        $rows = $products->map(function (Product $p): array {
            [$mainCat, $subCat] = $this->resolveCategoryAndSubcategory($p);

            return [
                'id' => $p->id,
                'sku' => $p->sku ?? '—',
                'name' => $p->name,
                'category' => $mainCat,
                'subcategory' => $subCat,
                'stock_quantity' => (int) $p->stock_quantity,
                'low_stock_threshold' => (int) ($p->low_stock_threshold ?: 10),
                'sold_quantity' => (int) $p->sold_quantity,
                'numeric_price' => (float) $p->numeric_price,
                'status' => $this->stockStatusLabel($p),
            ];
        })->all();

        $pdf = Pdf::loadView('admin.stock.pdf', [
            'rows' => $rows,
            'generatedAt' => now(),
            'search' => $request->input('search'),
            'statusFilter' => $request->input('stock_status'),
            'totalUnits' => $products->sum('stock_quantity'),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('stock-report-'.now()->format('Y-m-d-His').'.pdf');
    }

    protected function buildFilteredStockQuery(Request $request): Builder
    {
        $query = Product::query()->with(['categoryItem.parent']);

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

        return $query;
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function resolveCategoryAndSubcategory(Product $product): array
    {
        $cat = $product->categoryItem;
        if (! $cat) {
            return [$product->category ?: 'Uncategorized', '—'];
        }
        if ($cat->parent) {
            $ancestors = $cat->ancestors;
            $root = $ancestors->first() ?: $cat->parent;
            $subParts = $ancestors->skip(1)->pluck('name')->push($cat->name)->implode(' > ');

            return [$root->name, $subParts ?: $cat->name];
        }

        return [$cat->name, '—'];
    }

    protected function stockStatusLabel(Product $product): string
    {
        if ($product->stock_quantity <= 0) {
            return 'Out of Stock';
        }
        if ($product->stock_quantity <= ($product->low_stock_threshold ?: 10)) {
            return 'Low Stock';
        }

        return 'In Stock';
    }
}
