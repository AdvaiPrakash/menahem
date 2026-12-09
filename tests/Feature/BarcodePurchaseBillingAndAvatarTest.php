<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\ClearanceItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\BarcodeGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodePurchaseBillingAndAvatarTest extends TestCase
{
    use RefreshDatabase;

    public function test_barcode_generator_uses_stable_category_codes_and_preserves_existing_barcodes(): void
    {
        $parent = Category::create([
            'name' => 'Curtains & Drapes',
            'slug' => 'curtains-drapes',
            'path' => 'curtains-drapes',
            'is_active' => true,
        ]);

        $sub = Category::create([
            'name' => 'Blackout Curtains',
            'slug' => 'blackout-curtains',
            'parent_id' => $parent->id,
            'parent_slug' => $parent->slug,
            'path' => 'curtains-drapes/blackout-curtains',
            'is_active' => true,
        ]);

        $service = app(BarcodeGeneratorService::class);
        $code1 = $service->generateUniqueBarcode($sub);
        $p1 = Product::create([
            'category_id' => $sub->id,
            'name' => 'Velvet Blackout Panel',
            'slug' => 'velvet-blackout-panel',
            'category_slug' => 'blackout-curtains',
            'sku' => 'MNH-TST-01',
            'barcode' => $code1,
            'price' => '₹1,999',
            'numeric_price' => 1999,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 10,
        ]);

        $code2 = $service->generateUniqueBarcode($sub);

        $this->assertSame('MNH-CUR-BLA-0001', $code1);
        $this->assertSame('MNH-CUR-BLA-0002', $code2);
        $this->assertNotSame($code1, $code2);

        // Renaming display names must not alter existing product barcode
        $parent->update(['name' => 'Luxury Window Drapes']);
        $sub->update(['name' => 'Thermal Room Darkening']);
        $this->assertSame('MNH-CUR-BLA-0001', $service->assignIfMissing($p1->fresh()));

        // Missing category safely uses GEN prefix
        $this->assertSame('MNH-GEN-0001', $service->generateUniqueBarcode(null));
    }

    public function test_product_catalog_renders_barcode_modal_and_quantity_labels_and_pdf_export(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Artisan Waffle Towel',
            'slug' => 'artisan-waffle-towel',
            'category_slug' => 'towels-wellness',
            'sku' => 'MNH-TOW-11',
            'barcode' => 'MNH-TOW-0011',
            'price' => '₹799',
            'numeric_price' => 799,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 20,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('openBarcodeModal', false)
            ->assertSee('barcodeModalOpen', false);

        $labelView = $this->actingAs($admin, 'admin')
            ->get(route('admin.products.barcode', ['product' => $product, 'qty' => 25, 'size' => 'medium', 'margin' => 4, 'gap' => 3]))
            ->assertOk()
            ->assertSee('MNH-TOW-0011')
            ->assertSee('<svg', false);

        $this->assertSame(25, substr_count($labelView->getContent(), 'class="label-card"'));

        $pdfResponse = $this->actingAs($admin, 'admin')
            ->get(route('admin.products.barcode.pdf', ['product' => $product, 'qty' => 25]))
            ->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
    }

    public function test_admin_product_lookup_returns_distinct_cost_and_selling_rates(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Handloom Cotton Bedsheet',
            'slug' => 'handloom-cotton-bedsheet',
            'category_slug' => 'bedsheets-dohars',
            'sku' => 'MNH-BED-55',
            'barcode' => 'MNH-BED-0055',
            'cost_price' => 420.50,
            'price' => '₹1,299',
            'numeric_price' => 1299,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 12,
        ]);

        $this->actingAs($admin, 'admin')
            ->getJson(route('admin.products.lookup', ['q' => 'MNH-BED-0055']))
            ->assertOk()
            ->assertJsonPath('products.0.id', $product->id)
            ->assertJsonPath('products.0.cost_price', 420.5)
            ->assertJsonPath('products.0.selling_price', 1299);
    }

    public function test_customer_account_and_navbar_display_avatar_photo_with_initial_fallback(): void
    {
        $googleCustomer = User::factory()->create([
            'name' => 'Meera Nair',
            'role' => UserRole::Customer,
            'avatar' => 'https://example.com/meera-photo.jpg',
        ]);

        $this->actingAs($googleCustomer, 'web')
            ->get(route('account.orders'))
            ->assertOk()
            ->assertSee('https://example.com/meera-photo.jpg', false)
            ->assertSee('referrerpolicy="no-referrer"', false);

        $manualCustomer = User::factory()->create([
            'name' => 'Meera Nair',
            'role' => UserRole::Customer,
            'avatar' => null,
        ]);

        $this->actingAs($manualCustomer, 'web')
            ->get(route('account.orders'))
            ->assertOk()
            ->assertDontSee('https://example.com/meera-photo.jpg', false)
            ->assertSee('>M<', false);
    }

    public function test_customer_can_view_and_cancel_own_eligible_order_but_not_others_or_shipped(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Customer]);
        $other = User::factory()->create(['role' => UserRole::Customer]);

        $product = Product::create([
            'name' => 'Linen Cushion',
            'slug' => 'linen-cushion',
            'category_slug' => 'sofa-decor',
            'sku' => 'MNH-CUS-01',
            'price' => '₹500',
            'numeric_price' => 500,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 8,
        ]);

        $order = Order::create([
            'order_number' => 'ORD-TEST-001',
            'user_id' => $owner->id,
            'customer_name' => $owner->name,
            'customer_email' => $owner->email,
            'customer_phone' => '+919876543210',
            'shipping_address' => ['address_line1' => '12 MG Road', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'billing_address' => ['address_line1' => '12 MG Road', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'subtotal' => 1000,
            'grand_total' => 1000,
            'payment_status' => 'paid',
            'order_status' => 'placed',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price' => 500,
            'taxable_value' => 1000,
            'total_amount' => 1000,
        ]);

        // Other customer cannot view or cancel
        $this->actingAs($other, 'web')
            ->get(route('account.orders.show', $order->order_number))
            ->assertNotFound();

        $this->actingAs($other, 'web')
            ->post(route('account.orders.cancel', $order->order_number))
            ->assertNotFound();

        // Owner can view detail and cancel eligible order (restores stock)
        $this->actingAs($owner, 'web')
            ->get(route('account.orders.show', $order->order_number))
            ->assertOk()
            ->assertSee('Delivery Address')
            ->assertSee('ORD-TEST-001');

        $this->actingAs($owner, 'web')
            ->post(route('account.orders.cancel', $order->order_number))
            ->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->order_status);
        $this->assertSame(10, $product->fresh()->stock_quantity);

        // Shipped orders cannot be cancelled
        $shipped = Order::create([
            'order_number' => 'ORD-TEST-002',
            'user_id' => $owner->id,
            'customer_name' => $owner->name,
            'customer_email' => $owner->email,
            'customer_phone' => '+919876543210',
            'shipping_address' => ['address_line1' => '12 MG Road', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'billing_address' => ['address_line1' => '12 MG Road', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'subtotal' => 500,
            'grand_total' => 500,
            'payment_status' => 'paid',
            'order_status' => 'shipped',
        ]);

        $this->actingAs($owner, 'web')
            ->post(route('account.orders.cancel', $shipped->order_number))
            ->assertSessionHas('error');

        $this->assertSame('shipped', $shipped->fresh()->order_status);
    }

    public function test_outlet_section_uses_new_name_and_hides_when_empty(): void
    {
        Setting::set('clearance_sale_managed', '1', 'clearance');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('The Outlet')
            ->assertDontSee('id="clearance-sale"', false);

        $product = Product::create([
            'name' => 'Outlet Velvet Throw',
            'slug' => 'outlet-velvet-throw',
            'category_slug' => 'sofa-decor',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 5,
        ]);

        ClearanceItem::create([
            'product_id' => $product->id,
            'discount_type' => 'percentage',
            'discount_value' => 30,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('id="clearance-sale"', false)
            ->assertSee('The Outlet')
            ->assertSee('Outlet Velvet Throw');
    }
}
