<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\NewOrderNotificationMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MultiAdminEmailAndMobileUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_configured_admin_recipients_receive_new_order_notification_once(): void
    {
        Mail::fake();
        Storage::fake('public');

        Setting::set('order_notification_emails', 'info@menahem.co, orders@menahem.co; invalid-email, ops@menahem.co, info@menahem.co', 'payment');

        $product = Product::create([
            'name' => 'Handcrafted Brass Lamp',
            'slug' => 'handcrafted-brass-lamp',
            'sku' => 'MNH-LAMP-01',
            'hsn_code' => '9405',
            'category' => 'Lighting',
            'category_slug' => 'lighting',
            'price' => '₹1,200',
            'numeric_price' => 1200,
            'gst_rate' => 12.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $response = $this->postJson(route('checkout.create-order'), [
            'items' => [
                ['id' => $product->id, 'name' => $product->name, 'price' => 1200, 'quantity' => 1],
            ],
            'customer_name' => 'Meera Menon',
            'customer_email' => 'meera@example.com',
            'customer_phone' => '+919847011223',
            'shipping_address_line1' => '45 Marine Drive',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682031',
        ]);

        $response->assertOk();
        $orderNumber = (string) $response->json('order_number');
        $razorpayOrderId = (string) $response->json('razorpay_order_id');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // No admin notification email before payment verification
        Mail::assertNothingSent();

        // Verify simulated payment -> admin notification sent once per configured recipient
        $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => $razorpayOrderId,
            'razorpay_payment_id' => 'pay_sim_multi_123',
            'razorpay_signature' => 'simulated_valid_signature',
        ])->assertOk()->assertJson(['success' => true]);

        Mail::assertSent(NewOrderNotificationMail::class, 3);

        foreach (['info@menahem.co', 'orders@menahem.co', 'ops@menahem.co'] as $recipient) {
            Mail::assertSent(NewOrderNotificationMail::class, function (NewOrderNotificationMail $mail) use ($recipient, $order): bool {
                return $mail->hasTo($recipient) && $mail->order->id === $order->id;
            });
        }
    }

    public function test_accounts_cancel_sends_cancellation_email_to_customer(): void
    {
        Mail::fake();
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $product = Product::create([
            'name' => 'Teak Serving Tray',
            'slug' => 'teak-serving-tray',
            'sku' => 'MNH-TRAY-01',
            'hsn_code' => '4419',
            'category' => 'Serveware',
            'category_slug' => 'serveware',
            'price' => '₹800',
            'numeric_price' => 800,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'walk_in',
            'customer_name' => 'Rohan Varma',
            'customer_email' => 'rohan@example.com',
            'customer_phone' => '+919820011223',
            'payment_method' => 'UPI',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 800],
            ],
        ])->assertSessionHasNoErrors();

        $order = Order::latest('id')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.accounts.cancel', $order), ['cancellation_reason' => 'Returned at counter'])
            ->assertRedirect();

        Mail::assertSent(OrderStatusUpdatedMail::class, function (OrderStatusUpdatedMail $mail) use ($order): bool {
            return $mail->hasTo('rohan@example.com')
                && $mail->order->id === $order->id
                && $mail->order->order_status === 'cancelled';
        });
    }

    public function test_admin_order_show_retains_download_invoice_and_removes_unnecessary_actions(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $product = Product::create([
            'name' => 'Linen Table Cloth',
            'slug' => 'linen-table-cloth',
            'sku' => 'MNH-CLOTH-01',
            'hsn_code' => '6302',
            'category' => 'Table Linen',
            'category_slug' => 'table-linen',
            'price' => '₹1,500',
            'numeric_price' => 1500,
            'gst_rate' => 5.00,
            'stock_quantity' => 5,
            'in_stock' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'walk_in',
            'customer_name' => 'Neha Kapoor',
            'customer_phone' => '+919820099887',
            'payment_method' => 'Cash',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1500],
            ],
        ])->assertSessionHasNoErrors();

        $order = Order::with('invoice')->latest('id')->firstOrFail();
        $this->assertNotNull($order->invoice?->pdf_token);

        $response = $this->actingAs($admin)->get(route('admin.orders.show', $order));
        $response->assertOk();
        $response->assertSee('Download Invoice (PDF)');
        $response->assertSee('admin-notification-bell-btn');
        $response->assertSee('admin-voice-toggle-btn');
        $response->assertDontSee('Share on WhatsApp');
        $response->assertDontSee('Print Bill');
        $response->assertDontSee('Back to Orders');
    }

    public function test_mobile_responsive_classes_present_on_cart_drawer_and_wishlist(): void
    {
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertSee('max-w-[calc(100vw-1rem)] sm:max-w-md', false);
        $home->assertSee('overflow-x-hidden', false);
        $home->assertSee('w-[56px] h-[56px] sm:w-[72px] sm:h-[72px]', false);

        $wishlist = $this->get(route('wishlist.index'));
        $wishlist->assertOk();
        $wishlist->assertSee('overflow-x-hidden', false);
        $wishlist->assertSee('pt-24 sm:pt-28', false);
    }

    public function test_pay_now_verify_payment_sends_customer_confirmation_with_pdf_and_status_updates_send_emails(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $product = Product::create([
            'name' => 'Malabar Cotton Throw',
            'slug' => 'malabar-cotton-throw',
            'sku' => 'MNH-THROW-01',
            'hsn_code' => '6304',
            'category' => 'Throws',
            'category_slug' => 'throws',
            'price' => '₹900',
            'numeric_price' => 900,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        // Use Laravel's array mailer (configured in phpunit.xml) to inspect both Mailable and Mail::send() messages
        $transport = app('mailer')->getSymfonyTransport();
        $transport->flush();

        $createRes = $this->postJson(route('checkout.create-order'), [
            'items' => [
                ['id' => $product->id, 'name' => $product->name, 'price' => 900, 'quantity' => 1],
            ],
            'customer_name' => 'Ananya Krishnan',
            'customer_email' => 'ananya@example.com',
            'customer_phone' => '+919847055667',
            'shipping_address_line1' => '18 Panampilly Nagar',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_pin_code' => '682036',
        ])->assertOk();

        $orderNumber = (string) $createRes->json('order_number');
        $razorpayOrderId = (string) $createRes->json('razorpay_order_id');
        $order = Order::where('order_number', $orderNumber)->firstOrFail();

        // 1. No admin notification email sent before payment verification
        $this->assertCount(0, $transport->messages());

        // 2. Customer completes simulated payment -> admin notification + customer confirmation with PDF invoice email sent
        $this->postJson(route('checkout.verify-payment'), [
            'order_number' => $orderNumber,
            'razorpay_order_id' => $razorpayOrderId,
            'razorpay_payment_id' => 'pay_sim_test123',
            'razorpay_signature' => 'simulated_valid_signature',
        ])->assertOk()->assertJson(['success' => true]);

        $sentAfterVerify = $transport->messages();
        $this->assertCount(2, $sentAfterVerify);
        $recipients = collect($sentAfterVerify)
            ->map(fn ($msg) => $msg->getOriginalMessage()->getTo()[0]->getAddress())
            ->all();
        $this->assertContains('ananya@example.com', $recipients);
        $this->assertContains('info@menahem.co.in', $recipients);
        $customerEmail = collect($sentAfterVerify)
            ->map(fn ($msg) => $msg->getOriginalMessage())
            ->first(fn ($msg) => $msg->getTo()[0]->getAddress() === 'ananya@example.com');
        $this->assertSame('info@menahem.co.in', $customerEmail->getFrom()[0]->getAddress());
        $this->assertStringContainsString('Order Confirmed & Tax Invoice', (string) $customerEmail->getSubject());
        $attachments = $customerEmail->getAttachments();
        $this->assertCount(1, $attachments);
        $this->assertStringEndsWith('.pdf', (string) $attachments[0]->getFilename());

        // 3. Admin updates order status through lifecycle -> customer receives email for each transition
        foreach (['processing', 'shipped', 'delivered'] as $nextStatus) {
            $transport->flush();

            $this->actingAs($admin)->patch(route('admin.orders.status', $order), [
                'order_status' => $nextStatus,
                'payment_status' => 'paid',
                'notes' => "Updated to {$nextStatus}",
            ])->assertRedirect();

            $sentStatus = $transport->messages();
            $this->assertCount(1, $sentStatus, "Expected status update email for {$nextStatus}");
            $statusMessage = $sentStatus[0]->getOriginalMessage();
            $this->assertSame('ananya@example.com', $statusMessage->getTo()[0]->getAddress());
            $this->assertStringContainsString(ucfirst($nextStatus), (string) $statusMessage->getSubject());
        }
    }
}
