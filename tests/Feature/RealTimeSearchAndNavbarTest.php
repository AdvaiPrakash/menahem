<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RealTimeSearchAndNavbarTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_time_product_search_matches_name_sku_material_and_attributes(): void
    {
        $activeProduct = Product::create([
            'name' => 'Handloom Olive Linen Curtain',
            'slug' => 'handloom-olive-linen-curtain',
            'sku' => 'MNH-CURT-402',
            'category' => 'Curtains & Drapes',
            'category_slug' => 'curtains-drapes',
            'category_slugs' => ['curtains-drapes'],
            'material' => 'Organic Belgian Linen',
            'price' => '₹1,499',
            'numeric_price' => 1499,
            'desc' => 'Breathable sheer weave for sunlit living rooms.',
            'highlights' => ['Blackout lining option', 'Brass eyelets'],
            'fabric_details' => ['summary' => '240 GSM pure flax', 'craft_origin' => 'Karur'],
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 15,
        ]);

        Product::create([
            'name' => 'Inactive Hidden Curtain',
            'slug' => 'inactive-hidden-curtain',
            'sku' => 'MNH-HID-999',
            'category' => 'Curtains & Drapes',
            'category_slug' => 'curtains-drapes',
            'price' => '₹999',
            'numeric_price' => 999,
            'in_stock' => true,
            'is_active' => false,
            'stock_quantity' => 5,
        ]);

        // Search by partial name (case-insensitive)
        $this->getJson(route('products.search', ['q' => 'olive linen']))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('products.0.id', $activeProduct->id);

        // Search by SKU
        $this->getJson(route('products.search', ['q' => 'CURT-402']))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('products.0.sku', 'MNH-CURT-402');

        // Search by highlights / fabric_details metadata
        $this->getJson(route('products.search', ['q' => 'Karur']))
            ->assertOk()
            ->assertJsonPath('count', 1);

        // Special characters safely handled (LIKE wildcard % should not match everything)
        $this->getJson(route('products.search', ['q' => '%']))
            ->assertOk()
            ->assertJsonPath('count', 0);

        // Empty search returns 0
        $this->getJson(route('products.search', ['q' => '']))
            ->assertOk()
            ->assertJsonPath('count', 0);
    }

    public function test_collections_page_and_navbar_render_live_search_and_accessible_mobile_menu(): void
    {
        $response = $this->get(route('products.index'));

        $response->assertOk()
            ->assertSee('id="mobile-menu-btn"', false)
            ->assertSee('aria-controls="mobile-menu-drawer"', false)
            ->assertSee('aria-expanded', false)
            ->assertSee('id="mobile-menu-drawer"', false)
            ->assertSee('visibleProductCount === 0', false)
            ->assertSee(route('products.search'), false);
    }
}
