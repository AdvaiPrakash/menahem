<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class ClearanceItem extends Model
{
    /**
     * Check whether the clearance_items table has been migrated.
     */
    public static function tableExists(): bool
    {
        try {
            return Schema::hasTable('clearance_items');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Synchronize fallback clearance sale items from content.php into the database
     * when clearance_items has not yet been managed by an admin.
     */
    public static function syncFallbackProductsIfUnmanaged(): void
    {
        if (! self::ensureTableExists()) {
            return;
        }

        if (self::exists() || Setting::get('clearance_sale_managed') === '1' || ! Product::exists()) {
            return;
        }

        $contentPath = resource_path('content.php');
        if (! is_file($contentPath)) {
            return;
        }

        $content = require $contentPath;
        $fallbackProducts = $content['CLEARANCE_SALE']['products'] ?? [];
        if (empty($fallbackProducts)) {
            return;
        }

        $order = 1;
        foreach ($fallbackProducts as $item) {
            $product = null;
            if (! empty($item['name'])) {
                $product = Product::where('name', $item['name'])->first();
            }
            if (! $product && ! empty($item['id'])) {
                $product = Product::find((int) $item['id']);
            }
            if (! $product) {
                continue;
            }

            $pct = 20.0;
            if (! empty($item['discount_percent']) && preg_match('/(\d+(?:\.\d+)?)\s*%/', (string) $item['discount_percent'], $m) === 1) {
                $pct = min(99.0, max(1.0, (float) $m[1]));
            }

            self::updateOrCreate(
                ['product_id' => $product->id],
                [
                    'discount_type' => 'percentage',
                    'discount_value' => $pct,
                    'show_on_homepage' => true,
                    'show_in_all_products' => true,
                    'display_order' => $order++,
                    'is_active' => true,
                ]
            );
        }

        if (self::exists()) {
            Setting::set('clearance_sale_managed', '1', 'clearance');
        }
    }

    /**
     * Ensure the clearance_items table exists even if the latest migration was not yet executed.
     */
    public static function ensureTableExists(): bool
    {
        if (self::tableExists()) {
            return true;
        }

        try {
            if (! Schema::hasTable('products')) {
                return false;
            }

            Schema::create('clearance_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('product_id')
                    ->unique()
                    ->constrained('products')
                    ->cascadeOnDelete();
                $table->string('discount_type', 20)->default('percentage');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->boolean('show_on_homepage')->default(true)->index();
                $table->boolean('show_in_all_products')->default(true)->index();
                $table->integer('display_order')->default(0)->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });

            return true;
        } catch (\Throwable) {
            return self::tableExists();
        }
    }

    protected $fillable = [
        'product_id',
        'discount_type',
        'discount_value',
        'show_on_homepage',
        'show_in_all_products',
        'display_order',
        'is_active',
    ];

    /**
     * Cast attributes.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_value' => 'float',
            'show_on_homepage' => 'boolean',
            'show_in_all_products' => 'boolean',
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Calculate discounted sale price from an original price without ever going below zero.
     */
    public function calculateSalePrice(int|float $originalPrice): float
    {
        $base = max(0.0, (float) $originalPrice);
        $value = max(0.0, (float) $this->discount_value);

        if ($this->discount_type === 'fixed') {
            return round(max(0.0, $base - min($value, $base)), 2);
        }

        $pct = min(99.0, $value);

        return round(max(0.0, $base * (1 - ($pct / 100))), 2);
    }

    /**
     * Format a short badge label for the discount (e.g. "25% OFF" or "₹500 OFF").
     */
    public function discountBadgeLabel(int|float $originalPrice): string
    {
        if ($this->discount_type === 'fixed') {
            $amount = min((float) $this->discount_value, max(0.0, (float) $originalPrice));

            return '₹'.number_format($amount, 0).' OFF';
        }

        $pct = min(99.0, max(0.0, (float) $this->discount_value));

        return rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.').'% OFF';
    }

    /**
     * Format the savings string for clearance cards.
     */
    public function savingsLabel(int|float $originalPrice): string
    {
        $sale = $this->calculateSalePrice($originalPrice);
        $saved = max(0.0, (float) $originalPrice - $sale);
        $pct = $originalPrice > 0 ? round(($saved / $originalPrice) * 100) : 0;

        return 'Save ₹'.number_format($saved, 0)." ({$pct}% OFF)";
    }
}
