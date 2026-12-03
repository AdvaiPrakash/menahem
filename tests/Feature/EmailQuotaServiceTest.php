<?php

namespace Tests\Feature;

use App\Models\EmailLog;
use App\Services\EmailQuotaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmailQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mail.quota.daily_limit', 100);
        config()->set('mail.quota.webmail_buffer', 10);
        config()->set('mail.quota.otp_reserve', 15);
        config()->set('mail.quota.stale_sending_minutes', 5);
        config()->set('mail.quota.exhausted_cooldown_minutes', 30);
    }

    public function test_quota_summary_defaults_and_rolling_24h_window(): void
    {
        $service = app(EmailQuotaService::class);

        $this->assertSame(100, $service->dailyLimit());
        $this->assertSame(10, $service->webmailBuffer());
        $this->assertSame(15, $service->otpReserve());
        $this->assertSame(90, $service->hardCeiling());
        $this->assertSame(75, $service->transactionalCap());

        // Old email outside the 24-hour rolling window should not count
        EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'old@example.com',
            'subject' => 'Old Invoice',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now()->subHours(25),
        ]);

        // Recent transactional email inside 24h window should count
        EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'recent@example.com',
            'subject' => 'Recent Invoice',
            'status' => EmailLog::STATUS_ACCEPTED,
            'sent_at' => Carbon::now()->subHours(2),
        ]);

        // Failed email should not consume quota
        EmailLog::create([
            'email_type' => 'order_status',
            'recipient_email' => 'failed@example.com',
            'subject' => 'Failed Status',
            'status' => EmailLog::STATUS_FAILED,
            'last_attempted_at' => Carbon::now()->subHour(),
        ]);

        $summary = $service->getUsageSummary();
        $this->assertSame(1, $summary['transactional_used']);
        $this->assertSame(0, $summary['otp_used']);
        $this->assertSame(1, $summary['total_used']);
        $this->assertSame(74, $summary['transactional_remaining']);
        $this->assertSame(89, $summary['otp_remaining']);
    }

    public function test_transactional_cap_stops_at_75_while_otp_reserve_of_15_remains_available(): void
    {
        $service = app(EmailQuotaService::class);

        for ($i = 1; $i <= 75; $i++) {
            EmailLog::create([
                'email_type' => 'order_status',
                'recipient_email' => "cust{$i}@example.com",
                'subject' => "Order Status {$i}",
                'status' => EmailLog::STATUS_ACCEPTED,
                'sent_at' => Carbon::now()->subMinutes($i),
            ]);
        }

        // 76th transactional email must be deferred
        $txLog = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'blocked@example.com',
            'subject' => 'Blocked Invoice',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $txReservation = $service->reserveSlot($txLog, isOtp: false);
        $this->assertFalse($txReservation['reserved']);
        $this->assertSame('transactional_quota_exhausted', $txReservation['reason']);
        $this->assertNotNull($txReservation['retry_at']);
        $this->assertSame(EmailLog::STATUS_PENDING, $txLog->fresh()->status);

        // OTP email must still succeed using the 15-email reserve (up to 90 hard ceiling)
        $otpLog = EmailLog::create([
            'email_type' => 'customer_otp',
            'recipient_email' => 'otp@example.com',
            'subject' => 'Signup OTP',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $otpReservation = $service->reserveSlot($otpLog, isOtp: true);
        $this->assertTrue($otpReservation['reserved']);
        $this->assertSame(EmailLog::STATUS_SENDING, $otpLog->fresh()->status);
        $this->assertSame(1, $otpLog->fresh()->attempts);
    }

    public function test_otp_stops_at_hard_ceiling_preserving_10_email_webmail_buffer(): void
    {
        $service = app(EmailQuotaService::class);

        for ($i = 1; $i <= 75; $i++) {
            EmailLog::create([
                'email_type' => 'invoice',
                'recipient_email' => "tx{$i}@example.com",
                'subject' => "Invoice {$i}",
                'status' => EmailLog::STATUS_ACCEPTED,
                'sent_at' => Carbon::now()->subMinutes(10),
            ]);
        }

        for ($j = 1; $j <= 15; $j++) {
            EmailLog::create([
                'email_type' => 'admin_otp',
                'recipient_email' => "otp{$j}@example.com",
                'subject' => "OTP {$j}",
                'status' => EmailLog::STATUS_ACCEPTED,
                'sent_at' => Carbon::now()->subMinutes(5),
            ]);
        }

        $otpLog = EmailLog::create([
            'email_type' => 'admin_otp',
            'recipient_email' => 'admin@example.com',
            'subject' => 'Admin OTP',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $reservation = $service->reserveSlot($otpLog, isOtp: true);
        $this->assertFalse($reservation['reserved']);
        $this->assertSame('otp_quota_exhausted', $reservation['reason']);
        $this->assertSame(EmailLog::STATUS_PENDING, $otpLog->fresh()->status);
    }

    public function test_concurrent_reservations_cannot_exceed_cap_or_double_reserve_same_log(): void
    {
        $service = app(EmailQuotaService::class);

        for ($i = 1; $i <= 74; $i++) {
            EmailLog::create([
                'email_type' => 'order_status',
                'recipient_email' => "tx{$i}@example.com",
                'subject' => "Status {$i}",
                'status' => EmailLog::STATUS_ACCEPTED,
                'sent_at' => Carbon::now()->subMinutes(15),
            ]);
        }

        $first = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'first@example.com',
            'subject' => 'First',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $second = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'second@example.com',
            'subject' => 'Second',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        // First slot takes the 75th transactional slot
        $r1 = $service->reserveSlot($first, isOtp: false);
        $this->assertTrue($r1['reserved']);

        // Attempting to reserve the same log again must be rejected
        $r1Duplicate = $service->reserveSlot($first, isOtp: false);
        $this->assertFalse($r1Duplicate['reserved']);
        $this->assertSame('already_processed_or_in_flight', $r1Duplicate['reason']);

        // Second log must be blocked because the first 'sending' slot counts toward the 75 cap
        $r2 = $service->reserveSlot($second, isOtp: false);
        $this->assertFalse($r2['reserved']);
        $this->assertSame('transactional_quota_exhausted', $r2['reason']);
    }

    public function test_manual_webmail_exhaustion_cooldown_blocks_both_transactional_and_otp_until_cleared(): void
    {
        $service = app(EmailQuotaService::class);

        $until = $service->markExternalQuotaExhausted(30);
        $this->assertTrue($until->isFuture());

        $txLog = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'cust@example.com',
            'subject' => 'Invoice',
            'status' => EmailLog::STATUS_PENDING,
        ]);
        $otpLog = EmailLog::create([
            'email_type' => 'customer_otp',
            'recipient_email' => 'otp@example.com',
            'subject' => 'OTP',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $txResult = $service->reserveSlot($txLog, isOtp: false);
        $otpResult = $service->reserveSlot($otpLog, isOtp: true);

        $this->assertFalse($txResult['reserved']);
        $this->assertSame('external_cooldown', $txResult['reason']);
        $this->assertFalse($otpResult['reserved']);
        $this->assertSame('external_cooldown', $otpResult['reason']);

        $summary = $service->getUsageSummary();
        $this->assertTrue($summary['is_cooldown_active']);
        $this->assertNotNull($summary['cooldown_until']);

        $service->clearExternalQuotaCooldown();
        $this->assertTrue($service->reserveSlot($txLog, isOtp: false)['reserved']);
    }

    public function test_stale_sending_records_recover_to_uncertain_and_still_count_toward_quota(): void
    {
        $service = app(EmailQuotaService::class);

        $stale = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'stale@example.com',
            'subject' => 'Stale Invoice',
            'status' => EmailLog::STATUS_SENDING,
            'attempts' => 1,
            'last_attempted_at' => Carbon::now()->subMinutes(10),
        ]);

        $recoveredCount = $service->recoverStaleSendingRecords();
        $this->assertSame(1, $recoveredCount);

        $stale->refresh();
        $this->assertSame(EmailLog::STATUS_UNCERTAIN, $stale->status);
        $this->assertStringContainsString('interrupted', (string) $stale->error_message);

        // Uncertain record within 24h still counts conservatively toward quota
        $summary = $service->getUsageSummary();
        $this->assertSame(1, $summary['transactional_used']);
        $this->assertSame(74, $summary['transactional_remaining']);
    }

    public function test_zero_email_logs_and_missing_cache_locks_fallback_uses_shared_settings_lock(): void
    {
        config()->set('cache.default', 'database');
        Schema::dropIfExists('cache_locks');

        $this->assertSame(0, EmailLog::count());

        $log = EmailLog::create([
            'email_type' => 'invoice',
            'recipient_email' => 'zero@example.com',
            'subject' => 'First Ever Email',
            'status' => EmailLog::STATUS_PENDING,
        ]);

        $result = app(EmailQuotaService::class)->reserveSlot($log, isOtp: false);

        $this->assertTrue($result['reserved']);
        $this->assertDatabaseHas('settings', ['key' => EmailQuotaService::LOCK_KEY]);
    }

    public function test_genuine_concurrent_worker_processes_cannot_exceed_75_transactional_cap(): void
    {
        $dbPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'menahem_quota_concurrency_'.uniqid('', true).'.sqlite';
        touch($dbPath);

        try {
            config()->set('database.connections.sqlite_concurrent', [
                'driver' => 'sqlite',
                'database' => $dbPath,
                'prefix' => '',
                'foreign_key_constraints' => true,
                'busy_timeout' => 5000,
            ]);

            $previousDefault = config('database.default');
            DB::setDefaultConnection('sqlite_concurrent');

            $this->artisan('migrate', ['--database' => 'sqlite_concurrent', '--force' => true]);

            for ($i = 1; $i <= 74; $i++) {
                EmailLog::on('sqlite_concurrent')->create([
                    'email_type' => 'order_status',
                    'recipient_email' => "seed{$i}@example.com",
                    'subject' => "Seed {$i}",
                    'status' => EmailLog::STATUS_ACCEPTED,
                    'sent_at' => Carbon::now()->subMinutes(10),
                ]);
            }

            $racingIds = [];
            for ($r = 1; $r <= 3; $r++) {
                $racingIds[] = EmailLog::on('sqlite_concurrent')->create([
                    'email_type' => 'invoice',
                    'recipient_email' => "race{$r}@example.com",
                    'subject' => "Race {$r}",
                    'status' => EmailLog::STATUS_PENDING,
                ])->id;
            }

            DB::disconnect('sqlite_concurrent');
            DB::setDefaultConnection($previousDefault);

            $script = <<<'PHP'
<?php
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

config()->set('database.default', 'sqlite');
config()->set('database.connections.sqlite.database', $argv[2]);
config()->set('database.connections.sqlite.busy_timeout', 5000);
config()->set('cache.default', 'database');
Illuminate\Support\Facades\DB::purge('sqlite');

$log = App\Models\EmailLog::findOrFail((int) $argv[3]);
$res = app(App\Services\EmailQuotaService::class)->reserveSlot($log, isOtp: false);
echo json_encode(['reserved' => $res['reserved'], 'reason' => $res['reason']]);
PHP;

            $scriptPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'menahem_worker_'.uniqid('', true).'.php';
            file_put_contents($scriptPath, $script);

            $processes = [];
            $pipesList = [];
            $basePath = base_path();

            foreach ($racingIds as $logId) {
                $cmd = [PHP_BINARY, $scriptPath, $basePath, $dbPath, (string) $logId];
                $proc = proc_open($cmd, [
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ], $pipes);
                $this->assertIsResource($proc);
                $processes[] = $proc;
                $pipesList[] = $pipes;
            }

            $reservedCount = 0;
            $rejectedCount = 0;

            foreach ($processes as $idx => $proc) {
                $stdout = stream_get_contents($pipesList[$idx][1]);
                $stderr = stream_get_contents($pipesList[$idx][2]);
                fclose($pipesList[$idx][1]);
                fclose($pipesList[$idx][2]);
                $exitCode = proc_close($proc);

                $this->assertSame(0, $exitCode, "Worker {$idx} failed: {$stderr}");
                $decoded = json_decode(trim((string) $stdout), true);
                $this->assertIsArray($decoded, "Invalid worker output: {$stdout}");

                if ($decoded['reserved'] === true) {
                    $reservedCount++;
                } else {
                    $rejectedCount++;
                }
            }

            @unlink($scriptPath);

            $this->assertSame(1, $reservedCount, 'Exactly one concurrent worker should win the 75th transactional slot.');
            $this->assertSame(2, $rejectedCount, 'Two concurrent workers should be blocked by the 75 transactional cap.');
        } finally {
            @unlink($dbPath);
        }
    }
}
