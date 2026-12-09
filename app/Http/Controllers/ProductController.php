<?php

namespace App\Http\Controllers;

use App\Models\ClearanceItem;
use App\Models\Product;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Display the Menahem Product List Page.
     * Matches the reference e-commerce catalog layout and pulls from MySQL.
     */
    public function index(Request $request): View
    {
        $content = require resource_path('content.php');
        $catalog = $content['CATALOG'] ?? [];

        // Augment with database products if available
        try {
            $dbProductsQuery = Product::query()->where('in_stock', true)->orderBy('sort_order', 'asc');
            if (Schema::hasColumn('products', 'is_active')) {
                $dbProductsQuery->where('is_active', true);
            }
            if (ClearanceItem::tableExists()) {
                $dbProductsQuery->with('clearanceItem');
            }
            $dbProducts = $dbProductsQuery->get();
            if ($dbProducts->isNotEmpty()) {
                $catalog['products'] = $dbProducts
                    ->filter(static function (Product $p): bool {
                        $c = $p->clearanceItem;

                        return ! ($c && $c->is_active && ! $c->show_in_all_products);
                    })
                    ->map(function (Product $p): array {
                        return [
                            'id' => $p->id,
                            'name' => $p->name,
                            'sku' => $p->sku,
                            'barcode' => $p->barcode ?? null,
                            'category' => $p->category,
                            'category_slug' => $p->category_slug,
                            'category_slugs' => $p->category_slugs ?: [$p->category_slug],
                            'material' => $p->material,
                            'price' => $p->effectiveFormattedPrice(),
                            'numeric_price' => $p->effectivePrice(),
                            'original_price' => $p->effectiveOriginalPrice(),
                            'rating' => (float) $p->rating,
                            'reviews' => (int) $p->reviews,
                            'badge' => $p->badge,
                            'desc' => $p->desc,
                            'highlights' => is_array($p->highlights) ? $p->highlights : [],
                            'fabric_details' => is_array($p->fabric_details) ? $p->fabric_details : [],
                            'image' => $p->image,
                        ];
                    })
                    ->values()
                    ->all();
            }
        } catch (\Throwable $e) {
            // Keep content.php fallback
        }

        $selectedCategory = $request->query('category', 'all');

        $categoryInfo = null;
        $breadcrumbs = null;
        $parentBackUrl = route('categories.index');
        $parentBackName = 'Shop by Category';
        $targetCategorySlugs = [$selectedCategory];

        if ($selectedCategory !== 'all') {
            $resolved = CategoryService::findBySlug($selectedCategory);

            if ($resolved) {
                $categoryInfo = $resolved['node'];
                $breadcrumbs = CategoryService::getBreadcrumbs($resolved);
                $targetCategorySlugs = CategoryService::getAllLeafSlugs($categoryInfo);
                $targetCategorySlugs[] = $selectedCategory;

                if (! empty($categoryInfo['subcategories'])) {
                    // Category has its own subcategory overview page
                    $parentBackName = $categoryInfo['name'];
                    $parentBackUrl = url('/categories/'.$resolved['path']);
                } elseif (! empty($resolved['parent']) && ! empty($resolved['parent_path'])) {
                    // Leaf category: go back to its parent category overview page
                    $parentBackName = $resolved['parent']['name'];
                    $parentBackUrl = url('/categories/'.$resolved['parent_path']);
                }
            }
        }

        return view('products.index', [
            'content' => array_merge($content, ['CATALOG' => $catalog]),
            'catalog' => $catalog,
            'selectedCategory' => $selectedCategory,
            'categoryInfo' => $categoryInfo,
            'breadcrumbs' => $breadcrumbs,
            'parentBackUrl' => $parentBackUrl,
            'parentBackName' => $parentBackName,
            'targetCategorySlugs' => $targetCategorySlugs,
        ]);
    }

    /**
     * Real-time JSON product search endpoint for navbar and collections page.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);

        $rawQuery = trim((string) ($validated['q'] ?? ''));
        $categorySlug = trim((string) ($validated['category'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 12);

        if ($rawQuery === '' && ($categorySlug === '' || $categorySlug === 'all')) {
            return response()->json([
                'success' => true,
                'query' => '',
                'count' => 0,
                'products' => [],
            ]);
        }

        $escaped = addcslashes(mb_strtolower($rawQuery), '%_\\');
        $like = "%{$escaped}%";
        $hasBarcode = Schema::hasColumn('products', 'barcode');
        $hasIsActive = Schema::hasColumn('products', 'is_active');

        $query = Product::query()
            ->select([
                'id',
                'category_id',
                'name',
                'slug',
                'sku',
                'category',
                'category_slug',
                'category_slugs',
                'material',
                'price',
                'numeric_price',
                'original_price',
                'badge',
                'desc',
                'image',
                'in_stock',
                'stock_quantity',
                'sort_order',
            ])
            ->where('in_stock', true);

        if ($hasIsActive) {
            $query->where('is_active', true);
        }

        if (ClearanceItem::tableExists()) {
            $query->with('clearanceItem');
        }

        $query->with('categoryItem:id,name,slug');

        if ($categorySlug !== '' && $categorySlug !== 'all') {
            $resolved = CategoryService::findBySlug($categorySlug);
            $slugs = $resolved
                ? array_values(array_unique(array_merge(CategoryService::getAllLeafSlugs($resolved['node']), [$categorySlug])))
                : [$categorySlug];

            $query->where(function ($catQuery) use ($slugs): void {
                $catQuery->whereIn('category_slug', $slugs);
                foreach ($slugs as $slug) {
                    $catQuery->orWhereJsonContains('category_slugs', $slug);
                }
            });
        }

        if ($rawQuery !== '') {
            $query->where(function ($sub) use ($like, $hasBarcode): void {
                $sub->whereRaw('LOWER(products.name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.sku, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.slug, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.category, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.category_slug, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.material, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.badge, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.desc, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.highlights, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.fabric_details, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(products.wash_care, '')) LIKE ?", [$like])
                    ->orWhereHas('categoryItem', function ($cat) use ($like): void {
                        $cat->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(slug) LIKE ?', [$like]);
                    });

                if ($hasBarcode) {
                    $sub->orWhereRaw("LOWER(COALESCE(products.barcode, '')) LIKE ?", [$like]);
                }
            });
        }

        $products = $query
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'desc')
            ->limit($limit)
            ->get()
            ->filter(static function (Product $p): bool {
                $c = $p->clearanceItem;

                return ! ($c && $c->is_active && ! $c->show_in_all_products);
            })
            ->map(static fn (Product $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'category' => $p->category,
                'category_slug' => $p->category_slug,
                'material' => $p->material,
                'price' => $p->effectiveFormattedPrice(),
                'numeric_price' => $p->effectivePrice(),
                'original_price' => $p->effectiveOriginalPrice(),
                'badge' => $p->badge,
                'image' => $p->image ? (str_starts_with($p->image, 'http') || str_starts_with($p->image, '/') ? $p->image : asset($p->image)) : null,
                'in_stock' => (bool) $p->in_stock,
                'stock_quantity' => (int) $p->stock_quantity,
                'url' => route('products.show', ['id' => $p->id]),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'query' => $rawQuery,
            'count' => $products->count(),
            'products' => $products,
        ]);
    }

    /**
     * Display the Detailed Product Page.
     * Shows full gallery, specifications, care notes, quantity & WhatsApp buy action.
     */
    public function show(string|int $id): View
    {
        $content = require resource_path('content.php');
        $catalog = $content['CATALOG'] ?? [];
        $allProducts = $catalog['products'] ?? [];

        // Try resolving from database first
        $product = null;
        try {
            $dbProductQuery = Product::query();
            if (Schema::hasColumn('products', 'is_active')) {
                $dbProductQuery->where('is_active', true);
            }
            if (ClearanceItem::tableExists()) {
                $dbProductQuery->with('clearanceItem');
            }
            $dbProduct = $dbProductQuery->find($id);
            if ($dbProduct) {
                $product = [
                    'id' => $dbProduct->id,
                    'name' => $dbProduct->name,
                    'category' => $dbProduct->category,
                    'category_slug' => $dbProduct->category_slug,
                    'category_slugs' => $dbProduct->category_slugs ?: [$dbProduct->category_slug],
                    'material' => $dbProduct->material,
                    'price' => $dbProduct->effectiveFormattedPrice(),
                    'numeric_price' => $dbProduct->effectivePrice(),
                    'original_price' => $dbProduct->effectiveOriginalPrice(),
                    'rating' => (float) $dbProduct->rating,
                    'reviews' => (int) $dbProduct->reviews,
                    'badge' => $dbProduct->badge,
                    'desc' => $dbProduct->desc,
                    'image' => $dbProduct->image,
                    'gallery' => $dbProduct->allImages(),
                    'highlights' => is_array($dbProduct->highlights) ? $dbProduct->highlights : [],
                    'fabric_details' => is_array($dbProduct->fabric_details) ? $dbProduct->fabric_details : [],
                    'wash_care' => $dbProduct->wash_care,
                    'shipping_returns' => $dbProduct->shipping_returns,
                ];
            }
        } catch (\Throwable $e) {
            // Keep fallback
        }

        // Fallback to searching in array if not found in DB
        if (! $product) {
            $product = collect($allProducts)->first(function ($item) use ($id) {
                return (string) ($item['id'] ?? '') === (string) $id;
            });
        }

        if (! $product) {
            $product = $allProducts[0] ?? null;
        }

        if (! $product) {
            abort(404, 'Product not found');
        }

        // Get 4 related products (excluding current one)
        $relatedProducts = collect($allProducts)
            ->filter(function ($item) use ($product) {
                return ($item['id'] ?? 0) !== ($product['id'] ?? 0);
            })
            ->take(4)
            ->values()
            ->all();

        return view('products.show', [
            'content' => $content,
            'product' => $product,
            'relatedProducts' => $relatedProducts,
        ]);
    }
}
