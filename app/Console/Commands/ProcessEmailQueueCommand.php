<?php

namespace App\Console\Commands;

use App\Services\EmailDispatchService;
use App\Services\EmailQuotaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ProcessEmailQueueCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'emails:process-queue';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Safely recover stale email sends and process queued emails in-process (Hostinger cron compatible)';

    /**
     * Execute the console command.
     */
    public function handle(EmailQuotaService $quotaService, EmailDispatchService $dispatchService): int
    {
        $cacheDriver = (string) config('cache.default', 'database');
        $canLock = $cacheDriver !== 'database' || Schema::hasTable('cache_locks');

        $runner = function () use ($quotaService, $dispatchService): int {
            $recovered = $quotaService->recoverStaleSendingRecords();
            if ($recovered > 0) {
                $this->info("Recovered {$recovered} stale sending email record(s) to uncertain.");
            }

            $orphaned = $dispatchService->recoverOrphanedPendingEmails();
            if ($orphaned > 0) {
                $this->info("Re-queued {$orphaned} orphaned pending email record(s).");
            }

            $exitCode = Artisan::call('queue:work', [
                'connection' => 'database',
                '--stop-when-empty' => true,
                '--max-time' => 50,
                '--tries' => 10,
                '--timeout' => 60,
            ]);

            $this->output->write(Artisan::output());

            return $exitCode;
        };

        if ($canLock) {
            $lock = Cache::lock('emails_process_queue_runner', 55);
            if (! $lock->get()) {
                $this->line('Email queue runner is already active; skipping.');

                return self::SUCCESS;
            }

            try {
                return $runner();
            } finally {
                $lock->release();
            }
        }

        return $runner();
    }
}
