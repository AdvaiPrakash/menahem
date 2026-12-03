<?php

namespace App\Services;

use App\Jobs\SendTrackedEmailJob;
use App\Mail\InquiryReplyMail;
use App\Mail\NewInquiryNotificationMail;
use App\Mail\NewOrderNotificationMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\EmailLog;
use App\Models\Inquiry;
use App\Models\InquiryReply;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

class EmailDispatchService
{
    public function __construct(
        protected EmailQuotaService $quotaService,
        protected EmailErrorSanitizer $sanitizer,
        protected InquiryReplyService $inquiryReplyService,
    ) {}

    /**
     * Atomically create an EmailLog record and enqueue SendTrackedEmailJob after commit.
     *
     * @param  array{
     *     idempotency_key?: ?string,
     *     email_type: string,
     *     emailable?: ?Model,
     *     mailable_class?: ?string,
     *     payload?: array<string, mixed>,
     *     recipient_email: string,
     *     recipient_name?: ?string,
     *     subject: string
     * }  $attributes
     */
    public function enqueue(array $attributes): EmailLog
    {
        $idempotencyKey = isset($attributes['idempotency_key']) && $attributes['idempotency_key'] !== ''
            ? (string) $attributes['idempotency_key']
            : null;

        if ($idempotencyKey !== null) {
            $existing = EmailLog::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($attributes, $idempotencyKey): EmailLog {
                if ($idempotencyKey !== null) {
                    $existing = EmailLog::where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                    if ($existing) {
                        return $existing;
                    }
                }

                $emailable = $attributes['emailable'] ?? null;

                $emailLog = EmailLog::create([
                    'idempotency_key' => $idempotencyKey,
                    'email_type' => $attributes['email_type'],
                    'emailable_type' => $emailable ? $emailable::class : null,
                    'emailable_id' => $emailable?->getKey(),
                    'mailable_class' => $attributes['mailable_class'] ?? null,
                    'payload' => $attributes['payload'] ?? [],
                    'recipient_email' => strtolower(trim($attributes['recipient_email'])),
                    'recipient_name' => $attributes['recipient_name'] ?? null,
                    'subject' => mb_substr($attributes['subject'], 0, 255),
                    'status' => EmailLog::STATUS_PENDING,
                ]);

                SendTrackedEmailJob::dispatch($emailLog->id)->afterCommit();

                return $emailLog;
            });
        } catch (QueryException $e) {
            if ($idempotencyKey !== null) {
                $existing = EmailLog::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            throw $e;
        }
    }

    /**
     * Process a queued EmailLog record inside a worker.
     *
     * @return array{outcome: 'accepted'|'already_done'|'defer'|'retry'|'fail_permanently'|'uncertain', delay_seconds?: int, exception?: \Throwable}
     */
    public function processQueuedEmail(EmailLog $emailLog): array
    {
        if ($emailLog->isAccepted() || $emailLog->isUncertain()) {
            return ['outcome' => 'already_done'];
        }

        if ($this->isTestMailMode()) {
            try {
                $sent = $this->deliverEmailLog($emailLog, forceSmtpMailer: false);
                $this->persistAccepted($emailLog, $this->extractMessageId($sent));

                return ['outcome' => 'accepted'];
            } catch (\Throwable $e) {
                return $this->handleDeliveryFailure($emailLog, $e);
            }
        }

        $health = $this->inquiryReplyService->getSmtpHealth();
        if (! $health['ready']) {
            $exception = new \RuntimeException(implode(' ', $health['issues']));
            $safeError = $this->sanitizer->sanitize($exception->getMessage());

            $emailLog->update([
                'status' => EmailLog::STATUS_PENDING,
                'error_message' => $safeError,
                'scheduled_for' => Carbon::now()->addMinutes(5),
            ]);

            return [
                'outcome' => 'defer',
                'delay_seconds' => 300,
                'exception' => $exception,
            ];
        }

        $reservation = $this->quotaService->reserveSlot($emailLog, isOtp: false);
        if (! $reservation['reserved']) {
            if ($reservation['reason'] === 'already_processed_or_in_flight') {
                return ['outcome' => 'already_done'];
            }

            $retryAt = $reservation['retry_at'] ?? Carbon::now()->addMinutes(30);
            $delay = max(60, (int) Carbon::now()->diffInSeconds($retryAt, false));

            $emailLog->update([
                'status' => EmailLog::STATUS_PENDING,
                'scheduled_for' => $retryAt,
                'error_message' => 'Deferred: Hostinger 24h transactional quota or cooldown active.',
            ]);

            return [
                'outcome' => 'defer',
                'delay_seconds' => $delay,
            ];
        }

        $emailLog->refresh();

        try {
            $sent = $this->deliverEmailLog($emailLog, forceSmtpMailer: true);
            $this->persistAccepted($emailLog, $this->extractMessageId($sent));

            return ['outcome' => 'accepted'];
        } catch (\Throwable $e) {
            return $this->handleDeliveryFailure($emailLog, $e);
        }
    }

    /**
     * Send an OTP email synchronously using the reserved OTP quota pool.
     *
     * @return array{success: bool, reason?: string, error?: string, email_log?: EmailLog}
     */
    public function sendOtpSynchronously(
        string $emailType,
        string $toAddress,
        ?string $toName,
        string $subject,
        Mailable $mailable,
        ?Model $emailable = null,
    ): array {
        $emailLog = EmailLog::create([
            'email_type' => $emailType,
            'emailable_type' => $emailable ? $emailable::class : null,
            'emailable_id' => $emailable?->getKey(),
            'mailable_class' => $mailable::class,
            'recipient_email' => strtolower(trim($toAddress)),
            'recipient_name' => $toName,
            'subject' => mb_substr($subject, 0, 255),
            'status' => EmailLog::STATUS_PENDING,
        ]);

        if ($this->isTestMailMode()) {
            try {
                $sent = Mail::to($toAddress, $toName)->send($mailable);
                $this->persistAccepted($emailLog, $this->extractMessageId($sent));

                return ['success' => true, 'email_log' => $emailLog->fresh()];
            } catch (\Throwable $e) {
                $safeError = $this->sanitizer->sanitize($e->getMessage());
                $emailLog->update([
                    'status' => EmailLog::STATUS_FAILED,
                    'error_message' => $safeError,
                ]);

                return ['success' => false, 'reason' => 'smtp_error', 'error' => $safeError, 'email_log' => $emailLog->fresh()];
            }
        }

        $health = $this->inquiryReplyService->getSmtpHealth();
        if (! $health['ready']) {
            $safeError = $this->sanitizer->sanitize(implode(' ', $health['issues']));
            $emailLog->update([
                'status' => EmailLog::STATUS_FAILED,
                'error_message' => $safeError,
            ]);

            return ['success' => false, 'reason' => 'smtp_not_configured', 'error' => $safeError, 'email_log' => $emailLog->fresh()];
        }

        $reservation = $this->quotaService->reserveSlot($emailLog, isOtp: true);
        if (! $reservation['reserved']) {
            $safeError = 'Verification email quota exhausted. Please try again later.';
            $emailLog->update([
                'status' => EmailLog::STATUS_FAILED,
                'error_message' => $safeError,
            ]);

            return ['success' => false, 'reason' => $reservation['reason'], 'error' => $safeError, 'email_log' => $emailLog->fresh()];
        }

        try {
            $sent = Mail::mailer('smtp')->to($toAddress, $toName)->send($mailable);
            $this->persistAccepted($emailLog, $this->extractMessageId($sent));

            return ['success' => true, 'email_log' => $emailLog->fresh()];
        } catch (\Throwable $e) {
            $category = $this->sanitizer->classifyException($e);
            $safeError = $this->sanitizer->sanitize($e->getMessage());

            if ($category === EmailErrorSanitizer::CATEGORY_QUOTA) {
                $this->quotaService->markExternalQuotaExhausted();
            }

            $status = $category === EmailErrorSanitizer::CATEGORY_UNCERTAIN
                ? EmailLog::STATUS_UNCERTAIN
                : EmailLog::STATUS_FAILED;

            $emailLog->update([
                'status' => $status,
                'error_message' => $safeError,
            ]);

            Log::error('Synchronous OTP email failed', [
                'email_log_id' => $emailLog->id,
                'email_type' => $emailType,
                'category' => $category,
                'error' => $safeError,
            ]);

            return [
                'success' => false,
                'reason' => $category === EmailErrorSanitizer::CATEGORY_QUOTA ? 'quota_exhausted' : 'smtp_error',
                'error' => $safeError,
                'email_log' => $emailLog->fresh(),
            ];
        }
    }

    /**
     * Safely recover any orphaned 'pending' queued email_logs that lack an active job in `jobs`
     * (e.g. if an afterCommit queue insertion failed after the DB transaction committed).
     */
    public function recoverOrphanedPendingEmails(int $minAgeMinutes = 2): int
    {
        if (config('queue.default') !== 'database') {
            return 0;
        }

        $cutoff = Carbon::now()->subMinutes(max(0, $minAgeMinutes));
        $queuedTypes = ['order_new_admin', 'order_status', 'invoice', 'inquiry_new_admin'];

        $candidates = EmailLog::where('status', EmailLog::STATUS_PENDING)
            ->whereIn('email_type', $queuedTypes)
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit(50)
            ->get();

        $recovered = 0;

        foreach ($candidates as $log) {
            $id = (int) $log->id;
            $hasActiveJob = DB::table('jobs')
                ->where(function ($query) use ($id): void {
                    $query->where('payload', 'like', '%"emailLogId";i:'.$id.';%')
                        ->orWhere('payload', 'like', '%"emailLogId":'.$id.'%');
                })
                ->exists();

            if ($hasActiveJob) {
                continue;
            }

            SendTrackedEmailJob::dispatch($id);
            $recovered++;
        }

        return $recovered;
    }

    /**
     * Safely enqueue a manual retry for a failed (or explicitly confirmed uncertain) EmailLog.
     *
     * @return array{success: bool, message: string, status_code: int}
     */
    public function retryEmailLog(EmailLog $emailLog, bool $confirmUncertain = false): array
    {
        return DB::transaction(function () use ($emailLog, $confirmUncertain): array {
            $locked = EmailLog::where('id', $emailLog->id)->lockForUpdate()->first();
            if (! $locked) {
                return ['success' => false, 'message' => 'Email log record not found.', 'status_code' => 404];
            }

            if ($locked->isAccepted()) {
                return [
                    'success' => false,
                    'message' => 'This email was already accepted by Hostinger SMTP and cannot be resent.',
                    'status_code' => 409,
                ];
            }

            if ($locked->isSending() || $locked->isPending()) {
                return [
                    'success' => false,
                    'message' => 'This email is already queued or currently being sent.',
                    'status_code' => 409,
                ];
            }

            if ($locked->isUncertain() && ! $confirmUncertain) {
                return [
                    'success' => false,
                    'message' => 'Outcome of the previous SMTP attempt is uncertain. Please verify your Sent folder and confirm before resending.',
                    'status_code' => 409,
                ];
            }

            $locked->update([
                'status' => EmailLog::STATUS_PENDING,
                'error_message' => null,
                'scheduled_for' => null,
            ]);

            SendTrackedEmailJob::dispatch($locked->id)->afterCommit();

            return [
                'success' => true,
                'message' => 'Email has been queued for retry.',
                'status_code' => 200,
            ];
        });
    }

    protected function deliverEmailLog(EmailLog $emailLog, bool $forceSmtpMailer): ?SentMessage
    {
        $mailer = $forceSmtpMailer ? Mail::mailer('smtp') : Mail::getFacadeRoot();

        if ($emailLog->email_type === 'invoice') {
            $invoice = $this->resolveInvoice($emailLog);
            $invoice->loadMissing('order');

            $fromAddress = (string) config('mail.enquiry_from.address', 'info@menahem.co.in');
            $businessName = (string) (Setting::get('seller_name') ?: 'MENAHEM');
            $downloadUrl = route('invoices.download.token', ['token' => $invoice->pdf_token]);

            $pdfData = null;
            try {
                $pdfData = app(InvoiceService::class)->renderPdf($invoice)->output();
            } catch (\Throwable $e) {
                Log::error('Invoice PDF generation failed in email worker: '.$this->sanitizer->sanitize($e->getMessage()));
            }

            $billingMode = (string) ($invoice->shipping_address['billing_mode'] ?? '');
            $viewData = [
                'invoice' => $invoice,
                'downloadUrl' => $downloadUrl,
                'isManualOrder' => $billingMode === 'manual_order',
                'isWalkIn' => $billingMode === 'walk_in',
            ];

            $sendCallback = function ($message) use ($invoice, $emailLog, $fromAddress, $businessName, $pdfData): void {
                $message->from($fromAddress, $businessName)
                    ->to($emailLog->recipient_email, $emailLog->recipient_name)
                    ->subject($emailLog->subject);

                if (is_string($pdfData) && $pdfData !== '') {
                    $message->attachData($pdfData, "{$invoice->invoice_number}.pdf", [
                        'mime' => 'application/pdf',
                    ]);
                }
            };

            return $forceSmtpMailer
                ? Mail::mailer('smtp')->send('emails.invoice', $viewData, $sendCallback)
                : Mail::send('emails.invoice', $viewData, $sendCallback);
        }

        $mailable = $this->buildMailable($emailLog);

        return $forceSmtpMailer
            ? Mail::mailer('smtp')->to($emailLog->recipient_email, $emailLog->recipient_name)->send($mailable)
            : Mail::to($emailLog->recipient_email, $emailLog->recipient_name)->send($mailable);
    }

    protected function buildMailable(EmailLog $emailLog): Mailable
    {
        $fromAddress = (string) config('mail.enquiry_from.address', 'info@menahem.co.in');
        $businessName = (string) (Setting::get('seller_name') ?: 'MENAHEM');

        return match ($emailLog->email_type) {
            'order_new_admin' => new NewOrderNotificationMail(
                order: $this->resolveOrder($emailLog)->loadMissing('items'),
                businessName: $businessName,
                fromAddress: $fromAddress,
            ),
            'order_status' => new OrderStatusUpdatedMail(
                order: $this->resolveOrder($emailLog)->loadMissing('items'),
                previousStatus: (string) ($emailLog->payload['previous_status'] ?? ''),
                businessName: $businessName,
                fromAddress: $fromAddress,
            ),
            'inquiry_new_admin' => new NewInquiryNotificationMail(
                inquiry: $this->resolveInquiry($emailLog),
                businessName: $businessName,
                fromAddress: $fromAddress,
            ),
            'inquiry_reply' => (function () use ($emailLog, $businessName): InquiryReplyMail {
                $reply = $this->resolveInquiryReply($emailLog);
                $reply->loadMissing('inquiry');

                return new InquiryReplyMail(
                    inquiry: $reply->inquiry,
                    replyMessage: $reply->message,
                    replySubject: $reply->subject,
                    businessName: $businessName,
                    senderEmail: $reply->sender_email ?: (string) config('mail.enquiry_from.address', 'info@menahem.co.in'),
                );
            })(),
            default => throw new \RuntimeException("Unsupported queued email_type: {$emailLog->email_type}"),
        };
    }

    protected function resolveOrder(EmailLog $emailLog): Order
    {
        $orderId = $emailLog->emailable_type === Order::class
            ? (int) $emailLog->emailable_id
            : (int) ($emailLog->payload['order_id'] ?? 0);

        return Order::findOrFail($orderId);
    }

    protected function resolveInvoice(EmailLog $emailLog): Invoice
    {
        $invoiceId = $emailLog->emailable_type === Invoice::class
            ? (int) $emailLog->emailable_id
            : (int) ($emailLog->payload['invoice_id'] ?? 0);

        return Invoice::findOrFail($invoiceId);
    }

    protected function resolveInquiry(EmailLog $emailLog): Inquiry
    {
        $inquiryId = $emailLog->emailable_type === Inquiry::class
            ? (int) $emailLog->emailable_id
            : (int) ($emailLog->payload['inquiry_id'] ?? 0);

        return Inquiry::findOrFail($inquiryId);
    }

    protected function resolveInquiryReply(EmailLog $emailLog): InquiryReply
    {
        $replyId = $emailLog->emailable_type === InquiryReply::class
            ? (int) $emailLog->emailable_id
            : (int) ($emailLog->payload['inquiry_reply_id'] ?? 0);

        return InquiryReply::findOrFail($replyId);
    }

    /**
     * @return array{outcome: 'defer'|'retry'|'fail_permanently'|'uncertain', delay_seconds?: int, exception: \Throwable}
     */
    protected function handleDeliveryFailure(EmailLog $emailLog, \Throwable $exception): array
    {
        $category = $this->sanitizer->classifyException($exception);
        $safeError = $this->sanitizer->sanitize($exception->getMessage());

        if ($category === EmailErrorSanitizer::CATEGORY_QUOTA) {
            $cooldownUntil = $this->quotaService->markExternalQuotaExhausted();
            $delay = max(60, (int) Carbon::now()->diffInSeconds($cooldownUntil, false));

            $emailLog->update([
                'status' => EmailLog::STATUS_PENDING,
                'error_message' => $safeError,
                'scheduled_for' => $cooldownUntil,
            ]);

            Log::warning('Queued email deferred due to Hostinger quota/rate-limit', [
                'email_log_id' => $emailLog->id,
                'email_type' => $emailLog->email_type,
                'error' => $safeError,
            ]);

            return [
                'outcome' => 'defer',
                'delay_seconds' => $delay,
                'exception' => $exception,
            ];
        }

        if ($category === EmailErrorSanitizer::CATEGORY_PERMANENT) {
            $emailLog->update([
                'status' => EmailLog::STATUS_FAILED,
                'error_message' => $safeError,
                'scheduled_for' => null,
            ]);

            Log::error('Queued email failed permanently (5xx / Auth)', [
                'email_log_id' => $emailLog->id,
                'email_type' => $emailLog->email_type,
                'error' => $safeError,
            ]);

            return [
                'outcome' => 'fail_permanently',
                'exception' => $exception,
            ];
        }

        if ($category === EmailErrorSanitizer::CATEGORY_UNCERTAIN) {
            $emailLog->update([
                'status' => EmailLog::STATUS_UNCERTAIN,
                'error_message' => $safeError,
                'scheduled_for' => null,
            ]);

            Log::warning('Queued email has uncertain SMTP outcome (will not auto-retry)', [
                'email_log_id' => $emailLog->id,
                'email_type' => $emailLog->email_type,
                'error' => $safeError,
            ]);

            return [
                'outcome' => 'uncertain',
                'exception' => $exception,
            ];
        }

        // Transient 4xx / pre-connect error: keep pending for exponential backoff
        $emailLog->update([
            'status' => EmailLog::STATUS_PENDING,
            'error_message' => $safeError,
        ]);

        Log::warning('Queued email encountered transient SMTP error; will retry', [
            'email_log_id' => $emailLog->id,
            'email_type' => $emailLog->email_type,
            'attempts' => $emailLog->attempts,
            'error' => $safeError,
        ]);

        return [
            'outcome' => 'retry',
            'exception' => $exception,
        ];
    }

    /**
     * Persist SMTP acceptance immediately, retrying once on transient DB lock error;
     * if persistence fails, mark uncertain so it is never blindly auto-retried.
     */
    protected function persistAccepted(EmailLog $emailLog, ?string $messageId): void
    {
        $payload = [
            'status' => EmailLog::STATUS_ACCEPTED,
            'smtp_message_id' => $messageId,
            'sent_at' => Carbon::now(),
            'error_message' => null,
            'scheduled_for' => null,
        ];

        try {
            $emailLog->update($payload);

            if ($emailLog->email_type === 'inquiry_new_admin' && $emailLog->emailable_type === Inquiry::class && $emailLog->emailable_id) {
                Inquiry::where('id', $emailLog->emailable_id)->update([
                    'notification_status' => 'accepted',
                    'notification_error' => null,
                    'notified_at' => $payload['sent_at'],
                ]);
            }

            if ($emailLog->email_type === 'inquiry_reply' && $emailLog->emailable_type === InquiryReply::class && $emailLog->emailable_id) {
                $reply = InquiryReply::find($emailLog->emailable_id);
                if ($reply) {
                    $reply->update([
                        'status' => 'accepted',
                        'error_message' => null,
                        'smtp_message_id' => $payload['smtp_message_id'],
                        'sent_at' => $payload['sent_at'],
                    ]);
                    Inquiry::where('id', $reply->inquiry_id)->update(['status' => 'replied']);
                }
            }
        } catch (\Throwable $firstError) {
            try {
                usleep(100_000);
                $emailLog->update($payload);
            } catch (\Throwable $secondError) {
                Log::error('SMTP accepted email but failed to persist acceptance record', [
                    'email_log_id' => $emailLog->id,
                    'error' => $this->sanitizer->sanitize($secondError->getMessage()),
                ]);

                try {
                    $emailLog->update([
                        'status' => EmailLog::STATUS_UNCERTAIN,
                        'error_message' => 'SMTP accepted email, but database confirmation failed.',
                    ]);
                } catch (\Throwable) {
                    // Best effort
                }
            }
        }
    }

    protected function extractMessageId(?SentMessage $sent): ?string
    {
        if (! $sent) {
            return null;
        }

        try {
            $original = $sent->getSymfonySentMessage()->getOriginalMessage();
            if (method_exists($original, 'getHeaders')) {
                $header = $original->getHeaders()->get('Message-ID');
                if ($header) {
                    $val = trim((string) $header->getBodyAsString());
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
        } catch (\Throwable) {
            // Fall back to transport message ID
        }

        $fallback = trim((string) $sent->getMessageId());

        return $fallback !== '' ? $fallback : null;
    }

    protected function isTestMailMode(): bool
    {
        return Mail::getFacadeRoot() instanceof MailFake
            || (app()->runningUnitTests() && config('mail.default') === 'array');
    }
}
