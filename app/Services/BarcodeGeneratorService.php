<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class BarcodeGeneratorService
{
    /**
     * Build a stable prefix from category/subcategory slugs (never display names).
     */
    public function buildPrefix(?Category $category): string
    {
        if (! $category) {
            return 'MNH-GEN';
        }

        $chain = [];
        $current = $category;
        $visited = [];

        while ($current && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $code = $this->stableCodeFromSlug((string) ($current->slug ?: 'cat'));
            array_unshift($chain, $code);
            $current = $current->parent_id ? Category::find($current->parent_id) : null;
        }

        // Keep at most top 2 levels (category + subcategory) for compact, scannable barcodes
        $segments = array_slice($chain, 0, 2);

        return 'MNH-'.implode('-', $segments ?: ['GEN']);
    }

    /**
     * Generate a concurrency-safe unique barcode identifier for the given category.
     */
    public function generateUniqueBarcode(?Category $category = null): string
    {
        if (! Schema::hasColumn('products', 'barcode')) {
            return 'MNH-'.strtoupper(Str::random(8));
        }

        $prefix = $this->buildPrefix($category);

        return Cache::lock("barcode_gen:{$prefix}", 5)->block(5, function () use ($prefix): string {
            return DB::transaction(function () use ($prefix): string {
                $existing = Product::query()
                    ->where('barcode', 'like', $prefix.'-%')
                    ->pluck('barcode');

                $maxSeq = 0;
                $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/';
                foreach ($existing as $code) {
                    if (preg_match($pattern, (string) $code, $matches)) {
                        $maxSeq = max($maxSeq, (int) $matches[1]);
                    }
                }

                $next = $maxSeq + 1;
                do {
                    $candidate = $prefix.'-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                    $exists = Product::where('barcode', $candidate)->exists();
                    $next++;
                } while ($exists);

                return $candidate;
            });
        });
    }

    /**
     * Assign a barcode to a product only if it does not already have one.
     * Existing product barcodes are never replaced.
     */
    public function assignIfMissing(Product $product): string
    {
        if (! empty($product->barcode)) {
            return (string) $product->barcode;
        }

        $category = $product->category_id ? Category::find($product->category_id) : null;
        if ($category) {
            $generated = $this->generateUniqueBarcode($category);
        } else {
            $generated = Cache::lock("barcode_id:{$product->id}", 5)->block(5, function () use ($product): string {
                $candidate = 'MNH-'.str_pad((string) $product->id, 6, '0', STR_PAD_LEFT);
                if (Schema::hasColumn('products', 'barcode') && Product::where('barcode', $candidate)->where('id', '!=', $product->id)->exists()) {
                    return $this->generateUniqueBarcode(null);
                }

                return $candidate;
            });
        }

        if (Schema::hasColumn('products', 'barcode')) {
            $product->update(['barcode' => $generated]);
        }

        return $generated;
    }

    /**
     * Generate a concurrency-safe unique SKU.
     */
    public function generateUniqueSku(string $prefix = 'MNH'): string
    {
        return Cache::lock("sku_gen:{$prefix}", 5)->block(5, function () use ($prefix): string {
            do {
                $candidate = $prefix.'-'.strtoupper(Str::random(6));
            } while (Product::where('sku', $candidate)->exists());

            return $candidate;
        });
    }

    /**
     * Generate a concurrency-safe unique product slug.
     */
    public function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';

        return Cache::lock("slug_gen:{$base}", 5)->block(5, function () use ($base): string {
            if (! Product::where('slug', $base)->exists()) {
                return $base;
            }

            $counter = 1;
            do {
                $candidate = $base.'-'.$counter;
                $counter++;
            } while (Product::where('slug', $candidate)->exists());

            return $candidate;
        });
    }

    protected function stableCodeFromSlug(string $slug): string
    {
        $clean = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $slug) ?? '');
        if ($clean === '') {
            return 'CAT';
        }

        return str_pad(substr($clean, 0, 3), 3, 'X');
    }
}
