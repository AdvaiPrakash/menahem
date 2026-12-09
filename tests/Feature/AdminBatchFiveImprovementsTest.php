<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\VisitorSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminBatchFiveImprovementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_issue_1_order_status_rework_confirmation_json_update_and_tracking(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $order = Order::create([
            'order_number' => 'ORD-ISS1-001',
            'customer_type' => 'guest',
            'customer_name' => 'Asha Menon',
            'customer_email' => 'asha@example.com',
            'customer_phone' => '+919820011223',
            'shipping_address' => ['full_name' => 'Asha Menon', 'address_line1' => '1 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'billing_address' => ['full_name' => 'Asha Menon', 'address_line1' => '1 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'subtotal' => 1000,
            'grand_total' => 1000,
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'billing_type' => 'website',
            'payment_method' => 'Razorpay',
            'notes' => 'Initial note',
        ]);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Are you sure you want to update?')
            ->assertSee('Save Tracking');

        // JSON status update with empty notes preserves existing notes and triggers 1 status email
        $this->actingAs($admin)->patchJson(route('admin.orders.status', $order), [
            'order_status' => 'shipped',
            'payment_status' => 'paid',
            'tracking_info' => 'DTDC: D99887766',
            'notes' => '',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('order_status', 'shipped')
            ->assertJsonPath('payment_status', 'paid');

        $order->refresh();
        $this->assertStringContainsString('Tracking: DTDC: D99887766', (string) $order->notes);
        $this->assertStringContainsString('Initial note', (string) $order->notes);
        $this->assertSame(1, Order::count());

        Mail::assertSent(OrderStatusUpdatedMail::class, 1);
    }

    public function test_issue_2_manual_order_requires_email_and_autofills_location_from_pincode(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Linen Throw',
            'slug' => 'linen-throw',
            'category' => 'Throws',
            'category_slug' => 'throws',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        // Pincode lookup returns country
        $this->getJson(route('checkout.pincode-lookup', ['pincode' => '682019']))
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('country', 'India');

        // Manual order rejects missing email
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'manual_order',
            'customer_name' => 'Manual Buyer',
            'customer_phone' => '+919820011224',
            'payment_method' => 'UPI',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertSessionHasErrors('customer_email');

        // Manual order with email and pincode stores verified location details
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'manual_order',
            'customer_name' => 'Manual Buyer',
            'customer_email' => 'manual@example.com',
            'customer_phone' => '+919820011224',
            'shipping_pin_code' => '682019',
            'shipping_address_line1' => '42 River View',
            'payment_method' => 'UPI',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertSessionHasNoErrors();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('manual_order', $order->billing_type);
        $this->assertSame('682019', $order->shipping_address['pin_code'] ?? null);
        $this->assertSame('India', $order->shipping_address['country'] ?? null);
        $this->assertNotEmpty($order->shipping_address['location'] ?? null);
    }

    public function test_issue_3_and_4_accounts_billing_type_filter_export_and_walkin_excluded_from_orders(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Cotton Cushion',
            'slug' => 'cotton-cushion',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => '₹500',
            'numeric_price' => 500,
            'gst_rate' => 5.00,
            'stock_quantity' => 20,
            'in_stock' => true,
        ]);

        // 1. Create Walk-in Purchase -> must NOT appear in Order Management or emit Order Notification
        $notifCountBefore = AdminNotification::count();
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'walk_in',
            'customer_name' => 'Walkin Shopper',
            'customer_phone' => '+919820011225',
            'payment_method' => 'Cash',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 500],
            ],
        ])->assertSessionHasNoErrors();

        $walkInOrder = Order::where('customer_name', 'Walkin Shopper')->firstOrFail();
        $this->assertSame('walk_in', $walkInOrder->billing_type);
        $this->assertSame($notifCountBefore, AdminNotification::count());

        // 2. Create Manual Order -> MUST appear in Order Management and emit Order Notification
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'manual_order',
            'customer_name' => 'Phone Order Customer',
            'customer_email' => 'phoneorder@example.com',
            'customer_phone' => '+919820011226',
            'shipping_pin_code' => '682019',
            'shipping_address_line1' => '10 Park St',
            'payment_method' => 'UPI',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 500],
            ],
        ])->assertSessionHasNoErrors();

        $manualOrder = Order::where('customer_name', 'Phone Order Customer')->firstOrFail();
        $this->assertSame('manual_order', $manualOrder->billing_type);
        $this->assertGreaterThan($notifCountBefore, AdminNotification::count());

        // 3. Create Website Order
        $websiteOrder = Order::create([
            'order_number' => 'ORD-WEB-9001',
            'customer_type' => 'guest',
            'customer_name' => 'Online Buyer',
            'customer_email' => 'online@example.com',
            'customer_phone' => '+919820011227',
            'shipping_address' => ['full_name' => 'Online Buyer', 'address_line1' => '5 Main Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'billing_address' => ['full_name' => 'Online Buyer', 'address_line1' => '5 Main Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'subtotal' => 500,
            'grand_total' => 500,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
            'billing_type' => 'website',
            'payment_method' => 'Razorpay',
        ]);

        // Order Management shows Manual Order & Website Order, NOT Walk-in Purchase
        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertDontSee($walkInOrder->order_number)
            ->assertSee($manualOrder->order_number)
            ->assertSee($websiteOrder->order_number);

        // Accounts shows all, and Billing Type filter isolates each accurately
        $this->actingAs($admin)->get(route('admin.accounts.index', ['billing_type' => 'walk_in']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('order_number')->contains($walkInOrder->order_number)
                && ! $orders->pluck('order_number')->contains($manualOrder->order_number)
                && ! $orders->pluck('order_number')->contains($websiteOrder->order_number));

        $this->actingAs($admin)->get(route('admin.accounts.index', ['billing_type' => 'manual_order']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('order_number')->contains($manualOrder->order_number)
                && ! $orders->pluck('order_number')->contains($walkInOrder->order_number)
                && ! $orders->pluck('order_number')->contains($websiteOrder->order_number));

        $this->actingAs($admin)->get(route('admin.accounts.index', ['billing_type' => 'website']))
            ->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->pluck('order_number')->contains($websiteOrder->order_number)
                && ! $orders->pluck('order_number')->contains($walkInOrder->order_number)
                && ! $orders->pluck('order_number')->contains($manualOrder->order_number));

        // Filtered PDF & CSV exports succeed
        $this->actingAs($admin)->get(route('admin.accounts.export-pdf', ['billing_type' => 'walk_in']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $xlsxRes = $this->actingAs($admin)->get(route('admin.accounts.export-excel', ['billing_type' => 'manual_order']))
            ->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $xlsxRes->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $xlsxRes->getContent());

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'xlsx_test_');
        file_put_contents($tmpXlsx, $xlsxRes->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpXlsx) === true);
        $sheetXml = (string) ($zip->getFromName('xl/worksheets/sheet1.xml').$zip->getFromName('xl/sharedStrings.xml'));
        $zip->close();
        @unlink($tmpXlsx);
        $this->assertStringContainsString($manualOrder->order_number, $sheetXml);
        $this->assertStringNotContainsString($walkInOrder->order_number, $sheetXml);
    }

    public function test_issue_5_visitor_analytics_tracks_sessions_anonymizes_ip_and_blocks_non_admins(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $customer = User::factory()->create(['role' => UserRole::Customer]);

        // Visiting storefront tracks session & increments visits_count on refresh without exposing raw IP
        $first = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.45'])
            ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/125.0.0.0')
            ->withHeader('CF-IPCountry', 'IN')
            ->get(route('home'));
        $first->assertOk();

        $vidCookie = $first->getCookie('menahem_vid')?->getValue();
        $this->assertNotEmpty($vidCookie);

        // Second page visit in same session with same cookie increments visits_count instead of duplicating session
        $this->withCookie('menahem_vid', $vidCookie)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.45'])
            ->get(route('products.index'))
            ->assertOk();

        $this->assertSame(1, VisitorSession::count());
        $session = VisitorSession::firstOrFail();
        $this->assertSame(2, $session->visits_count);
        $this->assertSame('India', $session->country);
        $this->assertSame('Desktop', $session->device_type);
        $this->assertSame('Chrome', $session->browser);
        $this->assertSame('Windows', $session->platform);
        $this->assertNotSame('203.0.113.45', $session->ip_hash);

        // Non-admins cannot access analytics
        $this->get(route('admin.analytics.index'))->assertRedirect(route('admin.login'));
        $this->actingAs($customer)->get(route('admin.analytics.index'))->assertStatus(403);

        // Admin sees KPIs, breakdowns, and never raw IP
        $this->actingAs($admin)->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertSee('Website Visitor Analytics')
            ->assertSee('Unique Visitors')
            ->assertSee('India')
            ->assertDontSee('203.0.113.45');
    }
}
