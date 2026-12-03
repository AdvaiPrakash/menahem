<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\EmailLog;
use App\Models\Inquiry;
use App\Models\InquiryReply;
use App\Models\User;
use App\Services\EmailQuotaService;
use App\Services\InquiryReplyService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Symfony\Component\Mailer\SentMessage as SymfonySentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class InquiryReplyQuotaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function createInquiry(): Inquiry
    {
        return Inquiry::create([
            'name' => 'Enquiry Customer',
            'email' => 'enquiry@example.com',
            'phone' => '9876543210',
            'subject' => 'Custom Curtains',
            'message' => 'Need custom curtain quote.',
            'status' => 'new',
        ]);
    }

    protected function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
        ]);
    }

    protected function configureLiveSmtpEnv(): void
    {
        config()->set('mail.default', 'smtp');
        config()->set('mail.mailers.smtp.host', 'smtp.hostinger.com');
        config()->set('mail.mailers.smtp.port', 465);
        config()->set('mail.mailers.smtp.username', 'info@menahem.co.in');
        config()->set('mail.mailers.smtp.password', 'TestSmtpSecret123');
    }

    public function test_enquiry_reply_consumes_quota_and_updates_inquiry_and_email_log(): void
    {
        $this->configureLiveSmtpEnv();

        $rawEmail = (new Email)
            ->from('info@menahem.co.in')
            ->to('enquiry@example.com')
            ->subject('Re: Custom Curtains')
            ->text('Hello');
        $rawEmail->getHeaders()->addIdHeader('Message-ID', 'reply-123@menahem.co.in');

        $symfonySent = Mockery::mock(SymfonySentMessage::class);
        $symfonySent->shouldReceive('getOriginalMessage')->andReturn($rawEmail);
        $symfonySent->shouldReceive('getMessageId')->andReturn('reply-123@menahem.co.in');

        $sentMessage = new SentMessage($symfonySent);

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')->once()->andReturn($sentMessage);

        $mailer = Mockery::mock();
        $mailer->shouldReceive('to')->with('enquiry@example.com', 'Enquiry Customer')->once()->andReturn($pendingMail);

        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->once()->andReturn($mailer);

        $inquiry = $this->createInquiry();
        $admin = $this->createAdmin();

        $result = app(InquiryReplyService::class)->sendReply(
            inquiry: $inquiry,
            sender: $admin,
            replyMessage: 'We can craft custom linen curtains for your living room.',
        );

        $this->assertTrue($result['success']);
        $this->assertSame('accepted', $result['reply']->status);
        $this->assertSame('replied', $inquiry->fresh()->status);

        $emailLog = EmailLog::where('idempotency_key', "inquiry_reply:{$result['reply']->id}")->first();
        $this->assertNotNull($emailLog);
        $this->assertSame(EmailLog::STATUS_ACCEPTED, $emailLog->status);
        $this->assertSame(1, app(EmailQuotaService::class)->getUsageSummary()['transactional_used']);
    }

    public function test_quota_exhaustion_prevents_enquiry_reply_transmission(): void
    {
        $this->configureLiveSmtpEnv();

        for ($i = 1; $i <= 75; $i++) {
            EmailLog::create([
                'email_type' => 'order_status',
                'recipient_email' => "tx{$i}@example.com",
                'subject' => "Status {$i}",
                'status' => EmailLog::STATUS_ACCEPTED,
                'sent_at' => Carbon::now()->subMinutes(10),
            ]);
        }

        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->never();

        $inquiry = $this->createInquiry();
        $admin = $this->createAdmin();

        $result = app(InquiryReplyService::class)->sendReply(
            inquiry: $inquiry,
            sender: $admin,
            replyMessage: 'Quota blocked reply.',
        );

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('quota', strtolower((string) $result['error']));
        $this->assertSame('failed', $result['reply']->status);
        $this->assertSame('failed', $inquiry->fresh()->status);

        $emailLog = EmailLog::where('idempotency_key', "inquiry_reply:{$result['reply']->id}")->first();
        $this->assertNotNull($emailLog);
        $this->assertSame(EmailLog::STATUS_FAILED, $emailLog->status);
    }

    public function test_retry_consumes_quota_once_and_duplicate_retry_cannot_send_twice(): void
    {
        $this->configureLiveSmtpEnv();

        $inquiry = $this->createInquiry();
        $admin = $this->createAdmin();

        $reply = InquiryReply::create([
            'inquiry_id' => $inquiry->id,
            'user_id' => $admin->id,
            'sender_name' => $admin->name,
            'sender_email' => 'info@menahem.co.in',
            'recipient_email' => $inquiry->email,
            'subject' => 'Re: Custom Curtains',
            'message' => 'Retry test message.',
            'status' => 'failed',
            'error_message' => 'Temporary failure',
        ]);

        EmailLog::create([
            'idempotency_key' => "inquiry_reply:{$reply->id}",
            'email_type' => 'inquiry_reply',
            'emailable_type' => InquiryReply::class,
            'emailable_id' => $reply->id,
            'recipient_email' => $inquiry->email,
            'subject' => $reply->subject,
            'status' => EmailLog::STATUS_FAILED,
        ]);

        $symfonySent = Mockery::mock(SymfonySentMessage::class);
        $symfonySent->shouldReceive('getOriginalMessage')->andReturn(new Email);
        $symfonySent->shouldReceive('getMessageId')->andReturn('retry-ok@menahem.co.in');

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')->once()->andReturn(new SentMessage($symfonySent));

        $mailer = Mockery::mock();
        $mailer->shouldReceive('to')->once()->andReturn($pendingMail);

        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->once()->andReturn($mailer);

        $service = app(InquiryReplyService::class);

        $firstRetry = $service->retryReply($inquiry, $reply->fresh());
        $this->assertTrue($firstRetry['success']);
        $this->assertFalse($firstRetry['duplicate']);
        $this->assertSame('accepted', $firstRetry['reply']->status);
        $this->assertSame(1, app(EmailQuotaService::class)->getUsageSummary()['transactional_used']);

        // Second retry must not transmit again (Mail::mailer('smtp')->send() was asserted ->once())
        $secondRetry = $service->retryReply($inquiry, $reply->fresh());
        $this->assertTrue($secondRetry['success']);
        $this->assertTrue($secondRetry['duplicate']);
        $this->assertSame(1, app(EmailQuotaService::class)->getUsageSummary()['transactional_used']);
    }

    public function test_uncertain_smtp_outcome_on_enquiry_reply_blocks_blind_retry(): void
    {
        $this->configureLiveSmtpEnv();

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')->once()->andThrow(
            new \RuntimeException('Connection to smtp.hostinger.com timed out after DATA')
        );

        $mailer = Mockery::mock();
        $mailer->shouldReceive('to')->once()->andReturn($pendingMail);

        Mail::shouldReceive('getFacadeRoot')->andReturn(new \stdClass);
        Mail::shouldReceive('mailer')->with('smtp')->once()->andReturn($mailer);

        $inquiry = $this->createInquiry();
        $admin = $this->createAdmin();
        $service = app(InquiryReplyService::class);

        $result = $service->sendReply(
            inquiry: $inquiry,
            sender: $admin,
            replyMessage: 'Uncertain test.',
        );

        $this->assertFalse($result['success']);
        $this->assertSame('failed', $result['reply']->status);

        $emailLog = EmailLog::where('idempotency_key', "inquiry_reply:{$result['reply']->id}")->first();
        $this->assertSame(EmailLog::STATUS_UNCERTAIN, $emailLog->status);

        // Calling retryReply() must refuse to blindly resend an uncertain SMTP attempt
        $retryResult = $service->retryReply($inquiry, $result['reply']);
        $this->assertFalse($retryResult['success']);
        $this->assertStringContainsString('uncertain', strtolower((string) $retryResult['error']));
    }
}
