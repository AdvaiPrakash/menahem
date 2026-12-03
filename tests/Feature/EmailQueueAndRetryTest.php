<?php

namespace Tests\Feature;

use App\Jobs\SendTrackedEmailJob;
use App\Models\EmailLog;
use App\Models\Order;
use App\Services\EmailDispatchService;
use App\Services\EmailQuotaService;
use App\Services\InquiryReplyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class EmailQueueAndRetryTest extends TestCase
{
    use RefreshDatabase;

    protected function createSampleOrder(): Order
    {
        return Order::create([
            'order_number' => 'ORD-Q-'.uniqid(),
            'customer_name' => 'Queue Customer',
            'customer_email' => 'queue@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Kochi', 'state' => 'Kerala'],
            'subtotal' => 1500,
            'grand_total' => 1500,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'order_status' => 'shipped',
        ]);
    }

    public function test_enqueue_creates_email_log_and_database_job_consistently_and_deduplicates(): void
    {
        config()->set('queue.default', 'database');

        $order = $this->createSampleOrder();
        $dispatch = app(EmailDispatchService::class);

        $first = $dispatch->enqueue([
            'idempotency_key' => "order_status:{$order->id}:shipped",
            'email_type' => 'order_status',
            'emailable' => $order,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'recipient_name' => 'Queue Customer',
            'subject' => "Order #{$order->order_number} Shipped",
        ]);

        $second = $dispatch->enqueue([
            'idempotency_key' => "order_status:{$order->id}:shipped",
            'email_type' => 'order_status',
            'emailable' => $order,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'recipient_name' => 'Queue Customer',
            'subject' => "Order #{$order->order_number} Shipped",
        ]);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, EmailLog::count());
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_enqueue_inside_rolled_back_transaction_does_not_leave_orphaned_job_or_log(): void
    {
        config()->set('queue.default', 'database');

        $order = $this->createSampleOrder();
        $dispatch = app(EmailDispatchService::class);

        try {
            DB::transaction(function () use ($dispatch, $order): void {
                $dispatch->enqueue([
                    'idempotency_key' => "order_status:{$order->id}:rolledback",
                    'email_type' => 'order_status',
                    'emailable' => $order,
                    'recipient_email' => 'queue@example.com',
                    'subject' => 'Rolled Back',
                ]);

                throw new \RuntimeException('Simulated outer transaction failure');
            });
        } catch (\RuntimeException) {
            // Expected rollback
        }

        $this->assertSame(0, EmailLog::count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_queued_job_delivers_with_mail_fake_and_marks_smtp_accepted(): void
    {
        Mail::fake();

        $order = $this->createSampleOrder();
        $emailLog = EmailLog::create([
            'idempotency_key' => "order_status:{$order->id}:shipped",
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'recipient_name' => 'Queue Customer',
            'subject' => "Order #{$order->order_number} Shipped",
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $job = new SendTrackedEmailJob($emailLog->id);
        $job->handle(app(EmailDispatchService::class));

        $emailLog->refresh();
        $this->assertSame(EmailLog::STATUS_ACCEPTED, $emailLog->status);
        $this->assertNotNull($emailLog->sent_at);
    }

    public function test_transient_4xx_error_keeps_pending_and_sanitizes_password_for_exponential_backoff(): void
    {
        config()->set('mail.mailers.smtp.password', 'SecretSmtpPass999');
        config()->set('mail.default', 'smtp');

        $this->mockSmtpHealthReady();
        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->andThrow(
            new \RuntimeException('451 Temporary local problem with password=SecretSmtpPass999')
        );

        $order = $this->createSampleOrder();
        $emailLog = EmailLog::create([
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'subject' => 'Status Update',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $result = app(EmailDispatchService::class)->processQueuedEmail($emailLog);

        $this->assertSame('retry', $result['outcome']);
        $emailLog->refresh();
        $this->assertSame(EmailLog::STATUS_PENDING, $emailLog->status);
        $this->assertStringNotContainsString('SecretSmtpPass999', (string) $emailLog->error_message);
        $this->assertStringContainsString('[REDACTED]', (string) $emailLog->error_message);

        $job = new SendTrackedEmailJob($emailLog->id);
        $this->assertSame([60, 300, 900, 1800, 3600], $job->backoff());
    }

    public function test_permanent_5xx_or_auth_error_fails_immediately_without_retries(): void
    {
        config()->set('mail.mailers.smtp.password', 'SecretSmtpPass999');
        config()->set('mail.default', 'smtp');

        $this->mockSmtpHealthReady();
        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->andThrow(
            new \RuntimeException('535 5.7.8 Authentication failed for SecretSmtpPass999')
        );

        $order = $this->createSampleOrder();
        $emailLog = EmailLog::create([
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'subject' => 'Status Update',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $result = app(EmailDispatchService::class)->processQueuedEmail($emailLog);

        $this->assertSame('fail_permanently', $result['outcome']);
        $emailLog->refresh();
        $this->assertSame(EmailLog::STATUS_FAILED, $emailLog->status);
        $this->assertStringNotContainsString('SecretSmtpPass999', (string) $emailLog->error_message);
    }

    public function test_quota_error_defers_email_and_activates_external_cooldown(): void
    {
        config()->set('mail.default', 'smtp');

        $this->mockSmtpHealthReady();
        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->andThrow(
            new \RuntimeException('421 4.7.0 Daily sending limit exceeded')
        );

        $order = $this->createSampleOrder();
        $emailLog = EmailLog::create([
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'subject' => 'Status Update',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $result = app(EmailDispatchService::class)->processQueuedEmail($emailLog);

        $this->assertSame('defer', $result['outcome']);
        $this->assertGreaterThanOrEqual(60, $result['delay_seconds']);
        $emailLog->refresh();
        $this->assertSame(EmailLog::STATUS_PENDING, $emailLog->status);
        $this->assertNotNull($emailLog->scheduled_for);
        $this->assertNotNull(app(EmailQuotaService::class)->getExternalQuotaCooldownUntil());
    }

    public function test_uncertain_post_data_timeout_never_auto_retries(): void
    {
        config()->set('mail.default', 'smtp');

        $this->mockSmtpHealthReady();
        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->andThrow(
            new \RuntimeException('Connection to smtp.hostinger.com timed out after DATA')
        );

        $order = $this->createSampleOrder();
        $emailLog = EmailLog::create([
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'payload' => ['previous_status' => 'confirmed'],
            'recipient_email' => 'queue@example.com',
            'subject' => 'Status Update',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        // Run through SendTrackedEmailJob::handle — must NOT throw or release
        $job = new SendTrackedEmailJob($emailLog->id);
        $job->handle(app(EmailDispatchService::class));

        $emailLog->refresh();
        $this->assertSame(EmailLog::STATUS_UNCERTAIN, $emailLog->status);
        $this->assertSame(1, $emailLog->attempts);
    }

    public function test_manual_retry_blocks_accepted_pending_sending_and_unconfirmed_uncertain(): void
    {
        Queue::fake();
        $dispatch = app(EmailDispatchService::class);

        $accepted = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'a@example.com',
            'subject' => 'Accepted',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now(),
        ]);
        $this->assertFalse($dispatch->retryEmailLog($accepted)['success']);

        $sending = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'b@example.com',
            'subject' => 'Sending',
            'status' => EmailLog::STATUS_SENDING,
        ]);
        $this->assertFalse($dispatch->retryEmailLog($sending)['success']);

        $pending = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'c@example.com',
            'subject' => 'Pending',
            'status' => EmailLog::STATUS_PENDING,
        ]);
        $this->assertFalse($dispatch->retryEmailLog($pending)['success']);

        $uncertain = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'd@example.com',
            'subject' => 'Uncertain',
            'status' => EmailLog::STATUS_UNCERTAIN,
        ]);
        $this->assertFalse($dispatch->retryEmailLog($uncertain, confirmUncertain: false)['success']);
        $this->assertTrue($dispatch->retryEmailLog($uncertain, confirmUncertain: true)['success']);

        $failed = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'e@example.com',
            'subject' => 'Failed',
            'status' => EmailLog::STATUS_FAILED,
        ]);
        $this->assertTrue($dispatch->retryEmailLog($failed)['success']);
        $this->assertSame(EmailLog::STATUS_PENDING, $failed->fresh()->status);

        Queue::assertPushed(SendTrackedEmailJob::class, 2);
    }

    public function test_process_email_queue_command_recovers_stale_sending_and_exits_cleanly(): void
    {
        $stale = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'stale@example.com',
            'subject' => 'Stale',
            'status' => EmailLog::STATUS_SENDING,
            'last_attempted_at' => Carbon::now()->subMinutes(10),
        ]);

        $this->artisan('emails:process-queue')->assertSuccessful();

        $this->assertSame(EmailLog::STATUS_UNCERTAIN, $stale->fresh()->status);
    }

    public function test_orphaned_pending_email_recovery_requeues_only_missing_pending_jobs(): void
    {
        config()->set('queue.default', 'database');
        Queue::fake();

        $orphan = EmailLog::create([
            'email_type' => 'order_status',
            'recipient_email' => 'orphan@example.com',
            'subject' => 'Orphaned Status',
            'status' => EmailLog::STATUS_PENDING,
        ]);
        DB::table('email_logs')->where('id', $orphan->id)->update([
            'updated_at' => Carbon::now()->subMinutes(5),
        ]);

        $alreadyAccepted = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'accepted@example.com',
            'subject' => 'Already Accepted',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now()->subMinutes(10),
        ]);
        DB::table('email_logs')->where('id', $alreadyAccepted->id)->update([
            'updated_at' => Carbon::now()->subMinutes(10),
        ]);

        $recovered = app(EmailDispatchService::class)->recoverOrphanedPendingEmails(minAgeMinutes: 2);

        $this->assertSame(1, $recovered);
        Queue::assertPushed(SendTrackedEmailJob::class, 1);
        Queue::assertPushed(SendTrackedEmailJob::class, fn (SendTrackedEmailJob $job): bool => $job->emailLogId === $orphan->id);
    }

    public function test_process_email_queue_skips_when_overlap_lock_is_held(): void
    {
        $lock = Cache::lock('emails_process_queue_runner', 55);
        $this->assertTrue($lock->get());

        try {
            $this->artisan('emails:process-queue')
                ->expectsOutput('Email queue runner is already active; skipping.')
                ->assertSuccessful();
        } finally {
            $lock->release();
        }
    }

    protected function mockSmtpHealthReady(): void
    {
        $mock = Mockery::mock(InquiryReplyService::class);
        $mock->shouldReceive('getSmtpHealth')->andReturn([
            'ready' => true,
            'default_mailer' => 'smtp',
            'host' => 'smtp.hostinger.com',
            'port' => 465,
            'username' => 'info@menahem.co.in',
            'password_set' => true,
            'issues' => [],
        ]);
        $this->app->instance(InquiryReplyService::class, $mock);
    }
}
