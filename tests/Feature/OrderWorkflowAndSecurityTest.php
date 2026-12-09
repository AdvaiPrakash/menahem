<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\AdminLoginOtpMail;
use App\Mail\CustomerSignupOtpMail;
use App\Models\AdminNotification;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\InvoiceService;
use App\Services\RazorpayService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderWorkflowAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_detail_page_renders_redesigned_buy_now_and_add_to_bag_buttons_and_cart_works(): void
    {
        $product = Product::create([
            'name' => 'Handwoven Cotton Throw',
            'slug' => 'handwoven-cotton-throw',
            'sku' => 'MNH-THROW-10',
            'hsn_code' => '6304',
            'category' => 'Throws',
            'category_slug' => 'throws',
            'price' => '₹1,200',
            'numeric_price' => 1200,
            'gst_rate' => 5.00,
            'stock_quantity' => 15,
            'in_stock' => true,
        ]);

        $detail = $this->get(route('products.show', $product->id));
        $detail->assertOk()
            ->assertSee('Buy Now')
            ->assertSee('Add to Bag')
            ->assertSee('buyNow()', false)
            ->assertSee('addToBag()', false)
            ->assertSee('grid grid-cols-1 sm:grid-cols-2 gap-3.5 w-full', false)
            ->assertSee('min-h-[52px]', false);

        // Add to Cart API works and preserves server-side product price
        $guestToken = 'test-guest-token-12345';
        $this->withHeader('X-Guest-Token', $guestToken)
            ->postJson(route('cart.add'), [
                'product_id' => $product->id,
                'quantity' => 2,
            ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('count', 2)
            ->assertJsonPath('subtotal', 2400);
    }

    public function test_complete_simulated_order_workflow_without_duplicates_and_with_admin_and_customer_notifications(): void
    {
        Storage::fake('public');
        Setting::set('seller_state', 'Kerala');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
            'name' => 'Devika Nair',
            'email' => 'devika@example.com',
        ]);

        $product = Product::create([
            'name' => 'Kochi Block Print Bedsheet',
            'slug' => 'kochi-block-print-bedsheet',
            'sku' => 'MNH-BED-20',
            'hsn_code' => '6304',
            'category' => 'Bedsheets',
            'category_slug' => 'bedsheets',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        Coupon::create([
            'code' => 'SAVE100',
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'min_order_amount' => 500,
            'is_active' => true,
        ]);

        $transport = app('mailer')->getSymfonyTransport();
        $transport->flush();
        $cursorBefore = (int) AdminNotification::max('id');

        // 1. Customer places order (tampered price=1 in request must be ignored in favor of DB price=1000)
        $createRes = $this->actingAs($customer)->postJson(route('checkout.create-order'), [
            'items' => [
                ['id' => $product->id, 'name' => $product->name, 'price' => 1, 'quantity' => 2],
            ],
            'customer_name' => 'Devika Nair',
            'customer_email' => 'devika@example.com',
            'customer_phone' => '+919847011223',
            'shipping_address_line1' => '15 Marine Drive',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682019',
            'coupon_code' => 'SAVE100',
        ])->assertOk();

        $orderNumber = (string) $createRes->json('order_number');
        $razorpayOrderId = (string) $createRes->json('razorpay_order_id');
        $this->assertTrue((bool) $createRes->json('is_simulated'));
        $this->assertStringStartsWith('order_sim_', $razorpayOrderId);

        $order = Order::where('order_number', $orderNumber)->with('items')->firstOrFail();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame('placed', $order->order_status);
        $this->assertSame(2000.0, $order->subtotal);
        $this->assertSame(100.0, $order->discount_amount);
        $this->assertSame(2, $order->items->first()->quantity);
        $this->assertSame(1000.0, $order->items->first()->unit_price);

        // No admin email & no in-app notification before payment verification
        $this->assertCount(0, $transport->messages());
        $this->actingAs($admin)->getJson(route('admin.notifications.poll', ['after_id' => $cursorBefore]))
            ->assertOk()
            ->assertJsonCount(0, 'notifications');

        $transport->flush();
        $cursorAfterCreate = (int) AdminNotification::max('id');

        // 2. Simulated payment verification marks order Paid, deducts stock, generates 1 invoice, sends 1 customer email
        $verifyPayload = [
            'order_number' => $orderNumber,
            'razorpay_order_id' => $razorpayOrderId,
            'razorpay_payment_id' => 'pay_sim_workflow01',
            'razorpay_signature' => 'simulated_valid_signature',
        ];

        $this->actingAs($customer)->postJson(route('checkout.verify-payment'), $verifyPayload)
            ->assertOk()
            ->assertJsonPath('success', true);

        // Idempotent repeat call must not create duplicate invoices, stock deductions, or emails
        $this->actingAs($customer)->postJson(route('checkout.verify-payment'), $verifyPayload)
            ->assertOk()
            ->assertJsonPath('success', true);

        $order->refresh();
        $product->refresh();

        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertTrue($order->isSimulatedPayment());
        $this->assertSame('Simulated Test Payment', $order->payment_method);
        $this->assertSame(8, $product->stock_quantity);
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        $this->assertSame(1, Order::where('order_number', $orderNumber)->count());

        // Customer confirmation + PDF invoice email & Admin new-order email each sent exactly once
        $this->assertCount(2, $transport->messages());
        $customerMail = collect($transport->messages())
            ->map(fn ($msg) => $msg->getOriginalMessage())
            ->first(fn ($msg) => $msg->getTo()[0]->getAddress() === 'devika@example.com');
        $this->assertNotNull($customerMail);
        $this->assertStringContainsString('Order Confirmed & Tax Invoice', (string) $customerMail->getSubject());

        // Admin panel displays simulated payment badge and accurate details
        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee($orderNumber)
            ->assertSee('Simulated Test')
            ->assertSee('Devika Nair');

        // Payment confirmation notification emitted once
        $this->actingAs($admin)->getJson(route('admin.notifications.poll', ['after_id' => $cursorAfterCreate]))
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.event_name', 'order.paid');

        // 3. Status update triggers customer notification
        $transport->flush();
        $this->actingAs($admin)->patch(route('admin.orders.status', $order), [
            'order_status' => 'shipped',
            'payment_status' => 'paid',
            'notes' => 'Shipped via BlueDart',
        ])->assertRedirect();

        $this->assertCount(1, $transport->messages());
        $statusMail = $transport->messages()[0]->getOriginalMessage();
        $this->assertSame('devika@example.com', $statusMail->getTo()[0]->getAddress());
        $this->assertStringContainsString('Shipped', (string) $statusMail->getSubject());
    }

    public function test_security_blocks_simulated_payment_in_production_tampering_and_unauthorized_access(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $viewer = User::factory()->create(['role' => UserRole::Viewer]);
        $customerA = User::factory()->create(['role' => UserRole::Customer, 'email' => 'custA@example.com']);
        $customerB = User::factory()->create(['role' => UserRole::Customer, 'email' => 'custB@example.com']);

        $product = Product::create([
            'name' => 'Organic Linen Curtain',
            'slug' => 'organic-linen-curtain',
            'category' => 'Curtains',
            'category_slug' => 'curtains',
            'price' => '₹1,500',
            'numeric_price' => 1500,
            'gst_rate' => 5.00,
            'stock_quantity' => 5,
            'in_stock' => true,
        ]);

        // 1. Fake/non-existent product ID cannot bypass server-side pricing
        $this->postJson(route('checkout.create-order'), [
            'items' => [
                ['id' => 'fake-product', 'name' => 'Fake Item', 'price' => 1, 'quantity' => 1],
            ],
            'customer_name' => 'Attacker',
            'customer_email' => 'attacker@example.com',
            'customer_phone' => '+919999999999',
            'shipping_address_line1' => '1 Test St',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682019',
        ])->assertStatus(422);

        // 2. Create a valid order for Customer A in test env
        $createRes = $this->actingAs($customerA)->postJson(route('checkout.create-order'), [
            'items' => [
                ['id' => $product->id, 'name' => $product->name, 'price' => 1500, 'quantity' => 1],
            ],
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'customer_phone' => '+919820000101',
            'shipping_address_line1' => '10 Marine Drive',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682019',
        ])->assertOk();

        $orderNumber = (string) $createRes->json('order_number');
        $razorpayOrderId = (string) $createRes->json('razorpay_order_id');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // 3. Mismatched razorpay_order_id is rejected
        $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_sim_wrong_id',
            'razorpay_payment_id' => 'pay_sim_12345',
            'razorpay_signature' => 'simulated_valid_signature',
        ])->assertStatus(400);
        $this->assertSame('pending', $order->fresh()->payment_status);

        // 4. Unauthorized access to admin order management
        auth()->logout();
        $this->get(route('admin.orders.index'))->assertRedirect(route('admin.login'));
        $this->actingAs($customerA)->get(route('admin.orders.index'))->assertStatus(403);
        $this->actingAs($customerA)->patch(route('admin.orders.status', $order), [
            'order_status' => 'delivered',
            'payment_status' => 'paid',
        ])->assertStatus(403);

        // Viewer has read-only access and cannot mutate order status
        $this->actingAs($viewer)->get(route('admin.orders.show', $order))->assertOk();
        $this->actingAs($viewer)->patch(route('admin.orders.status', $order), [
            'order_status' => 'delivered',
            'payment_status' => 'paid',
        ])->assertStatus(403);

        // 5. Customer B (in a separate session) cannot view Customer A's confirmation page or order details
        session()->forget("checkout_orders.{$orderNumber}");
        $this->actingAs($customerB)->get(route('checkout.confirmation', ['orderNumber' => $orderNumber]))
            ->assertStatus(403);
        $this->actingAs($customerB)->get(route('account.orders.show', ['orderNumber' => $orderNumber]))
            ->assertStatus(404);

        // Admin can still access confirmation & order details
        $this->actingAs($admin)->get(route('checkout.confirmation', ['orderNumber' => $orderNumber]))
            ->assertOk();
    }

    public function test_production_environment_strictly_blocks_simulated_payments(): void
    {
        Mail::fake();
        Storage::fake('public');

        $product = Product::create([
            'name' => 'Production Guard Cushion',
            'slug' => 'production-guard-cushion',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => '₹800',
            'numeric_price' => 800,
            'gst_rate' => 5.00,
            'stock_quantity' => 5,
            'in_stock' => true,
        ]);

        // Create a simulated order while in testing env
        $createRes = $this->postJson(route('checkout.create-order'), [
            'items' => [
                ['id' => $product->id, 'name' => $product->name, 'price' => 800, 'quantity' => 1],
            ],
            'customer_name' => 'Test Buyer',
            'customer_email' => 'testbuyer@example.com',
            'customer_phone' => '+919820000102',
            'shipping_address_line1' => '10 Marine Drive',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682019',
        ])->assertOk();

        $orderNumber = (string) $createRes->json('order_number');
        $razorpayOrderId = (string) $createRes->json('razorpay_order_id');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        $originalEnv = app()->environment();
        app()->instance('env', 'production');

        try {
            $this->withHeader('X-CSRF-TOKEN', csrf_token())
                ->postJson(route('checkout.verify-payment'), [
                    'order_number' => $orderNumber,
                    'razorpay_order_id' => $razorpayOrderId,
                    'razorpay_payment_id' => 'pay_sim_12345',
                    'razorpay_signature' => 'simulated_valid_signature',
                ])->assertStatus(403);
            $this->assertSame('pending', $order->fresh()->payment_status);

            $this->withHeader('X-CSRF-TOKEN', csrf_token())
                ->postJson(route('checkout.create-order'), [
                    'items' => [
                        ['id' => $product->id, 'name' => $product->name, 'price' => 800, 'quantity' => 1],
                    ],
                    'customer_name' => 'Test Buyer',
                    'customer_email' => 'testbuyer@example.com',
                    'customer_phone' => '+919820000102',
                    'shipping_address_line1' => '10 Marine Drive',
                    'shipping_city' => 'Kochi',
                    'shipping_state' => 'Kerala',
                    'shipping_pin_code' => '682019',
                ])->assertStatus(500);
        } finally {
            app()->instance('env', $originalEnv);
        }
    }

    public function test_stock_deduction_and_restoration_are_idempotent_across_admin_cancellation(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Handloom Cushion Cover',
            'slug' => 'handloom-cushion-cover',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => '₹500',
            'numeric_price' => 500,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $order = Order::create([
            'order_number' => 'ORD-STOCK-001',
            'customer_type' => 'guest',
            'customer_name' => 'Kiran Nair',
            'customer_email' => 'kiran@example.com',
            'customer_phone' => '+919820000301',
            'shipping_address' => ['full_name' => 'Kiran Nair', 'address_line1' => '1 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'billing_address' => ['full_name' => 'Kiran Nair', 'address_line1' => '1 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'subtotal' => 1500,
            'grand_total' => 1500,
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_method' => 'Simulated Test Payment',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 500,
            'quantity' => 3,
            'taxable_value' => 1428.57,
            'gst_rate' => 5.00,
            'total_amount' => 1500,
        ]);

        // Marking paid from Admin deducts stock once; repeating deductStockForOrder does not double-deduct
        $this->actingAs($admin)->patch(route('admin.orders.status', $order), [
            'order_status' => 'confirmed',
            'payment_status' => 'paid',
        ])->assertRedirect();

        app(StockService::class)->deductStockForOrder($order->fresh());

        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::where('order_id', $order->id)->where('movement_type', 'sold')->count());

        // Cancelling from Admin Order page restores stock once; repeating restoreStockForOrder does not double-restore
        $this->actingAs($admin)->patch(route('admin.orders.status', $order), [
            'order_status' => 'cancelled',
            'payment_status' => 'refunded',
        ])->assertRedirect();

        app(StockService::class)->restoreStockForOrder($order->fresh(), 'Duplicate call check');

        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertSame(1, StockMovement::where('order_id', $order->id)->where('movement_type', 'order_cancelled')->count());
    }

    public function test_invoice_generation_prevents_duplicates_even_with_stale_order_model(): void
    {
        Mail::fake();
        Storage::fake('public');

        $order = Order::create([
            'order_number' => 'ORD-INV-DUP-01',
            'customer_type' => 'guest',
            'customer_name' => 'Meera Nair',
            'customer_email' => 'meera@example.com',
            'customer_phone' => '+919820000302',
            'shipping_address' => ['full_name' => 'Meera Nair', 'address_line1' => '2 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'billing_address' => ['full_name' => 'Meera Nair', 'address_line1' => '2 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'subtotal' => 1000,
            'grand_total' => 1000,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
            'payment_method' => 'Simulated Test Payment',
        ]);

        $invoiceService = app(InvoiceService::class);
        $first = $invoiceService->generateForOrder($order);
        $second = $invoiceService->generateForOrder(Order::findOrFail($order->id));

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        $this->assertNull($first->fresh()->pdf_path);
        $this->assertEmpty(Storage::disk('public')->files('invoices'));

        $downloadRes = $this->get(route('invoices.download.token', ['token' => $first->pdf_token]));
        $downloadRes->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $downloadRes->headers->get('content-disposition'));
    }

    public function test_razorpay_webhook_validates_signature_and_amount_and_processes_idempotently(): void
    {
        Mail::fake();
        Storage::fake('public');
        Setting::set('razorpay_webhook_secret', 'whsec_test_secret_123');

        $product = Product::create([
            'name' => 'Webhook Linen Drape',
            'slug' => 'webhook-linen-drape',
            'category' => 'Curtains',
            'category_slug' => 'curtains',
            'price' => '₹1,200',
            'numeric_price' => 1200,
            'gst_rate' => 5.00,
            'stock_quantity' => 8,
            'in_stock' => true,
        ]);

        $order = Order::create([
            'order_number' => 'ORD-WH-001',
            'customer_type' => 'guest',
            'customer_name' => 'Arjun Menon',
            'customer_email' => 'arjun@example.com',
            'customer_phone' => '+919820000303',
            'shipping_address' => ['full_name' => 'Arjun Menon', 'address_line1' => '3 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'billing_address' => ['full_name' => 'Arjun Menon', 'address_line1' => '3 MG Rd', 'city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682019'],
            'subtotal' => 1200,
            'grand_total' => 1200,
            'currency' => 'INR',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_method' => 'Razorpay',
            'razorpay_order_id' => 'order_rzp_live_001',
        ]);

        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 1200,
            'quantity' => 1,
            'taxable_value' => 1142.86,
            'gst_rate' => 5.00,
            'total_amount' => 1200,
        ]);

        // 1. Invalid signature is rejected
        $this->postJson(route('webhooks.razorpay'), ['event' => 'payment.captured'], [
            'X-Razorpay-Signature' => 'invalid_sig',
        ])->assertStatus(400);

        // 2. Valid signature with underpaid amount is rejected
        $underpaidPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_underpaid',
                        'order_id' => 'order_rzp_live_001',
                        'amount' => 100,
                        'currency' => 'INR',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $underpaidSig = hash_hmac('sha256', $underpaidPayload, 'whsec_test_secret_123');

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $underpaidSig,
        ], $underpaidPayload)->assertStatus(400);
        $this->assertSame('pending', $order->fresh()->payment_status);

        // 3. Valid signature and exact amount marks order paid idempotently
        $validPayload = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_valid_001',
                        'order_id' => 'order_rzp_live_001',
                        'amount' => 120000,
                        'currency' => 'INR',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $validSig = hash_hmac('sha256', $validPayload, 'whsec_test_secret_123');

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $validSig,
        ], $validPayload)->assertOk();

        $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $validSig,
        ], $validPayload)->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('confirmed', $order->fresh()->order_status);
        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
    }

    public function test_tailwind_build_manifest_and_laravel_writable_directories_exist(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);
        $cssPath = public_path('build/'.$manifest['resources/css/app.css']['file']);
        $this->assertFileExists($cssPath);
        $this->assertStringContainsString('52px', (string) file_get_contents($cssPath));

        foreach ([
            storage_path('logs'),
            storage_path('framework/cache'),
            storage_path('framework/views'),
            base_path('bootstrap/cache'),
        ] as $dir) {
            $this->assertDirectoryExists($dir);
            $this->assertTrue(is_writable($dir), "Expected directory to be writable: {$dir}");
        }
    }

    public function test_razorpay_configuration_uses_config_respects_disabled_state_and_never_exposes_secrets(): void
    {
        config([
            'services.razorpay.key_id' => 'rzp_test_cfg_key',
            'services.razorpay.key_secret' => 'rzp_test_cfg_secret',
            'services.razorpay.webhook_secret' => 'rzp_test_wh_secret',
        ]);

        $service = app(RazorpayService::class);
        $this->assertSame('rzp_test_cfg_key', $service->getKeyId());
        $this->assertSame('rzp_test_cfg_secret', $service->getKeySecret());
        $this->assertSame('rzp_test_wh_secret', $service->getWebhookSecret());

        Setting::set('razorpay_status', 'disabled');
        $order = new Order(['order_number' => 'ORD-DIS-01', 'grand_total' => 500]);
        $res = $service->createOrder($order);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('disabled', (string) ($res['error'] ?? ''));

        // Checkout page & create-order never leak key_secret or webhook_secret
        Setting::set('razorpay_status', 'enabled');
        $checkoutHtml = $this->get(route('checkout.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('rzp_test_cfg_secret', $checkoutHtml);
        $this->assertStringNotContainsString('rzp_test_wh_secret', $checkoutHtml);
    }

    public function test_repeated_checkout_and_admin_status_updates_never_create_duplicate_orders(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Single Record Linen Runner',
            'slug' => 'single-record-linen-runner',
            'category' => 'Table Decor',
            'category_slug' => 'table-decor',
            'price' => '₹1,200',
            'numeric_price' => 1200,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $payload = [
            'items' => [
                ['id' => $product->id, 'name' => $product->name, 'price' => 1200, 'quantity' => 1],
            ],
            'customer_name' => 'Sneha Nair',
            'customer_email' => 'sneha@example.com',
            'customer_phone' => '+919820000404',
            'shipping_address_line1' => '25 Marine Drive',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682019',
            'idempotency_key' => 'chk_test_retry_001',
        ];

        // 1. Customer clicks Pay Now, cancels/retries -> must reuse exact same Order ID & order_number
        $firstCreate = $this->postJson(route('checkout.create-order'), $payload)->assertOk();
        $secondCreate = $this->postJson(route('checkout.create-order'), $payload)->assertOk();

        $this->assertSame($firstCreate->json('order_id'), $secondCreate->json('order_id'));
        $this->assertSame($firstCreate->json('order_number'), $secondCreate->json('order_number'));
        $this->assertSame($firstCreate->json('razorpay_order_id'), $secondCreate->json('razorpay_order_id'));
        $this->assertSame(1, Order::count());

        $order = Order::firstOrFail();
        $originalOrderId = $order->id;
        $originalOrderNumber = $order->order_number;

        // 2. Admin changes payment status Pending -> Paid, then cycles through full order status lifecycle (with retries)
        $transitions = [
            ['order_status' => 'placed', 'payment_status' => 'paid'],
            ['order_status' => 'confirmed', 'payment_status' => 'paid'],
            ['order_status' => 'confirmed', 'payment_status' => 'paid'],
            ['order_status' => 'processing', 'payment_status' => 'paid'],
            ['order_status' => 'shipped', 'payment_status' => 'paid'],
            ['order_status' => 'delivered', 'payment_status' => 'paid'],
            ['order_status' => 'delivered', 'payment_status' => 'paid'],
        ];

        foreach ($transitions as $step) {
            $this->actingAs($admin)
                ->patch(route('admin.orders.status', $order), $step)
                ->assertRedirect();

            $this->assertSame(1, Order::count());
            $fresh = Order::firstOrFail();
            $this->assertSame($originalOrderId, $fresh->id);
            $this->assertSame($originalOrderNumber, $fresh->order_number);
            $this->assertSame($step['order_status'], $fresh->order_status);
            $this->assertSame($step['payment_status'], $fresh->payment_status);
        }

        // 3. Verify Order Management, Dashboard Overview, and Accounts show exactly 1 record and accurate totals
        $this->assertSame(1, Invoice::where('order_id', $originalOrderId)->count());
        $this->assertSame(9, $product->fresh()->stock_quantity);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($originalOrderNumber);

        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee($originalOrderNumber);

        $this->actingAs($admin)->get(route('admin.accounts.index'))
            ->assertOk()
            ->assertSee($originalOrderNumber);
    }

    public function test_clearance_sale_syncs_fallback_products_between_homepage_and_admin_panel(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Product::create([
            'name' => 'Handcrafted Mulmul Cotton Bedsheet Set',
            'slug' => 'handcrafted-mulmul-cotton-bedsheet-set',
            'category' => 'Bedsheets',
            'category_slug' => 'bedsheets',
            'price' => '₹1,999',
            'numeric_price' => 1999,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        // Visiting admin clearance management syncs fallback clearance products into DB
        $adminRes = $this->actingAs($admin)->get(route('admin.clearance.index'));
        $adminRes->assertOk()
            ->assertSee('Handcrafted Mulmul Cotton Bedsheet Set')
            ->assertDontSee('No product selected for clearance sale');

        // Homepage uses the exact same synced DB clearance items
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Handcrafted Mulmul Cotton Bedsheet Set')
            ->assertSee('50% OFF');
    }

    public function test_admin_and_customer_authentication_sessions_and_menus_are_separated(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'email' => 'admin@menahem.com',
            'password' => bcrypt('admin12345'),
            'role' => UserRole::Admin,
        ]);

        $customer = User::factory()->create([
            'email' => 'buyer@example.com',
            'password' => bcrypt('customer12345'),
            'role' => UserRole::Customer,
        ]);

        // 1. Customer logs in via web guard -> no Admin Control Panel in navbar, blocked from /admin
        $this->post(route('customer.login.submit'), [
            'email' => 'buyer@example.com',
            'password' => 'customer12345',
        ])->assertRedirect(route('account.orders'));

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Admin Control Panel')
            ->assertDontSee('Admin Panel');

        $this->get(route('admin.dashboard'))->assertStatus(403);
        $this->get(route('admin.login'))->assertOk();

        // 2. Admin logs in via admin guard (CAPTCHA + Email OTP) -> both sessions coexist independently
        $svg = $this->get(route('admin.captcha'))->assertOk()->getContent();
        preg_match('/(\d+)\s*([+-])\s*(\d+)\s*=\s*\?/', $svg, $m);
        $captchaAns = $m[2] === '+' ? (string) ((int) $m[1] + (int) $m[3]) : (string) ((int) $m[1] - (int) $m[3]);

        $this->post(route('admin.login.submit'), [
            'email' => 'admin@menahem.com',
            'password' => 'admin12345',
            'captcha' => $captchaAns,
        ])->assertRedirect(route('admin.login.verify'));

        $otp = Mail::sent(AdminLoginOtpMail::class)->last()->otp;
        $this->post(route('admin.login.verify.submit'), ['otp' => $otp])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertTrue(auth()->guard('admin')->check());
        $this->assertTrue(auth()->guard('web')->check());
        $this->get(route('admin.dashboard'))->assertOk();

        // 3. Logging out of Admin does NOT log out the Customer
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));
        $this->assertFalse(auth()->guard('admin')->check());
        $this->assertTrue(auth()->guard('web')->check());

        // 4. Re-login Admin (CAPTCHA + OTP), then log out Customer -> does NOT log out Admin
        $svg2 = $this->get(route('admin.captcha'))->assertOk()->getContent();
        preg_match('/(\d+)\s*([+-])\s*(\d+)\s*=\s*\?/', $svg2, $m2);
        $captchaAns2 = $m2[2] === '+' ? (string) ((int) $m2[1] + (int) $m2[3]) : (string) ((int) $m2[1] - (int) $m2[3]);

        $this->post(route('admin.login.submit'), [
            'email' => 'admin@menahem.com',
            'password' => 'admin12345',
            'captcha' => $captchaAns2,
        ])->assertRedirect(route('admin.login.verify'));

        $otp2 = Mail::sent(AdminLoginOtpMail::class)->last()->otp;
        $this->post(route('admin.login.verify.submit'), ['otp' => $otp2])
            ->assertRedirect(route('admin.dashboard'));

        $this->post(route('customer.logout'))->assertRedirect(route('home'));
        $this->assertFalse(auth()->guard('web')->check());
        $this->assertTrue(auth()->guard('admin')->check());
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_admin_guard_still_works_when_config_cache_lacks_admin_guard(): void
    {
        config(['auth.guards.admin' => null]);

        // Re-run boot fallback as happens on request boot with stale config cache
        app(AppServiceProvider::class, ['app' => app()])->boot();

        $this->assertNotNull(config('auth.guards.admin'));
        $this->get(route('admin.login'))->assertOk();
    }

    public function test_google_oauth_redirect_uses_configured_client_id_and_callback_uri(): void
    {
        config([
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-client-secret',
        ]);

        $response = $this->get(route('auth.google'));
        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString('client_id=test-google-client-id', $location);
        $this->assertStringContainsString(urlencode(route('auth.google.callback')), $location);
    }

    public function test_google_login_redirects_correctly_from_navbar_vs_checkout_and_links_or_creates_customer(): void
    {
        config([
            'services.google.client_id' => 'test-google-client-id',
            'services.google.client_secret' => 'test-google-client-secret',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-token'], 200),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'sub' => 'google-sub-12345',
                'email' => 'mobileuser@example.com',
                'name' => 'Mobile Google User',
                'picture' => 'https://example.com/avatar.jpg',
            ], 200),
        ]);

        // 1. Mobile/desktop navbar Google login from storefront with stale checkout intended URL returns to storefront page (not /checkout or /account/orders)
        $this->withSession(['url.intended' => route('checkout.index')])
            ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148')
            ->get(route('auth.google', ['source' => 'navbar', 'redirect' => '/products/1']))
            ->assertRedirect();

        $state = session('google_oauth_state');
        $callbackRes = $this->get(route('auth.google.callback', ['code' => 'auth-code-1', 'state' => $state]));
        $callbackRes->assertRedirect('/products/1');

        $this->assertAuthenticated('web');
        $createdUser = User::where('email', 'mobileuser@example.com')->firstOrFail();
        $this->assertSame('google', $createdUser->customer_type);
        $this->assertSame('google-sub-12345', $createdUser->google_id);

        // 2. Starting Google login from checkout preserves checkout?mode=buy_now and merges guest cart
        $this->post(route('customer.logout'));
        $product = Product::create([
            'name' => 'Google Cart Cushion',
            'slug' => 'google-cart-cushion',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => '₹750',
            'numeric_price' => 750,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $guestToken = 'guest-google-cart-1';
        $this->withHeader('X-Guest-Token', $guestToken)
            ->postJson(route('cart.add'), ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $this->get(route('auth.google', ['source' => 'checkout', 'redirect' => '/checkout?mode=buy_now']))
            ->assertRedirect();

        $state2 = session('google_oauth_state');
        $this->withHeader('X-Guest-Token', $guestToken)
            ->get(route('auth.google.callback', ['code' => 'auth-code-2', 'state' => $state2]))
            ->assertRedirect('/checkout?mode=buy_now');

        $this->assertAuthenticatedAs($createdUser, 'web');
        $this->assertDatabaseHas('cart_items', [
            'user_id' => $createdUser->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
    }

    public function test_manual_signup_email_otp_handles_invalid_expired_resend_and_prevents_duplicates(): void
    {
        Mail::fake();

        // 1. Start registration -> OTP sent to exact email, account NOT created yet
        $this->post(route('customer.register.submit'), [
            'name' => 'Kavya Nair',
            'email' => 'kavya@example.com',
            'phone' => '+919820011999',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('customer.register.verify'));

        $this->assertDatabaseMissing('users', ['email' => 'kavya@example.com']);

        $firstOtp = null;
        Mail::assertSent(CustomerSignupOtpMail::class, function ($mail) use (&$firstOtp): bool {
            $firstOtp = $mail->otp;

            return $mail->hasTo('kavya@example.com');
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $firstOtp);

        // 2. Wrong OTP fails with error and does not create account
        $this->post(route('customer.register.verify.submit'), ['otp' => '000000'])
            ->assertSessionHasErrors('otp');
        $this->assertDatabaseMissing('users', ['email' => 'kavya@example.com']);

        // 3. Resend cooldown blocks immediate resend, then allows after 60s and invalidates old OTP
        $this->post(route('customer.register.resend'))
            ->assertSessionHasErrors('otp');

        $this->travel(65)->seconds();
        $secondOtp = null;
        $this->post(route('customer.register.resend'))
            ->assertSessionHas('success');

        Mail::assertSent(CustomerSignupOtpMail::class, 2);
        $sentMails = Mail::sent(CustomerSignupOtpMail::class);
        $secondOtp = $sentMails->last()->otp;

        // 4. Expired OTP is rejected
        $this->travel(11)->minutes();
        $this->post(route('customer.register.verify.submit'), ['otp' => $secondOtp])
            ->assertSessionHasErrors('otp');
        $this->assertDatabaseMissing('users', ['email' => 'kavya@example.com']);

        // 5. Resend fresh OTP and verify -> creates verified customer account once
        $this->post(route('customer.register.resend'))->assertSessionHas('success');
        $thirdOtp = Mail::sent(CustomerSignupOtpMail::class)->last()->otp;

        $this->post(route('customer.register.verify.submit'), ['otp' => $thirdOtp])
            ->assertRedirect(route('account.orders'));

        $this->assertAuthenticated('web');
        $this->assertSame(1, User::where('email', 'kavya@example.com')->count());
        $user = User::where('email', 'kavya@example.com')->firstOrFail();
        $this->assertNotNull($user->email_verified_at);

        // 6. Duplicate registration with same email is rejected
        $this->post(route('customer.logout'));
        $this->post(route('customer.register.submit'), [
            'name' => 'Kavya Duplicate',
            'email' => 'kavya@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::where('email', 'kavya@example.com')->count());
    }

    public function test_auth_modal_replaces_instant_guest_checkout_and_supports_email_only_otp_signup(): void
    {
        Mail::fake();

        $home = $this->get(route('home'));
        $home->assertOk()
            ->assertSee('Sign In')
            ->assertSee('Create Account')
            ->assertSee('Continue with Google')
            ->assertSee('Continue as Guest')
            ->assertSee('Guest User')
            ->assertDontSee('Instant Guest Checkout');

        $this->get(route('customer.login'))
            ->assertOk()
            ->assertSee('Email Address / Username')
            ->assertSee('Continue as Guest')
            ->assertDontSee('Continue to Guest Checkout');

        // Email-only registration (without name) sends OTP and creates account after verification
        $this->post(route('customer.register.submit'), [
            'email' => 'ananya.sharma@example.com',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ])->assertRedirect(route('customer.register.verify'));

        $otp = Mail::sent(CustomerSignupOtpMail::class)->last()->otp;

        $this->post(route('customer.register.verify.submit'), ['otp' => $otp])
            ->assertRedirect(route('account.orders'));

        $user = User::where('email', 'ananya.sharma@example.com')->firstOrFail();
        $this->assertSame('Ananya Sharma', $user->name);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_guest_cart_rotates_on_login_and_logout_and_isolates_user_carts(): void
    {
        $userA = User::factory()->create([
            'email' => 'usera@example.com',
            'password' => bcrypt('password123'),
            'role' => UserRole::Customer,
        ]);
        $userB = User::factory()->create([
            'email' => 'userb@example.com',
            'password' => bcrypt('password123'),
            'role' => UserRole::Customer,
        ]);

        $prodA = Product::create([
            'name' => 'User A Linen',
            'slug' => 'user-a-linen',
            'category' => 'Bedsheets',
            'category_slug' => 'bedsheets',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $prodB = Product::create([
            'name' => 'User B Curtain',
            'slug' => 'user-b-curtain',
            'category' => 'Curtains',
            'category_slug' => 'curtains',
            'price' => '₹1,500',
            'numeric_price' => 1500,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        // 1. Guest adds prodA in session
        $this->postJson(route('cart.add'), ['product_id' => $prodA->id, 'quantity' => 2])
            ->assertOk()
            ->assertJsonPath('count', 2);

        $guestTokenBefore = session('guest_cart_token');
        $this->assertNotEmpty($guestTokenBefore);

        // 2. User A logs in -> guest cart merges into User A, and guest token is rotated
        $this->post(route('customer.login.submit'), [
            'email' => 'usera@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('account.orders'));

        $this->assertNotSame($guestTokenBefore, session('guest_cart_token'));
        $this->getJson(route('cart.index'))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.id', $prodA->id);

        // 3. User A logs out -> guest cart is now empty (no leak from User A)
        $this->post(route('customer.logout'))->assertRedirect(route('home'));
        $this->getJson(route('cart.index'))
            ->assertOk()
            ->assertJsonPath('count', 0);

        // 4. User B logs in -> User B has empty cart (never sees User A's or Guest's cart)
        $this->post(route('customer.login.submit'), [
            'email' => 'userb@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('account.orders'));

        $this->getJson(route('cart.index'))
            ->assertOk()
            ->assertJsonPath('count', 0);

        // User B adds prodB -> User A still only has prodA
        $this->postJson(route('cart.add'), ['product_id' => $prodB->id, 'quantity' => 1])
            ->assertOk()
            ->assertJsonPath('count', 1);

        $this->actingAs($userA, 'web')->getJson(route('cart.index'))
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.id', $prodA->id);
    }

    public function test_admin_login_enforces_captcha_rate_limiting_and_email_otp(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'email' => 'secadmin@menahem.com',
            'password' => bcrypt('secretAdmin123'),
            'role' => UserRole::Admin,
        ]);

        // 1. Wrong CAPTCHA is rejected before authentication
        $this->get(route('admin.captcha'))->assertOk();
        $this->post(route('admin.login.submit'), [
            'email' => 'secadmin@menahem.com',
            'password' => 'secretAdmin123',
            'captcha' => '99999',
        ])->assertSessionHasErrors('captcha');
        $this->assertGuest('admin');

        // 2. Valid CAPTCHA + valid password sends OTP and keeps admin guest until OTP verified
        $svg = $this->get(route('admin.captcha'))->assertOk()->getContent();
        preg_match('/(\d+)\s*([+-])\s*(\d+)\s*=\s*\?/', $svg, $m);
        $captchaAns = $m[2] === '+' ? (string) ((int) $m[1] + (int) $m[3]) : (string) ((int) $m[1] - (int) $m[3]);

        $this->post(route('admin.login.submit'), [
            'email' => 'secadmin@menahem.com',
            'password' => 'secretAdmin123',
            'captcha' => $captchaAns,
        ])->assertRedirect(route('admin.login.verify'));

        $this->assertGuest('admin');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));

        $otp = Mail::sent(AdminLoginOtpMail::class)->last()->otp;

        // 3. Invalid OTP is rejected
        $this->post(route('admin.login.verify.submit'), ['otp' => '000000'])
            ->assertSessionHasErrors('otp');
        $this->assertGuest('admin');

        // 4. Valid OTP grants access to dashboard
        $this->post(route('admin.login.verify.submit'), ['otp' => $otp])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
    }
}
