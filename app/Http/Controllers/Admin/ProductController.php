<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ClearanceItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\BarcodeGeneratorService;
use App\Services\Code128BarcodeSvg;
use App\Services\StockService;
use App\Support\SafeImageUploader;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        protected StockService $stockService,
        protected BarcodeGeneratorService $barcodeService
    ) {}

    /**
     * Display a listing of products with search and category filtering.
     */
    public function index(Request $request): View
    {
        $query = Product::query()->with('categoryItem');

        if ($search = $request->input('search')) {
            $hasBarcode = Schema::hasColumn('products', 'barcode');
            $query->where(function ($q) use ($search, $hasBarcode) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('material', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('desc', 'like', "%{$search}%");
                if ($hasBarcode) {
                    $q->orWhere('barcode', 'like', "%{$search}%");
                }
            });
        }

        if ($cat = $request->input('category')) {
            $query->where(function ($q) use ($cat) {
                $q->where('category_slug', $cat)
                    ->orWhereJsonContains('category_slugs', $cat);
            });
        }

        if ($stock = $request->input('stock')) {
            if ($stock === 'in_stock') {
                $query->where('in_stock', true);
            } elseif ($stock === 'out_of_stock') {
                $query->where('in_stock', false);
            }
        }

        if ($visibility = $request->input('visibility')) {
            if ($visibility === 'active' && Schema::hasColumn('products', 'is_active')) {
                $query->where('is_active', true);
            } elseif ($visibility === 'inactive' && Schema::hasColumn('products', 'is_active')) {
                $query->where('is_active', false);
            }
        }

        $products = $query->orderBy('sort_order', 'asc')->orderBy('id', 'desc')->paginate(15)->withQueryString();
        $categories = Category::orderBy('name')->get();

        return view('admin.products.index', [
            'products' => $products,
            'categories' => $categories,
            'search' => $search,
            'selectedCategory' => $cat,
            'stockFilter' => $stock,
            'visibilityFilter' => $visibility,
        ]);
    }

    /**
     * Show the form for creating a new product.
     */
    public function create(): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        return view('admin.products.form', [
            'product' => new Product,
            'categories' => $categories,
            'categoriesData' => $this->formatCategoriesForPicker($categories),
            'selectedCategoryChain' => $this->resolveCategoryChain(old('category_id'), $categories),
            'isEdit' => false,
        ]);
    }

    /**
     * Store a newly created product in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')],
            'hsn_code' => ['nullable', 'string', 'max:20'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:28'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'category_levels' => ['nullable', 'array'],
            'category_levels.*' => ['nullable', 'integer', 'exists:categories,id'],
            'material' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'string', 'max:50'],
            'numeric_price' => ['nullable', 'integer', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'original_price' => ['nullable', 'string', 'max:50'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:1'],
            'rating' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'reviews' => ['nullable', 'integer', 'min:0'],
            'badge' => ['nullable', 'string', 'max:50'],
            'desc' => ['nullable', 'string'],
            'image' => ['nullable', 'string', 'max:500'],
            'image_file' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
            'gallery_files' => ['nullable', 'array', 'max:5'],
            'gallery_files.*' => ['image', 'mimes:jpeg,jpg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
            'primary_new_index' => ['nullable', 'integer', 'min:0', 'max:4'],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['nullable', 'string', 'max:255'],
            'fabric_summary' => ['nullable', 'string', 'max:2000'],
            'weave_density' => ['nullable', 'string', 'max:255'],
            'craft_origin' => ['nullable', 'string', 'max:255'],
            'wash_care' => ['nullable', 'string', 'max:3000'],
            'shipping_returns' => ['nullable', 'string', 'max:3000'],
            'in_stock' => ['boolean'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_bestseller' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
        ];

        if (Schema::hasColumn('products', 'barcode')) {
            $rules['barcode'] = ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')];
        } else {
            $rules['barcode'] = ['nullable', 'string', 'max:64'];
        }

        $validated = $request->validate($rules);

        $category = $this->resolveValidatedCategory($validated);

        // Enforce maximum 5 images per product before storing files
        $incomingGalleryFiles = $request->file('gallery_files', []);
        $plannedImageCount = (int) ($request->hasFile('image_file') || ! empty(trim((string) ($validated['image'] ?? ''))))
            + (is_array($incomingGalleryFiles) ? count($incomingGalleryFiles) : 0);

        if ($plannedImageCount > 5) {
            return back()->withInput()->withErrors([
                'gallery_files' => 'A maximum of 5 images are allowed per product.',
            ]);
        }

        // Handle primary & gallery image uploads (keep null if none provided so incomplete status is accurate)
        $imagePath = SafeImageUploader::sanitizeImageUrl($validated['image'] ?? null);
        if ($request->hasFile('image_file')) {
            $imagePath = $this->storeUploadedImage($request->file('image_file'), $validated['name']);
        }

        $gallery = $imagePath ? [$imagePath] : [];
        $uploadedGallery = [];
        if ($request->hasFile('gallery_files')) {
            foreach ($request->file('gallery_files') as $file) {
                $uploaded = $this->storeUploadedImage($file, $validated['name']);
                $uploadedGallery[] = $uploaded;
                if (! in_array($uploaded, $gallery, true) && count($gallery) < 5) {
                    $gallery[] = $uploaded;
                }
            }
            $primaryNewIdx = $validated['primary_new_index'] ?? null;
            if ($primaryNewIdx !== null && isset($uploadedGallery[(int) $primaryNewIdx])) {
                $imagePath = $uploadedGallery[(int) $primaryNewIdx];
            } elseif (! $imagePath && $gallery !== []) {
                $imagePath = $gallery[0];
            }
        }

        $numericPrice = (int) ($validated['numeric_price'] ?? 0);
        $price = ! empty($validated['price']) ? $validated['price'] : '₹'.number_format($numericPrice);
        $stockQty = (int) ($validated['stock_quantity'] ?? 0);
        $costPrice = isset($validated['cost_price']) && $validated['cost_price'] !== ''
            ? round((float) $validated['cost_price'], 2)
            : null;
        $originalPrice = ! empty($validated['original_price'])
            ? $validated['original_price']
            : ($costPrice !== null ? '₹'.number_format((float) $costPrice, 0) : null);

        $slug = $this->barcodeService->generateUniqueSlug($validated['name']);
        $sku = ! empty($validated['sku'])
            ? trim((string) $validated['sku'])
            : $this->barcodeService->generateUniqueSku();

        $categorySlugs = $this->buildCategorySlugs($category);

        $productData = [
            'category_id' => $category?->id,
            'name' => $validated['name'],
            'slug' => $slug,
            'sku' => $sku,
            'hsn_code' => $validated['hsn_code'] ?? '6304',
            'gst_rate' => $validated['gst_rate'] ?? 5.00,
            'stock_quantity' => $stockQty,
            'opening_stock' => $stockQty,
            'low_stock_threshold' => $validated['low_stock_threshold'] ?? 10,
            'category' => $category?->name ?? 'Uncategorized',
            'category_slug' => $category?->slug ?? 'uncategorized',
            'category_slugs' => $categorySlugs,
            'material' => $validated['material'] ?? null,
            'price' => $price,
            'numeric_price' => $numericPrice,
            'original_price' => $originalPrice,
            'rating' => $validated['rating'] ?? 5.0,
            'reviews' => $validated['reviews'] ?? 0,
            'badge' => $validated['badge'] ?? null,
            'desc' => $validated['desc'] ?? null,
            'image' => $imagePath,
            'gallery' => $gallery,
            'highlights' => $this->sanitizeHighlights($validated['highlights'] ?? []),
            'fabric_details' => $this->buildFabricDetails($validated),
            'wash_care' => $this->nullableTrim($validated['wash_care'] ?? null),
            'shipping_returns' => $this->nullableTrim($validated['shipping_returns'] ?? null),
            'in_stock' => $request->boolean('in_stock', true) && $stockQty > 0,
            'is_featured' => $request->boolean('is_featured'),
            'is_bestseller' => $request->boolean('is_bestseller'),
            'sort_order' => $validated['sort_order'] ?? 0,
        ];

        if (Schema::hasColumn('products', 'barcode')) {
            $productData['barcode'] = ! empty($validated['barcode'])
                ? trim((string) $validated['barcode'])
                : null;
        }
        if (Schema::hasColumn('products', 'cost_price')) {
            $productData['cost_price'] = $costPrice;
        }
        if (Schema::hasColumn('products', 'is_active')) {
            $productData['is_active'] = $request->boolean('is_active', true);
        }

        DB::transaction(function () use ($productData, $stockQty): void {
            $product = Product::create($productData);

            if ($stockQty > 0) {
                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'initial',
                    'previous_quantity' => 0,
                    'quantity_changed' => $stockQty,
                    'updated_quantity' => $stockQty,
                    'user_id' => auth()->id(),
                    'reason' => 'Product initial inventory',
                ]);
            }
        });

        return redirect()->route('admin.products.index')
            ->with('success', "Product '{$validated['name']}' created successfully.");
    }

    /**
     * Show the form for editing the specified product.
     */
    public function edit(Product $product): View
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        return view('admin.products.form', [
            'product' => $product,
            'categories' => $categories,
            'categoriesData' => $this->formatCategoriesForPicker($categories),
            'selectedCategoryChain' => $this->resolveCategoryChain(old('category_id', $product->category_id), $categories),
            'isEdit' => true,
        ]);
    }

    /**
     * Update the specified product in storage.
     */
    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product->id)],
            'hsn_code' => ['nullable', 'string', 'max:20'],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:28'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'category_levels' => ['nullable', 'array'],
            'category_levels.*' => ['nullable', 'integer', 'exists:categories,id'],
            'material' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'string', 'max:50'],
            'numeric_price' => ['nullable', 'integer', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'original_price' => ['nullable', 'string', 'max:50'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:1'],
            'rating' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'reviews' => ['nullable', 'integer', 'min:0'],
            'badge' => ['nullable', 'string', 'max:50'],
            'desc' => ['nullable', 'string'],
            'image' => ['nullable', 'string', 'max:500'],
            'image_file' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
            'gallery_files' => ['nullable', 'array', 'max:5'],
            'gallery_files.*' => ['image', 'mimes:jpeg,jpg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
            'primary_new_index' => ['nullable', 'integer', 'min:0', 'max:4'],
            'replace_gallery_files' => ['nullable', 'array'],
            'replace_gallery_files.*' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:5120'],
            'remove_gallery' => ['nullable', 'array'],
            'remove_gallery.*' => ['string'],
            'gallery_order' => ['nullable', 'array'],
            'primary_image' => ['nullable', 'string', 'max:500'],
            'primary_new_index' => ['nullable', 'integer', 'min:0', 'max:4'],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['nullable', 'string', 'max:255'],
            'fabric_summary' => ['nullable', 'string', 'max:2000'],
            'weave_density' => ['nullable', 'string', 'max:255'],
            'craft_origin' => ['nullable', 'string', 'max:255'],
            'wash_care' => ['nullable', 'string', 'max:3000'],
            'shipping_returns' => ['nullable', 'string', 'max:3000'],
            'in_stock' => ['boolean'],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_bestseller' => ['boolean'],
            'sort_order' => ['nullable', 'integer'],
        ];

        if (Schema::hasColumn('products', 'barcode')) {
            $rules['barcode'] = ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product->id)];
        } else {
            $rules['barcode'] = ['nullable', 'string', 'max:64'];
        }

        $validated = $request->validate($rules);

        $category = $this->resolveValidatedCategory($validated);

        // Enforce maximum 5 images per product before moving uploaded files
        $existingKeptCount = count(array_diff($product->allImages(), $validated['remove_gallery'] ?? []));
        $newGalleryCount = is_array($request->file('gallery_files')) ? count($request->file('gallery_files')) : 0;
        $newPrimaryCount = $request->hasFile('image_file') ? 1 : 0;
        if (($existingKeptCount + $newPrimaryCount + $newGalleryCount) > 5) {
            return back()->withInput()->withErrors([
                'gallery_files' => 'A maximum of 5 images are allowed per product. Remove an existing image before adding more.',
            ]);
        }

        // Rebuild ordered gallery preserving existing images unless removed/replaced
        $existingGallery = $product->allImages();
        $removeSet = array_flip($validated['remove_gallery'] ?? []);
        $orderMap = $validated['gallery_order'] ?? [];
        $replaceFiles = $request->file('replace_gallery_files', []);

        $galleryItems = [];
        foreach ($existingGallery as $idx => $path) {
            if (isset($removeSet[$path])) {
                continue;
            }
            $finalPath = $path;
            if (isset($replaceFiles[$idx]) && $replaceFiles[$idx]) {
                $finalPath = $this->storeUploadedImage($replaceFiles[$idx], $validated['name']);
            }
            $galleryItems[] = [
                'path' => $finalPath,
                'was_primary' => ($validated['primary_image'] ?? '') === $path,
                'order' => isset($orderMap[$path]) ? (int) $orderMap[$path] : $idx,
            ];
        }

        usort($galleryItems, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $gallery = array_values(array_unique(array_column($galleryItems, 'path')));

        if ($request->hasFile('image_file')) {
            $uploadedPrimary = $this->storeUploadedImage($request->file('image_file'), $validated['name']);
            array_unshift($gallery, $uploadedPrimary);
            $gallery = array_values(array_unique($gallery));
            $imagePath = $uploadedPrimary;
        } else {
            $selectedPrimary = collect($galleryItems)->firstWhere('was_primary', true)['path'] ?? null;
            if ($selectedPrimary) {
                $imagePath = $selectedPrimary;
            } elseif (! empty($validated['image']) && $validated['image'] !== $product->image) {
                $imagePath = SafeImageUploader::sanitizeImageUrl($validated['image']);
                if (! in_array($imagePath, $gallery, true)) {
                    array_unshift($gallery, $imagePath);
                }
            } else {
                $imagePath = $gallery[0] ?? $product->image;
            }
        }

        $uploadedGallery = [];
        if ($request->hasFile('gallery_files')) {
            foreach ($request->file('gallery_files') as $file) {
                $uploaded = $this->storeUploadedImage($file, $validated['name']);
                $uploadedGallery[] = $uploaded;
                if (! in_array($uploaded, $gallery, true)) {
                    $gallery[] = $uploaded;
                }
            }
        }

        $primaryNewIdx = $validated['primary_new_index'] ?? null;
        if ($primaryNewIdx !== null && isset($uploadedGallery[(int) $primaryNewIdx])) {
            $imagePath = $uploadedGallery[(int) $primaryNewIdx];
        }

        if ($imagePath && ! in_array($imagePath, $gallery, true)) {
            array_unshift($gallery, $imagePath);
        }

        $numericPrice = (int) ($validated['numeric_price'] ?? $product->numeric_price ?? 0);
        $price = ! empty($validated['price']) ? $validated['price'] : '₹'.number_format($numericPrice);
        $newStock = isset($validated['stock_quantity']) ? (int) $validated['stock_quantity'] : $product->stock_quantity;

        // Check if stock changed directly in edit form and log movement
        if ($newStock !== $product->stock_quantity) {
            $delta = $newStock - $product->stock_quantity;
            StockMovement::create([
                'product_id' => $product->id,
                'movement_type' => 'manual_adjustment',
                'previous_quantity' => $product->stock_quantity,
                'quantity_changed' => $delta,
                'updated_quantity' => $newStock,
                'user_id' => auth()->id(),
                'reason' => 'Product edit form manual adjustment',
            ]);
        }

        $updateData = [
            'category_id' => $category?->id,
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']),
            'sku' => $validated['sku'] ?? $product->sku,
            'hsn_code' => $validated['hsn_code'] ?? ($product->hsn_code ?: '6304'),
            'gst_rate' => $validated['gst_rate'] ?? ($product->gst_rate ?: 5.00),
            'stock_quantity' => $newStock,
            'low_stock_threshold' => $validated['low_stock_threshold'] ?? ($product->low_stock_threshold ?: 10),
            'category' => $category?->name ?? $product->category,
            'category_slug' => $category?->slug ?? $product->category_slug,
            'category_slugs' => $category ? $this->buildCategorySlugs($category) : $product->category_slugs,
            'material' => $validated['material'] ?? null,
            'price' => $price,
            'numeric_price' => $numericPrice,
            'original_price' => $validated['original_price'] ?? null,
            'rating' => $validated['rating'] ?? $product->rating,
            'reviews' => $validated['reviews'] ?? $product->reviews,
            'badge' => $validated['badge'] ?? null,
            'desc' => $validated['desc'] ?? null,
            'image' => $imagePath,
            'gallery' => array_values($gallery),
            'highlights' => $this->sanitizeHighlights($validated['highlights'] ?? []),
            'fabric_details' => $this->buildFabricDetails($validated),
            'wash_care' => $this->nullableTrim($validated['wash_care'] ?? null),
            'shipping_returns' => $this->nullableTrim($validated['shipping_returns'] ?? null),
            'in_stock' => $request->boolean('in_stock') && $newStock > 0,
            'is_featured' => $request->boolean('is_featured'),
            'is_bestseller' => $request->boolean('is_bestseller'),
            'sort_order' => $validated['sort_order'] ?? 0,
        ];

        if (Schema::hasColumn('products', 'barcode') && array_key_exists('barcode', $validated)) {
            $updateData['barcode'] = ! empty($validated['barcode']) ? trim((string) $validated['barcode']) : null;
        }
        if (Schema::hasColumn('products', 'cost_price') && array_key_exists('cost_price', $validated)) {
            $updateData['cost_price'] = $validated['cost_price'] !== null && $validated['cost_price'] !== ''
                ? round((float) $validated['cost_price'], 2)
                : null;
        }
        if (Schema::hasColumn('products', 'is_active')) {
            $updateData['is_active'] = $request->boolean('is_active');
        }

        $product->update($updateData);

        return redirect()->route('admin.products.index')
            ->with('success', "Product '{$product->name}' updated successfully.");
    }

    /**
     * Remove the specified product from storage.
     */
    public function destroy(Product $product): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $name = $product->name;
        $product->delete();

        return redirect()->route('admin.products.index')
            ->with('success', "Product '{$name}' deleted successfully.");
    }

    /**
     * Update current stock quantity directly from Product Catalogue with audit trail.
     */
    public function updateStock(Request $request, Product $product): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $newQty = (int) $validated['stock_quantity'];
        $delta = $newQty - (int) $product->stock_quantity;

        if ($delta !== 0) {
            $this->stockService->adjustStock(
                $product,
                $delta,
                'manual_adjustment',
                auth()->id(),
                $validated['reason'] ?: 'Direct stock edit from Product Catalogue'
            );
        }

        return back()->with('success', "Stock for '{$product->name}' updated to {$newQty}.");
    }

    /**
     * Toggle Active / Inactive storefront visibility for a product.
     */
    public function toggleActive(Product $product): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        if (Schema::hasColumn('products', 'is_active')) {
            $product->update(['is_active' => ! $product->is_active]);
            $state = $product->is_active ? 'activated' : 'deactivated';

            return back()->with('success', "Product '{$product->name}' {$state} on storefront.");
        }

        return back()->with('error', 'Run pending migrations to enable Active / Inactive toggling.');
    }

    /**
     * Generate (if missing) and display a quantity-based printable barcode label sheet.
     */
    public function barcode(Request $request, Product $product): View
    {
        $barcodeValue = $this->barcodeService->assignIfMissing($product);
        $product->refresh();

        $qty = max(1, min(500, (int) $request->query('qty', 1)));
        $size = in_array($request->query('size'), ['small', 'medium', 'large'], true)
            ? (string) $request->query('size')
            : 'medium';
        $marginMm = max(0, min(15, (int) $request->query('margin', 4)));
        $gapMm = max(1, min(15, (int) $request->query('gap', 3)));

        $barcodeSvg = Code128BarcodeSvg::render($barcodeValue, $size === 'small' ? 34 : ($size === 'large' ? 54 : 44));

        return view('admin.products.barcode', [
            'product' => $product,
            'barcodeValue' => $barcodeValue,
            'barcodeSvg' => $barcodeSvg,
            'qty' => $qty,
            'size' => $size,
            'marginMm' => $marginMm,
            'gapMm' => $gapMm,
        ]);
    }

    /**
     * Export quantity-based barcode labels as a printable PDF.
     */
    public function barcodePdf(Request $request, Product $product): Response
    {
        $barcodeValue = $this->barcodeService->assignIfMissing($product);
        $product->refresh();

        $qty = max(1, min(500, (int) $request->query('qty', 1)));
        $size = in_array($request->query('size'), ['small', 'medium', 'large'], true)
            ? (string) $request->query('size')
            : 'medium';
        $marginMm = max(0, min(15, (int) $request->query('margin', 4)));
        $gapMm = max(1, min(15, (int) $request->query('gap', 3)));

        $barcodeSvg = Code128BarcodeSvg::render($barcodeValue, $size === 'small' ? 32 : ($size === 'large' ? 50 : 40));
        $barcodeDataUri = 'data:image/svg+xml;base64,'.base64_encode($barcodeSvg);

        $pdf = Pdf::loadView('admin.products.barcode-pdf', [
            'product' => $product,
            'barcodeValue' => $barcodeValue,
            'barcodeSvg' => $barcodeSvg,
            'barcodeDataUri' => $barcodeDataUri,
            'qty' => $qty,
            'size' => $size,
            'marginMm' => $marginMm,
            'gapMm' => $gapMm,
        ])->setPaper('a4', 'portrait')->setOption('isHtml5ParserEnabled', true);

        $filename = 'barcode-'.($product->slug ?: $product->id).'-x'.$qty.'.pdf';

        return $pdf->download($filename);
    }

    /**
     * Smart AJAX product lookup for Purchase Items and Manual Billing.
     */
    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:30'],
        ]);

        $raw = trim((string) ($validated['q'] ?? ''));
        $limit = (int) ($validated['limit'] ?? 20);
        $hasBarcode = Schema::hasColumn('products', 'barcode');
        $hasCostPrice = Schema::hasColumn('products', 'cost_price');

        $query = Product::query();
        if (ClearanceItem::tableExists()) {
            $query->with('clearanceItem');
        }

        if ($raw !== '') {
            $escaped = addcslashes(mb_strtolower($raw), '%_\\');
            $like = "%{$escaped}%";
            $query->where(function ($sub) use ($like, $hasBarcode): void {
                $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw("LOWER(COALESCE(sku, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(slug, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(hsn_code, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(category, '')) LIKE ?", [$like]);

                if ($hasBarcode) {
                    $sub->orWhereRaw("LOWER(COALESCE(barcode, '')) LIKE ?", [$like]);
                }
            });
        }

        $products = $query
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(static function (Product $p) use ($hasCostPrice): array {
                return [
                    'id' => (int) $p->id,
                    'name' => (string) $p->name,
                    'sku' => (string) ($p->sku ?? ''),
                    'barcode' => $p->barcodeValue(),
                    'raw_barcode' => (string) ($p->barcode ?? ''),
                    'hsn_code' => (string) ($p->hsn_code ?? '6304'),
                    'gst_rate' => (float) ($p->gst_rate ?? 5.0),
                    'stock_quantity' => (int) ($p->stock_quantity ?? 0),
                    'cost_price' => $hasCostPrice && $p->cost_price !== null ? round((float) $p->cost_price, 2) : 0.0,
                    'selling_price' => round((float) $p->effectivePrice(), 2),
                    'numeric_price' => (int) ($p->numeric_price ?? 0),
                    'category' => (string) ($p->category ?? 'Uncategorized'),
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'products' => $products,
        ]);
    }

    /**
     * Safely store an uploaded product image in public/images/uploads.
     */
    protected function storeUploadedImage(UploadedFile $file, string $productName): string
    {
        if (! $file->isValid()) {
            abort(422, 'Uploaded image file is invalid or failed to upload.');
        }

        return SafeImageUploader::storeToPublicUploads($file, $productName);
    }

    /**
     * Format categories for the dynamic multi-level hierarchy picker.
     *
     * @param  Collection<int, Category>  $categories
     * @return array<int, array{id: int, name: string, slug: string, parent_id: int|null, path: string|null}>
     */
    protected function formatCategoriesForPicker($categories): array
    {
        return $categories->map(static fn (Category $cat): array => [
            'id' => (int) $cat->id,
            'name' => (string) $cat->name,
            'slug' => (string) $cat->slug,
            'parent_id' => $cat->parent_id !== null ? (int) $cat->parent_id : null,
            'path' => $cat->path,
        ])->values()->all();
    }

    /**
     * Resolve the ordered ancestor-to-leaf category ID chain for pre-selecting dropdowns.
     *
     * @param  Collection<int, Category>  $categories
     * @return array<int, int>
     */
    protected function resolveCategoryChain(mixed $categoryId, $categories): array
    {
        if (empty($categoryId)) {
            return [];
        }

        $byId = $categories->keyBy('id');
        $chain = [];
        $current = $byId->get((int) $categoryId);
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            array_unshift($chain, (int) $current->id);
            $current = $current->parent_id ? $byId->get((int) $current->parent_id) : null;
        }

        return $chain;
    }

    /**
     * Validate parent-child category levels and return the deepest selected Category.
     *
     * @param  array<string, mixed>  $validated
     */
    protected function resolveValidatedCategory(array $validated): ?Category
    {
        $levels = array_values(array_filter(
            $validated['category_levels'] ?? [],
            static fn ($id): bool => $id !== null && $id !== ''
        ));

        if ($levels !== []) {
            $expectedParentId = null;
            $lastCategory = null;
            foreach ($levels as $levelId) {
                $cat = Category::find((int) $levelId);
                if (! $cat || (int) ($cat->parent_id ?? 0) !== (int) ($expectedParentId ?? 0)) {
                    abort(422, 'Invalid category hierarchy selection.');
                }
                $expectedParentId = $cat->id;
                $lastCategory = $cat;
            }

            return $lastCategory;
        }

        if (! empty($validated['category_id'])) {
            return Category::find((int) $validated['category_id']);
        }

        return null;
    }

    /**
     * Collect all ancestor slugs plus the category's own slug for consistent filtering.
     *
     * @return array<int, string>
     */
    protected function buildCategorySlugs(?Category $category): array
    {
        if (! $category) {
            return [];
        }

        return $category->ancestors
            ->pluck('slug')
            ->push($category->slug)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Clean and re-index product highlights array.
     *
     * @param  array<int, string|null>  $highlights
     * @return array<int, string>|null
     */
    protected function sanitizeHighlights(array $highlights): ?array
    {
        $clean = array_values(array_filter(array_map(
            static fn ($item): string => trim((string) $item),
            $highlights
        ), static fn (string $item): bool => $item !== ''));

        return $clean !== [] ? $clean : null;
    }

    /**
     * Build structured fabric_details payload or null when unconfigured.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, string>|null
     */
    protected function buildFabricDetails(array $validated): ?array
    {
        $details = array_filter([
            'summary' => $this->nullableTrim($validated['fabric_summary'] ?? null),
            'weave_density' => $this->nullableTrim($validated['weave_density'] ?? null),
            'craft_origin' => $this->nullableTrim($validated['craft_origin'] ?? null),
        ], static fn ($v): bool => $v !== null);

        return $details !== [] ? $details : null;
    }

    protected function nullableTrim(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
