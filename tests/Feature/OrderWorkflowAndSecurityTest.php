<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AdminNotification;
use App\Models\Coupon;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        // Admin received 1 New Order email & 1 in-app notification
        $this->assertCount(1, $transport->messages());
        $this->actingAs($admin)->getJson(route('admin.notifications.poll', ['after_id' => $cursorBefore]))
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.event_name', 'order.created');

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

        // Customer confirmation + PDF invoice email sent exactly once
        $this->assertCount(1, $transport->messages());
        $customerMail = $transport->messages()[0]->getOriginalMessage();
        $this->assertSame('devika@example.com', $customerMail->getTo()[0]->getAddress());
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
}
