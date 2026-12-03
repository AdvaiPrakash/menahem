<?php

namespace App\Jobs;

use App\Models\EmailLog;
use App\Services\EmailDispatchService;
use App\Services\EmailErrorSanitizer;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class SendTrackedEmailJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 10;

    public int $maxExceptions = 5;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(public int $emailLogId) {}

    public function uniqueId(): string
    {
        return 'email_log:'.$this->emailLogId;
    }

    public function retryUntil(): DateTimeInterface
    {
        return Carbon::now()->addHours(48);
    }

    /**
     * Exponential backoff (seconds) for temporary 4xx / connection errors.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600];
    }

    public function handle(EmailDispatchService $dispatchService): void
    {
        $emailLog = EmailLog::find($this->emailLogId);
        if (! $emailLog || $emailLog->isAccepted() || $emailLog->isUncertain()) {
            return;
        }

        $result = $dispatchService->processQueuedEmail($emailLog);

        switch ($result['outcome']) {
            case 'accepted':
            case 'already_done':
            case 'uncertain':
                // Uncertain outcomes are never automatically retried.
                return;

            case 'defer':
                $delay = max(60, (int) ($result['delay_seconds'] ?? 900));
                $this->release($delay);

                return;

            case 'fail_permanently':
                $this->fail($result['exception'] ?? new \RuntimeException('Permanent SMTP failure.'));

                return;

            case 'retry':
            default:
                throw $result['exception'] ?? new \RuntimeException('Temporary SMTP failure.');
        }
    }

    public function failed(\Throwable $exception): void
    {
        $emailLog = EmailLog::find($this->emailLogId);
        if (! $emailLog || $emailLog->isAccepted() || $emailLog->isUncertain()) {
            return;
        }

        $sanitizer = app(EmailErrorSanitizer::class);

        $emailLog->update([
            'status' => EmailLog::STATUS_FAILED,
            'error_message' => $sanitizer->sanitize($exception->getMessage()),
            'scheduled_for' => null,
        ]);
    }
}
