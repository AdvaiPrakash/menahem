<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlterationBatch3Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($admin);
    }

    public function test_product_can_be_created_with_minimum_info_and_flags_incomplete_fields(): void
    {
        $response = $this->post(route('admin.products.store'), [
            'name' => 'Minimal Mulmul Saree',
        ]);

        $response->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Minimal Mulmul Saree')->firstOrFail();
        $this->assertSame(0, $product->stock_quantity);
        $this->assertSame(0, StockMovement::where('product_id', $product->id)->count());

        $missing = $product->missingInformation();
        $this->assertContains('Category Missing', $missing);
        $this->assertContains('Selling Price Missing', $missing);
        $this->assertContains('Cost / Original Price Missing', $missing);
        $this->assertContains('Barcode Missing', $missing);
        $this->assertContains('Product Images Missing', $missing);
    }

    public function test_direct_stock_edit_updates_quantity_and_records_audit_movement(): void
    {
        $product = Product::create([
            'name' => 'Linen Kurta',
            'slug' => 'linen-kurta',
            'category' => 'Kurtas',
            'category_slug' => 'kurtas',
            'price' => '₹1,200',
            'numeric_price' => 1200,
            'stock_quantity' => 10,
            'in_stock' => true,
            'is_active' => true,
        ]);

        $this->post(route('admin.products.update-stock', $product), [
            'stock_quantity' => 18,
            'reason' => 'Physical count verification',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame(18, $product->stock_quantity);

        $movement = StockMovement::where('product_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame('manual_adjustment', $movement->movement_type);
        $this->assertSame(10, $movement->previous_quantity);
        $this->assertSame(8, $movement->quantity_changed);
        $this->assertSame(18, $movement->updated_quantity);
    }

    public function test_quick_created_product_defaults_to_inactive_and_is_hidden_from_storefront_but_available_in_purchase_entry(): void
    {
        $response = $this->postJson(route('admin.purchases.quick-product'), [
            'name' => 'Draft Organza Dupatta',
        ]);

        $response->assertCreated();
        $product = Product::findOrFail($response->json('product.id'));

        $this->assertFalse($product->is_active);
        $this->assertSame(0, $product->stock_quantity);

        // Hidden on customer-facing storefront
        $this->get(route('products.index'))->assertOk()->assertDontSee('Draft Organza Dupatta');
        $this->get(route('products.show', $product->id))->assertDontSee('Draft Organza Dupatta');

        // Still available internally in Purchase Entry
        $this->get(route('admin.purchases.create'))
            ->assertOk()
            ->assertSee('Draft Organza Dupatta');

        // Activate via Product Catalogue switch
        $this->patch(route('admin.products.toggle-active', $product))->assertRedirect();
        $product->refresh();
        $this->assertTrue($product->is_active);
    }

    public function test_barcode_generation_works_and_manual_billing_receives_barcode_data(): void
    {
        $product = Product::create([
            'name' => 'Chanderi Saree',
            'slug' => 'chanderi-saree',
            'category' => 'Sarees',
            'category_slug' => 'sarees',
            'price' => '₹2,500',
            'numeric_price' => 2500,
            'stock_quantity' => 5,
            'in_stock' => true,
            'is_active' => true,
        ]);

        $this->get(route('admin.products.barcode', $product))
            ->assertOk()
            ->assertSee('MNH-'.str_pad((string) $product->id, 6, '0', STR_PAD_LEFT));

        $product->refresh();
        $this->assertNotEmpty($product->barcode);

        $this->get(route('admin.billing.create'))
            ->assertOk()
            ->assertSee($product->barcode);
    }

    public function test_negative_stock_adjustments_and_billing_zero_or_negative_stock_are_blocked(): void
    {
        $product = Product::create([
            'name' => 'Silk Stole',
            'slug' => 'silk-stole',
            'category' => 'Stoles',
            'category_slug' => 'stoles',
            'price' => '₹900',
            'numeric_price' => 900,
            'stock_quantity' => 2,
            'in_stock' => true,
            'is_active' => true,
        ]);

        // Attempt to set a negative balance count
        $this->post(route('admin.stock.adjust', $product), [
            'stock_quantity' => -3,
            'reason' => 'Invalid negative test',
        ])->assertSessionHasErrors('stock_quantity');

        $product->refresh();
        $this->assertSame(2, $product->stock_quantity);

        // Set valid balance count
        $this->post(route('admin.stock.adjust', $product), [
            'stock_quantity' => 5,
            'reason' => 'Shelf recount',
        ])->assertRedirect();

        $product->refresh();
        $this->assertSame(5, $product->stock_quantity);

        // Set product to 0 stock (or negative) and verify Manual Billing blocks it
        $product->update(['stock_quantity' => 0, 'in_stock' => false]);

        $this->post(route('admin.billing.store'), [
            'billing_mode' => 'walk_in',
            'customer_name' => 'Walk-in Guest',
            'customer_phone' => '9876543210',
            'payment_method' => 'Cash',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 900],
            ],
        ])->assertSessionHasErrors('items');
    }
}
