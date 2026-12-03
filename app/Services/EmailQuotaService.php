<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EmailQuotaService
{
    public const LOCK_KEY = 'hostinger_smtp_quota_slot';

    public const COOLDOWN_CACHE_KEY = 'hostinger_smtp_quota_exhausted_until';

    /**
     * @var array<int, string>
     */
    protected const OTP_EMAIL_TYPES = [
        'admin_otp',
        'customer_otp',
    ];

    /**
     * Atomically reserve an outgoing SMTP quota slot for the given EmailLog.
     *
     * @return array{reserved: bool, reason: string, retry_at: ?Carbon}
     */
    public function reserveSlot(EmailLog $emailLog, bool $isOtp = false): array
    {
        return $this->withQuotaLock(function () use ($emailLog, $isOtp): array {
            return DB::transaction(function () use ($emailLog, $isOtp): array {
                $this->recoverStaleSendingRecords();

                $locked = EmailLog::where('id', $emailLog->id)->lockForUpdate()->first();
                if (! $locked) {
                    return [
                        'reserved' => false,
                        'reason' => 'not_found',
                        'retry_at' => null,
                    ];
                }

                if ($locked->isAccepted() || $locked->isSending() || $locked->isUncertain()) {
                    return [
                        'reserved' => false,
                        'reason' => 'already_processed_or_in_flight',
                        'retry_at' => null,
                    ];
                }

                $cooldownUntil = $this->getExternalQuotaCooldownUntil();
                if ($cooldownUntil !== null) {
                    return [
                        'reserved' => false,
                        'reason' => 'external_cooldown',
                        'retry_at' => $cooldownUntil,
                    ];
                }

                $usage = $this->computeRollingUsage();
                $hardCeiling = $this->hardCeiling();
                $transactionalCap = $this->transactionalCap();

                if ($isOtp) {
                    if ($usage['total_used'] >= $hardCeiling) {
                        return [
                            'reserved' => false,
                            'reason' => 'otp_quota_exhausted',
                            'retry_at' => $this->estimateNextAvailableAt(),
                        ];
                    }
                } else {
                    if ($usage['transactional_used'] >= $transactionalCap || $usage['total_used'] >= $hardCeiling) {
                        return [
                            'reserved' => false,
                            'reason' => 'transactional_quota_exhausted',
                            'retry_at' => $this->estimateNextAvailableAt(),
                        ];
                    }
                }

                $locked->update([
                    'status' => EmailLog::STATUS_SENDING,
                    'attempts' => $locked->attempts + 1,
                    'last_attempted_at' => Carbon::now(),
                    'scheduled_for' => null,
                ]);

                return [
                    'reserved' => true,
                    'reason' => 'reserved',
                    'retry_at' => null,
                ];
            });
        });
    }

    /**
     * Transition stale 'sending' records (from crashed workers) to 'uncertain' without auto-retrying.
     */
    public function recoverStaleSendingRecords(): int
    {
        $staleMinutes = max(1, (int) config('mail.quota.stale_sending_minutes', 5));
        $cutoff = Carbon::now()->subMinutes($staleMinutes);

        return EmailLog::where('status', EmailLog::STATUS_SENDING)
            ->where(function ($query) use ($cutoff): void {
                $query->where('last_attempted_at', '<', $cutoff)
                    ->orWhere(function ($sub) use ($cutoff): void {
                        $sub->whereNull('last_attempted_at')
                            ->where('updated_at', '<', $cutoff);
                    });
            })
            ->update([
                'status' => EmailLog::STATUS_UNCERTAIN,
                'error_message' => 'Worker process interrupted during SMTP transmission; outcome unconfirmed.',
                'updated_at' => Carbon::now(),
            ]);
    }

    /**
     * Record an external quota exhaustion cooldown (e.g. when manual Hostinger Webmail sends exhaust the 100/24h limit).
     */
    public function markExternalQuotaExhausted(?int $cooldownMinutes = null): Carbon
    {
        $minutes = max(1, $cooldownMinutes ?? (int) config('mail.quota.exhausted_cooldown_minutes', 30));
        $until = Carbon::now()->addMinutes($minutes);

        Cache::put(self::COOLDOWN_CACHE_KEY, $until->toIso8601String(), $until);

        return $until;
    }

    /**
     * Clear any active external quota exhaustion cooldown.
     */
    public function clearExternalQuotaCooldown(): void
    {
        Cache::forget(self::COOLDOWN_CACHE_KEY);
    }

    /**
     * Get the active external quota cooldown timestamp, if any.
     */
    public function getExternalQuotaCooldownUntil(): ?Carbon
    {
        $raw = Cache::get(self::COOLDOWN_CACHE_KEY);
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        try {
            $until = Carbon::parse($raw);
        } catch (\Throwable) {
            Cache::forget(self::COOLDOWN_CACHE_KEY);

            return null;
        }

        if ($until->isPast()) {
            Cache::forget(self::COOLDOWN_CACHE_KEY);

            return null;
        }

        return $until;
    }

    /**
     * Return rolling 24-hour usage and remaining quota metrics for monitoring and UI display.
     *
     * @return array{
     *     daily_limit: int,
     *     webmail_buffer: int,
     *     otp_reserve: int,
     *     hard_ceiling: int,
     *     transactional_cap: int,
     *     transactional_used: int,
     *     otp_used: int,
     *     total_used: int,
     *     transactional_remaining: int,
     *     otp_remaining: int,
     *     is_cooldown_active: bool,
     *     cooldown_until: ?string
     * }
     */
    public function getUsageSummary(): array
    {
        $dailyLimit = $this->dailyLimit();
        $webmailBuffer = $this->webmailBuffer();
        $otpReserve = $this->otpReserve();
        $hardCeiling = $this->hardCeiling();
        $transactionalCap = $this->transactionalCap();
        $usage = $this->computeRollingUsage();
        $cooldownUntil = $this->getExternalQuotaCooldownUntil();

        return [
            'daily_limit' => $dailyLimit,
            'webmail_buffer' => $webmailBuffer,
            'otp_reserve' => $otpReserve,
            'hard_ceiling' => $hardCeiling,
            'transactional_cap' => $transactionalCap,
            'transactional_used' => $usage['transactional_used'],
            'otp_used' => $usage['otp_used'],
            'total_used' => $usage['total_used'],
            'transactional_remaining' => max(0, min($transactionalCap - $usage['transactional_used'], $hardCeiling - $usage['total_used'])),
            'otp_remaining' => max(0, $hardCeiling - $usage['total_used']),
            'is_cooldown_active' => $cooldownUntil !== null,
            'cooldown_until' => $cooldownUntil?->toIso8601String(),
        ];
    }

    public function dailyLimit(): int
    {
        return max(1, (int) config('mail.quota.daily_limit', 100));
    }

    public function webmailBuffer(): int
    {
        return max(0, (int) config('mail.quota.webmail_buffer', 10));
    }

    public function otpReserve(): int
    {
        return max(0, (int) config('mail.quota.otp_reserve', 15));
    }

    public function hardCeiling(): int
    {
        return max(0, $this->dailyLimit() - $this->webmailBuffer());
    }

    public function transactionalCap(): int
    {
        return max(0, $this->hardCeiling() - $this->otpReserve());
    }

    /**
     * Compute rolling 24-hour counts of accepted, in-flight, and uncertain emails.
     *
     * @return array{transactional_used: int, otp_used: int, total_used: int}
     */
    protected function computeRollingUsage(): array
    {
        $windowStart = Carbon::now()->subHours(24);

        $rows = EmailLog::query()
            ->whereIn('status', [
                EmailLog::STATUS_ACCEPTED,
                EmailLog::STATUS_SENDING,
                EmailLog::STATUS_UNCERTAIN,
            ])
            ->where(function ($query) use ($windowStart): void {
                $query->where(function ($accepted) use ($windowStart): void {
                    $accepted->where('status', EmailLog::STATUS_ACCEPTED)
                        ->where(function ($ts) use ($windowStart): void {
                            $ts->where('sent_at', '>=', $windowStart)
                                ->orWhere(function ($fallback) use ($windowStart): void {
                                    $fallback->whereNull('sent_at')
                                        ->where('updated_at', '>=', $windowStart);
                                });
                        });
                })->orWhere(function ($inFlight) use ($windowStart): void {
                    $inFlight->whereIn('status', [EmailLog::STATUS_SENDING, EmailLog::STATUS_UNCERTAIN])
                        ->where(function ($ts) use ($windowStart): void {
                            $ts->where('last_attempted_at', '>=', $windowStart)
                                ->orWhere(function ($fallback) use ($windowStart): void {
                                    $fallback->whereNull('last_attempted_at')
                                        ->where('updated_at', '>=', $windowStart);
                                });
                        });
                });
            })
            ->get(['email_type']);

        $otpUsed = 0;
        $transactionalUsed = 0;

        foreach ($rows as $row) {
            if (in_array($row->email_type, self::OTP_EMAIL_TYPES, true)) {
                $otpUsed++;
            } else {
                $transactionalUsed++;
            }
        }

        return [
            'transactional_used' => $transactionalUsed,
            'otp_used' => $otpUsed,
            'total_used' => $transactionalUsed + $otpUsed,
        ];
    }

    /**
     * Estimate when the next quota slot will free up as the oldest 24h record expires.
     */
    protected function estimateNextAvailableAt(): Carbon
    {
        $windowStart = Carbon::now()->subHours(24);

        $oldestSent = EmailLog::where('status', EmailLog::STATUS_ACCEPTED)
            ->whereNotNull('sent_at')
            ->where('sent_at', '>=', $windowStart)
            ->orderBy('sent_at')
            ->value('sent_at');

        if ($oldestSent) {
            return Carbon::parse($oldestSent)->addHours(24)->addMinutes(2);
        }

        return Carbon::now()->addMinutes(30);
    }

    /**
     * Execute a callback under a database-backed cache lock when available,
     * falling back to a shared DB lock row / MySQL advisory lock if cache_locks is missing.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    protected function withQuotaLock(callable $callback): mixed
    {
        $cacheDriver = (string) config('cache.default', 'database');
        $canUseCacheLock = $cacheDriver !== 'database' || Schema::hasTable('cache_locks');

        if ($canUseCacheLock) {
            return Cache::lock(self::LOCK_KEY, 10)->block(5, $callback);
        }

        if (DB::getDriverName() === 'mysql') {
            $acquired = false;
            try {
                $row = DB::selectOne('SELECT GET_LOCK(?, 5) AS acquired', [self::LOCK_KEY]);
                $acquired = (int) ($row->acquired ?? 0) === 1;

                return $callback();
            } finally {
                if ($acquired) {
                    DB::selectOne('SELECT RELEASE_LOCK(?)', [self::LOCK_KEY]);
                }
            }
        }

        if (Schema::hasTable('settings')) {
            return DB::transaction(function () use ($callback): mixed {
                if (! Setting::where('key', self::LOCK_KEY)->exists()) {
                    try {
                        Setting::create(['key' => self::LOCK_KEY, 'value' => '1']);
                    } catch (\Throwable) {
                        // Another concurrent transaction inserted the shared lock row first.
                    }
                }

                Setting::where('key', self::LOCK_KEY)->lockForUpdate()->first();

                return $callback();
            });
        }

        return $callback();
    }
}
