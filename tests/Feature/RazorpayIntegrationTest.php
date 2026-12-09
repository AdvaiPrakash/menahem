<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AdminNotification;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RazorpayTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Services\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RazorpayIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        config([
            'services.razorpay.mode' => 'test',
            'services.razorpay.key_id' => 'rzp_test_1234567890',
            'services.razorpay.key_secret' => 'rzp_test_secret_abcdef',
            'services.razorpay.webhook_secret' => 'whsec_test_abcdef',
        ]);

        Setting::set('seller_state', 'Kerala');
        Setting::set('razorpay_status', 'enabled');

        $category = Category::create([
            'name' => 'Curtains',
            'slug' => 'curtains',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Linen Sheer Curtain',
            'slug' => 'linen-sheer-curtain',
            'category' => 'Curtains',
            'category_id' => $category->id,
            'category_slug' => 'curtains',
            'price' => '₹1000',
            'numeric_price' => 1000.00,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'email' => 'customer@example.com',
            'role' => UserRole::Customer,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function checkoutPayload(array $overrides = []): array
    {
        return array_merge([
            'items' => [
                ['id' => $this->product->id, 'name' => $this->product->name, 'price' => 1000, 'quantity' => 1],
            ],
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '9876543210',
            'shipping_address_line1' => '12 MG Road',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_country' => 'India',
            'shipping_pin_code' => '682001',
            'billing_same_as_shipping' => true,
        ], $overrides);
    }

    protected function signCheckout(string $razorpayOrderId, string $razorpayPaymentId): string
    {
        return hash_hmac('sha256', "{$razorpayOrderId}|{$razorpayPaymentId}", 'rzp_test_secret_abcdef');
    }

    protected function signWebhook(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, 'whsec_test_abcdef');
    }

    public function test_successful_razorpay_payment_verifies_deducts_stock_generates_invoice_and_reconciles_actual_fee(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_success_1',
                'amount' => 100000,
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_rzp_success_1' => Http::response([
                'id' => 'pay_rzp_success_1',
                'order_id' => 'order_rzp_success_1',
                'method' => 'upi',
                'status' => 'captured',
                'amount' => 100000,
                'currency' => 'INR',
                'vpa' => 'customer@upi',
                'captured' => true,
                'fee' => 2360,
                'tax' => 360,
                'settlement_id' => 'setl_001',
            ], 200),
        ]);

        $createRes = $this->actingAs($this->customer)->postJson(route('checkout.create-order'), $this->checkoutPayload());
        $createRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('razorpay_order_id', 'order_rzp_success_1')
            ->assertJsonPath('is_simulated', false);

        $orderNumber = $createRes->json('order_number');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // Strict business rule: customer is never charged a gateway fee
        $this->assertSame(0.0, $order->gateway_fee);
        $this->assertSame($order->grand_total, round($order->subtotal - $order->discount_amount + $order->shipping_fee, 2));
        $this->assertSame($createRes->json('amount'), (int) round($order->grand_total * 100));

        $sig = $this->signCheckout('order_rzp_success_1', 'pay_rzp_success_1');
        $verifyRes = $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_rzp_success_1',
            'razorpay_payment_id' => 'pay_rzp_success_1',
            'razorpay_signature' => $sig,
        ]);

        $verifyRes->assertStatus(200)->assertJsonPath('success', true);

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame('Razorpay (UPI)', $order->payment_method);
        $this->assertSame('pay_rzp_success_1', $order->razorpay_payment_id);

        $this->product->refresh();
        $this->assertSame(9, $this->product->stock_quantity);

        $this->assertDatabaseHas('invoices', ['order_id' => $order->id]);
        $tx = RazorpayTransaction::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('reconciled', $tx->reconciliation_status);
        $this->assertSame(20.00, (float) $tx->gateway_fee);
        $this->assertSame(3.60, (float) $tx->gateway_tax);
        $this->assertSame(23.60, (float) $tx->total_deduction);
    }

    public function test_failed_payment_and_abandoned_checkout_do_not_mark_order_paid_or_deduct_stock(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_fail_1',
                'amount' => 100000,
                'currency' => 'INR',
            ], 200),
        ]);

        $createRes = $this->actingAs($this->customer)->postJson(route('checkout.create-order'), $this->checkoutPayload());
        $orderNumber = $createRes->json('order_number');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // Abandoned checkout: still pending, no stock deduction, no invoice
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
        $this->assertDatabaseMissing('invoices', ['order_id' => $order->id]);

        // Client reports payment.failed
        $this->postJson(route('checkout.payment-failed'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_rzp_fail_1',
            'error_description' => 'Insufficient funds in UPI account',
        ])->assertStatus(200)->assertJsonPath('success', true);

        $order->refresh();
        $this->assertSame('failed', $order->payment_status);
        $this->assertSame('placed', $order->order_status);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
        $this->assertDatabaseMissing('invoices', ['order_id' => $order->id]);
    }

    public function test_retry_after_failed_payment_reuses_existing_order_and_my_orders_pay_now_works(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_retry_1',
                'amount' => 100000,
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/payments/*' => Http::response([], 404),
        ]);

        $firstRes = $this->actingAs($this->customer)->postJson(route('checkout.create-order'), $this->checkoutPayload());
        $orderNumber = $firstRes->json('order_number');

        $this->postJson(route('checkout.payment-failed'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_rzp_retry_1',
            'error_description' => 'Bank timeout',
        ])->assertStatus(200);

        // Retrying checkout reuses the same failed order instead of creating a duplicate
        $retryCheckoutRes = $this->actingAs($this->customer)->postJson(route('checkout.create-order'), $this->checkoutPayload());
        $retryCheckoutRes->assertStatus(200)->assertJsonPath('order_number', $orderNumber);
        $this->assertSame(1, Order::count());

        // My Orders shows Retry Payment button and pay-now endpoint resumes the same Razorpay order
        $this->actingAs($this->customer)->get(route('account.orders'))
            ->assertStatus(200)
            ->assertSee('Retry Payment');

        $payNowRes = $this->actingAs($this->customer)->postJson(route('account.orders.pay-now', ['orderNumber' => $orderNumber]));
        $payNowRes->assertStatus(200)
            ->assertJsonPath('order_number', $orderNumber)
            ->assertJsonPath('razorpay_order_id', 'order_rzp_retry_1');

        // Complete payment on retry (payment API unavailable -> pending reconciliation, no 2.36% guess)
        $sig = $this->signCheckout('order_rzp_retry_1', 'pay_rzp_retry_ok');
        $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_rzp_retry_1',
            'razorpay_payment_id' => 'pay_rzp_retry_ok',
            'razorpay_signature' => $sig,
        ])->assertStatus(200)->assertJsonPath('success', true);

        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $this->assertSame('paid', $order->payment_status);

        $tx = RazorpayTransaction::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('pending', $tx->reconciliation_status);
        $this->assertSame(0.0, (float) $tx->total_deduction);

        // Subsequent pay-now on paid order is blocked
        $this->actingAs($this->customer)
            ->postJson(route('account.orders.pay-now', ['orderNumber' => $orderNumber]))
            ->assertStatus(409)
            ->assertJsonPath('already_paid', true);
    }

    public function test_duplicate_callback_and_duplicate_webhook_and_out_of_order_webhook_are_idempotent(): void
    {
        Coupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_idemp_1',
                'amount' => 90000,
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/payments/*' => Http::response([], 404),
        ]);

        $createRes = $this->actingAs($this->customer)->postJson(
            route('checkout.create-order'),
            $this->checkoutPayload(['coupon_code' => 'SAVE10'])
        );
        $orderNumber = $createRes->json('order_number');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();
        $expectedPaise = (int) round($order->grand_total * 100);

        // 1. Webhook arrives BEFORE frontend callback (browser redirect failed/delayed)
        $webhookBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_idemp_1',
                        'order_id' => 'order_rzp_idemp_1',
                        'amount' => $expectedPaise,
                        'currency' => 'INR',
                        'method' => 'card',
                        'fee' => 1800,
                        'tax' => 275,
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->postJson(route('webhooks.razorpay'), json_decode($webhookBody, true), [
            'X-Razorpay-Signature' => $this->signWebhook($webhookBody),
            'X-Razorpay-Event-Id' => 'evt_unique_100',
        ])->assertStatus(200)->assertJsonPath('status', 'ok');

        // 2. Duplicate webhook with same Event ID is ignored
        $this->postJson(route('webhooks.razorpay'), json_decode($webhookBody, true), [
            'X-Razorpay-Signature' => $this->signWebhook($webhookBody),
            'X-Razorpay-Event-Id' => 'evt_unique_100',
        ])->assertStatus(200)->assertJsonPath('status', 'duplicate_ignored');

        // 3. Frontend callback arrives twice AFTER webhook
        $sig = $this->signCheckout('order_rzp_idemp_1', 'pay_rzp_idemp_1');
        $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_rzp_idemp_1',
            'razorpay_payment_id' => 'pay_rzp_idemp_1',
            'razorpay_signature' => $sig,
        ])->assertStatus(200)->assertJsonPath('success', true);

        $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => 'order_rzp_idemp_1',
            'razorpay_payment_id' => 'pay_rzp_idemp_1',
            'razorpay_signature' => $sig,
        ])->assertStatus(200)->assertJsonPath('success', true);

        // Verify side effects happened exactly ONCE
        $this->assertSame(9, $this->product->fresh()->stock_quantity);
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        $this->assertSame(1, RazorpayTransaction::where('order_id', $order->id)->count());
        $this->assertSame(1, Coupon::where('code', 'SAVE10')->value('used_count'));
    }

    public function test_manipulated_webhook_amount_is_rejected_and_order_stays_unpaid(): void
    {
        $order = Order::create([
            'order_number' => 'ORD-TAMPER-001',
            'user_id' => $this->customer->id,
            'customer_type' => 'registered',
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'subtotal' => 1000.00,
            'taxable_amount' => 952.38,
            'cgst_amount' => 23.81,
            'sgst_amount' => 23.81,
            'total_tax' => 47.62,
            'shipping_fee' => 0.00,
            'gateway_fee' => 0.00,
            'grand_total' => 1000.00,
            'currency' => 'INR',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'razorpay_order_id' => 'order_rzp_tamper_1',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_price' => 1000.00,
            'quantity' => 1,
            'taxable_value' => 952.38,
            'gst_rate' => 5.0,
            'total_amount' => 1000.00,
        ]);

        $tamperedBody = json_encode([
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_rzp_tamper_1',
                        'order_id' => 'order_rzp_tamper_1',
                        'amount' => 100, // ₹1 instead of ₹1000
                        'currency' => 'INR',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->postJson(route('webhooks.razorpay'), json_decode($tamperedBody, true), [
            'X-Razorpay-Signature' => $this->signWebhook($tamperedBody),
            'X-Razorpay-Event-Id' => 'evt_tamper_1',
        ])->assertStatus(400)->assertJsonPath('status', 'amount_mismatch');

        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
    }

    public function test_razorpay_service_resolves_matched_credential_pair_and_detects_mode_mismatch(): void
    {
        // Partial DB config (only key_id, empty key_secret) must NOT mix with .env secret
        config(['services.razorpay.key_id' => 'rzp_test_env_id', 'services.razorpay.key_secret' => 'env_secret']);
        Setting::set('razorpay_key_id', 'rzp_test_db_only', 'payment');
        Setting::set('razorpay_key_secret', '', 'payment');

        $service = app(RazorpayService::class);
        $this->assertSame('rzp_test_env_id', $service->getKeyId());
        $this->assertSame('env_secret', $service->getKeySecret());

        // Seeded placeholder DB credentials must NOT override valid .env credentials
        Setting::set('razorpay_key_id', 'rzp_test_placeholder_key', 'payment');
        Setting::set('razorpay_key_secret', 'rzp_test_placeholder_secret', 'payment');
        $this->assertSame('rzp_test_env_id', $service->getKeyId());
        $this->assertSame('env_secret', $service->getKeySecret());

        // Mode mismatch detection (test mode with live key)
        Setting::set('razorpay_key_id', 'rzp_live_mismatch', 'payment');
        Setting::set('razorpay_key_secret', 'live_secret', 'payment');
        Setting::set('razorpay_mode', 'test', 'payment');
        config(['services.razorpay.mode' => 'test']);

        $order = Order::create([
            'order_number' => 'ORD-MISMATCH-1',
            'customer_name' => 'Test',
            'customer_email' => 'test@example.com',
            'customer_phone' => '+919876543210',
            'shipping_address' => [],
            'billing_address' => [],
            'subtotal' => 500,
            'grand_total' => 500,
            'payment_status' => 'pending',
            'order_status' => 'placed',
        ]);

        $res = $service->createOrder($order);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('mismatch', (string) ($res['error'] ?? ''));
    }

    public function test_create_order_handles_razorpay_authentication_failure_safely_and_allows_retry(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::sequence()
                ->push(['error' => ['code' => 'BAD_REQUEST_ERROR', 'description' => 'Authentication failed']], 401)
                ->push(['id' => 'order_rzp_retry_ok', 'amount' => 100000, 'currency' => 'INR'], 200),
        ]);

        // 1. First attempt fails authentication at Razorpay
        $failResp = $this->actingAs($this->customer)
            ->postJson(route('checkout.create-order'), $this->checkoutPayload());

        $failResp->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Authentication failed');

        $order = Order::where('order_number', $failResp->json('order_number'))->firstOrFail();
        $this->assertSame('failed', $order->payment_status);
        $this->assertNull($order->razorpay_order_id);
        $this->assertNull($order->invoice);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);

        // 2. Retry with same payload reuses the pending/failed order and succeeds
        $retryResp = $this->actingAs($this->customer)
            ->postJson(route('checkout.create-order'), $this->checkoutPayload());

        $retryResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('order_number', $order->order_number)
            ->assertJsonPath('razorpay_order_id', 'order_rzp_retry_ok');

        $this->assertSame(1, Order::count());
    }

    public function test_no_admin_notification_or_emails_before_payment_and_single_execution_after_verification(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_strict_1',
                'amount' => 100000,
                'currency' => 'INR',
            ], 200),
            'https://api.razorpay.com/v1/payments/*' => Http::response([
                'id' => 'pay_rzp_strict_1',
                'method' => 'upi',
                'fee' => 2360,
                'tax' => 360,
            ], 200),
        ]);

        // 1. Customer clicks Pay Now (leaves checkout / dismisses modal without paying)
        $createRes = $this->actingAs($this->customer)
            ->postJson(route('checkout.create-order'), $this->checkoutPayload())
            ->assertOk()
            ->assertJsonPath('razorpay_order_id', 'order_rzp_strict_1');

        $order = Order::where('order_number', $createRes->json('order_number'))->firstOrFail();
        $this->assertSame('pending', $order->payment_status);
        $this->assertSame(10, $this->product->fresh()->stock_quantity);
        $this->assertNull($order->invoice);
        $this->assertSame(0, AdminNotification::count());
        $this->assertSame(0, EmailLog::count());

        // 2. Payment fails -> still 0 admin notifications, 0 emails, 0 invoices, stock untouched
        $this->postJson(route('checkout.payment-failed'), [
            'order_number' => $order->order_number,
            'razorpay_order_id' => 'order_rzp_strict_1',
            'error_description' => 'Card declined',
        ])->assertOk();

        $this->assertSame('failed', $order->fresh()->payment_status);
        $this->assertSame(0, AdminNotification::count());
        $this->assertSame(0, EmailLog::count());

        // 3. Customer retries and payment succeeds + duplicate callback
        $sig = hash_hmac('sha256', 'order_rzp_strict_1|pay_rzp_strict_1', 'rzp_test_secret_abcdef');
        $verifyPayload = [
            'order_number' => $order->order_number,
            'razorpay_order_id' => 'order_rzp_strict_1',
            'razorpay_payment_id' => 'pay_rzp_strict_1',
            'razorpay_signature' => $sig,
        ];

        $this->postJson(route('checkout.verify-payment'), $verifyPayload)->assertOk();
        $this->postJson(route('checkout.verify-payment'), $verifyPayload)->assertOk();

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame(9, $this->product->fresh()->stock_quantity);
        $this->assertNotNull($order->invoice);
        $this->assertSame(1, AdminNotification::where('subject_id', $order->id)->count());
        $this->assertSame(1, EmailLog::where('email_type', 'order_new_admin')->count());
        $this->assertSame(1, EmailLog::where('email_type', 'invoice')->count());

        // 4. Admin updates order status -> no new admin notification or new-order email
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.orders.status', $order), ['order_status' => 'shipped'])
            ->assertRedirect();

        $this->assertSame(1, AdminNotification::where('subject_id', $order->id)->count());
        $this->assertSame(1, EmailLog::where('email_type', 'order_new_admin')->count());
    }
}
