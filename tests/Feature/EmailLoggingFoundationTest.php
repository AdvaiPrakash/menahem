<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Models\Order;
use App\Services\EmailErrorSanitizer;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailLoggingFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_logs_table_has_expected_columns_and_unique_idempotency_key(): void
    {
        $this->assertTrue(Schema::hasTable('email_logs'));
        $this->assertTrue(Schema::hasColumns('email_logs', [
            'id',
            'idempotency_key',
            'email_type',
            'emailable_type',
            'emailable_id',
            'mailable_class',
            'payload',
            'recipient_email',
            'recipient_name',
            'subject',
            'status',
            'attempts',
            'smtp_message_id',
            'error_message',
            'scheduled_for',
            'last_attempted_at',
            'sent_at',
        ]));

        EmailLog::create([
            'idempotency_key' => 'invoice_order:100',
            'email_type' => 'invoice',
            'recipient_email' => 'customer@example.com',
            'subject' => 'Invoice #100',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $this->expectException(QueryException::class);

        EmailLog::create([
            'idempotency_key' => 'invoice_order:100',
            'email_type' => 'invoice',
            'recipient_email' => 'customer@example.com',
            'subject' => 'Invoice #100 Duplicate',
            'status' => EmailLog::STATUS_PENDING,
        ]);
    }

    public function test_email_log_status_labels_and_emailable_relation(): void
    {
        $order = Order::create([
            'order_number' => 'ORD-EMAIL-001',
            'customer_name' => 'Test Customer',
            'customer_email' => 'test@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Kochi', 'state' => 'Kerala'],
            'subtotal' => 1000,
            'grand_total' => 1000,
            'currency' => 'INR',
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        $log = EmailLog::create([
            'idempotency_key' => 'order_status:'.$order->id.':confirmed',
            'email_type' => 'order_status',
            'emailable_type' => Order::class,
            'emailable_id' => $order->id,
            'payload' => ['previous_status' => 'placed'],
            'recipient_email' => 'test@example.com',
            'subject' => 'Order Confirmed',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => now(),
        ]);

        $this->assertSame('SMTP Accepted', $log->statusLabel());
        $this->assertTrue($log->isAccepted());
        $this->assertFalse($log->isRetryable());
        $this->assertTrue($log->emailable->is($order));
        $this->assertSame(['previous_status' => 'placed'], $log->payload);

        $uncertain = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'test@example.com',
            'subject' => 'Uncertain Invoice',
            'status' => EmailLog::STATUS_UNCERTAIN,
        ]);

        $this->assertSame('Uncertain (Needs Review)', $uncertain->statusLabel());
        $this->assertFalse($uncertain->isRetryable());
        $this->assertTrue($uncertain->isRetryable(allowUncertain: true));
    }

    public function test_email_error_sanitizer_redacts_credentials_and_classifies_exceptions(): void
    {
        config()->set('mail.mailers.smtp.password', 'SuperSecretSmtpPass123!');
        config()->set('mail.mailers.smtp.username', 'info@menahem.co.in');

        $sanitizer = new EmailErrorSanitizer;

        $sanitized = $sanitizer->sanitize(
            'Failed AUTH LOGIN c2VjcmV0dG9rZW4= with password=SuperSecretSmtpPass123! for info@menahem.co.in'
        );

        $this->assertStringNotContainsString('SuperSecretSmtpPass123!', $sanitized);
        $this->assertStringNotContainsString('c2VjcmV0dG9rZW4=', $sanitized);
        $this->assertStringContainsString('[REDACTED]', $sanitized);

        $this->assertSame(
            EmailErrorSanitizer::CATEGORY_PERMANENT,
            $sanitizer->classifyException(new \RuntimeException('535 5.7.8 Authentication failed'))
        );
        $this->assertSame(
            EmailErrorSanitizer::CATEGORY_PERMANENT,
            $sanitizer->classifyException(new \RuntimeException('550 User unknown in local recipient table'))
        );
        $this->assertSame(
            EmailErrorSanitizer::CATEGORY_QUOTA,
            $sanitizer->classifyException(new \RuntimeException('421 4.7.0 Too many messages sent, daily limit exceeded'))
        );
        $this->assertSame(
            EmailErrorSanitizer::CATEGORY_UNCERTAIN,
            $sanitizer->classifyException(new \RuntimeException('Connection to smtp.hostinger.com timed out after DATA'))
        );
        $this->assertSame(
            EmailErrorSanitizer::CATEGORY_TRANSIENT,
            $sanitizer->classifyException(new \RuntimeException('Unable to connect to tcp://smtp.hostinger.com:465 (Connection refused)'))
        );
    }
}
