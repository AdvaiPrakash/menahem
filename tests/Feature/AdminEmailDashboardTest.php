<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Jobs\SendTrackedEmailJob;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminEmailDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function createAdminUser(UserRole $role = UserRole::Admin): User
    {
        return User::factory()->create([
            'role' => $role,
        ]);
    }

    public function test_guest_and_customer_cannot_access_email_delivery_dashboard(): void
    {
        $this->get(route('admin.email-logs.index'))
            ->assertRedirect(route('admin.login'));

        $customer = User::factory()->create([
            'role' => UserRole::Customer,
        ]);

        $this->actingAs($customer, 'admin')
            ->get(route('admin.email-logs.index'))
            ->assertForbidden();
    }

    public function test_admin_dashboard_displays_statuses_quota_and_never_exposes_smtp_password(): void
    {
        config()->set('mail.mailers.smtp.password', 'TopSecretHostingerPass!');

        $admin = $this->createAdminUser();

        $order = Order::create([
            'order_number' => 'ORD-DASH-001',
            'customer_name' => 'Dashboard Customer',
            'customer_email' => 'dash@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Kochi', 'state' => 'Kerala'],
            'subtotal' => 2000,
            'grand_total' => 2000,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        EmailLog::create([
            'email_type' => 'invoice',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'recipient_email' => 'dash@example.com',
            'subject' => 'Invoice #INV-DASH-001',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now()->subMinutes(10),
        ]);

        EmailLog::create([
            'email_type' => 'customer_otp',
            'recipient_email' => 'otp@example.com',
            'subject' => '123456 is your verification code',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now()->subMinutes(5),
        ]);

        EmailLog::create([
            'email_type' => 'order_status',
            'recipient_email' => 'pending@example.com',
            'subject' => 'Order Shipped',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        EmailLog::create([
            'email_type' => 'order_status',
            'recipient_email' => 'failed@example.com',
            'subject' => 'Order Cancelled',
            'status' => EmailLog::STATUS_FAILED,
            'error_message' => '550 Recipient address rejected',
        ]);

        EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'uncertain@example.com',
            'subject' => 'Uncertain Invoice',
            'status' => EmailLog::STATUS_UNCERTAIN,
            'error_message' => 'Connection timed out after DATA',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.email-logs.index'));

        $response->assertOk()
            ->assertSee('Hostinger 24-Hour Outgoing Quota')
            ->assertSee('2 / 75')
            ->assertSee('1 / 15')
            ->assertSee('SMTP Accepted')
            ->assertSee('Pending')
            ->assertSee('Failed')
            ->assertSee('Uncertain')
            ->assertSee('ORD-DASH-001')
            ->assertSee('550 Recipient address rejected')
            ->assertDontSee('TopSecretHostingerPass!');
    }

    public function test_dashboard_filters_by_status_email_type_and_date(): void
    {
        $admin = $this->createAdminUser(UserRole::Editor);

        $todayLog = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'today-invoice@example.com',
            'subject' => 'Today Invoice',
            'status' => EmailLog::STATUS_FAILED,
        ]);

        $oldLog = EmailLog::create([
            'email_type' => 'order_status',
            'recipient_email' => 'old-status@example.com',
            'subject' => 'Old Status',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now()->subDays(5),
        ]);
        $oldLog->created_at = Carbon::now()->subDays(5);
        $oldLog->save();

        $today = Carbon::now()->toDateString();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.email-logs.index', [
                'status' => 'failed',
                'email_type' => 'invoice',
                'date_from' => $today,
                'date_to' => $today,
            ]))
            ->assertOk()
            ->assertSee('today-invoice@example.com')
            ->assertDontSee('old-status@example.com');
    }

    public function test_manual_retry_endpoint_enforces_status_and_uncertain_confirmation_guards(): void
    {
        Queue::fake();
        $admin = $this->createAdminUser();

        $failed = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'failed@example.com',
            'subject' => 'Failed Invoice',
            'status' => EmailLog::STATUS_FAILED,
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.email-logs.retry', $failed))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(EmailLog::STATUS_PENDING, $failed->fresh()->status);

        $accepted = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'accepted@example.com',
            'subject' => 'Accepted Invoice',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.email-logs.retry', $accepted))
            ->assertRedirect()
            ->assertSessionHas('error');

        $uncertain = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'uncertain@example.com',
            'subject' => 'Uncertain Invoice',
            'status' => EmailLog::STATUS_UNCERTAIN,
        ]);

        // Blocked without explicit confirmation
        $this->actingAs($admin, 'admin')
            ->post(route('admin.email-logs.retry', $uncertain))
            ->assertRedirect()
            ->assertSessionHas('error');

        // Allowed with explicit confirmation
        $this->actingAs($admin, 'admin')
            ->post(route('admin.email-logs.retry', $uncertain), ['confirm_uncertain' => '1'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(EmailLog::STATUS_PENDING, $uncertain->fresh()->status);
        Queue::assertPushed(SendTrackedEmailJob::class, 2);
    }

    public function test_admin_order_show_displays_email_delivery_history(): void
    {
        $admin = $this->createAdminUser();

        $order = Order::create([
            'order_number' => 'ORD-HIST-001',
            'customer_name' => 'History Customer',
            'customer_email' => 'history@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Kochi', 'state' => 'Kerala'],
            'subtotal' => 1200,
            'grand_total' => 1200,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'order_status' => 'shipped',
        ]);

        EmailLog::create([
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'recipient_email' => 'history@example.com',
            'subject' => "Order #{$order->order_number} Status: Shipped",
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Email Delivery History')
            ->assertSee("Order #{$order->order_number} Status: Shipped")
            ->assertSee('SMTP Accepted');
    }
}
