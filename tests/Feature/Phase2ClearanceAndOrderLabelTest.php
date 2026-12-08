<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ClearanceItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2ClearanceAndOrderLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_clearance_sale_section_hides_when_empty_and_shows_when_active_product_exists(): void
    {
        Setting::set('clearance_sale_managed', '1', 'clearance');

        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="clearance-sale"', false);

        $product = Product::create([
            'name' => 'Clearance Silk Throw',
            'slug' => 'clearance-silk-throw',
            'category' => 'Throws',
            'category_slug' => 'throws',
            'price' => '₹2,000',
            'numeric_price' => 2000,
            'stock_quantity' => 5,
            'in_stock' => true,
            'is_active' => true,
        ]);

        $clearance = ClearanceItem::create([
            'product_id' => $product->id,
            'discount_type' => 'percentage',
            'discount_value' => 25,
            'show_on_homepage' => true,
            'show_in_all_products' => true,
            'display_order' => 1,
            'is_active' => true,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('id="clearance-sale"', false)
            ->assertSee('Clearance Silk Throw');

        $clearance->update(['is_active' => false]);

        $this->get('/')
            ->assertOk()
            ->assertDontSee('id="clearance-sale"', false);
    }

    public function test_order_address_label_pdf_download_and_print_view(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Setting::set('seller_name', 'MENAHEM TEXTILES', 'business');
        Setting::set('seller_address', '52/1307 St James Road, Kochi, Kerala', 'business');
        Setting::set('seller_phone', '+91 8129 4620 45', 'business');
        Setting::set('seller_pincode', '682019', 'business');

        $order = Order::create([
            'order_number' => 'MNH-LBL-1001',
            'customer_name' => 'Asha Menon',
            'customer_email' => 'asha@example.com',
            'customer_phone' => '+91 9876543210',
            'shipping_address' => [
                'full_name' => 'Asha Menon',
                'phone' => '+91 9876543210',
                'address_line1' => '14 MG Road',
                'address_line2' => 'Indiranagar',
                'city' => 'Bengaluru',
                'state' => 'Karnataka',
                'country' => 'India',
                'pin_code' => '560038',
            ],
            'subtotal' => 1500,
            'grand_total' => 1500,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        // Print view
        $this->actingAs($admin)->get(route('admin.orders.address-label.print', $order))
            ->assertOk()
            ->assertSee('MENAHEM TEXTILES')
            ->assertSee('682019')
            ->assertSee('Asha Menon')
            ->assertSee('14 MG Road, Indiranagar')
            ->assertSee('Bengaluru, Karnataka, India')
            ->assertSee('560038')
            ->assertSee('+91 9876543210');

        // PDF download
        $pdfResp = $this->actingAs($admin)->get(route('admin.orders.address-label', $order));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));

        // Existing invoice download still works
        $this->actingAs($admin)->get(route('admin.orders.invoice', $order))
            ->assertOk();
    }
}
