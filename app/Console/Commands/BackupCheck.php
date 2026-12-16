<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackups;
use Illuminate\Console\Command;

class BackupCheck extends Command
{
    protected $signature = 'backup:check';
    protected $description = 'Check database backup tools, storage, and maintenance heartbeat';

    public function handle(DatabaseBackups $backups): int
    {
        $issues = $backups->readiness();
        try {
            $backups->binary('restore');
        } catch (\RuntimeException $exception) {
            $issues[] = $exception->getMessage();
        }
        foreach ($issues as $issue) {
            $this->error($issue);
        }
        try {
            $heartbeat = $backups->heartbeat();
            if (!$heartbeat || time() - $heartbeat >= 300) {
                $this->warn('Maintenance cron has not checked in within five minutes.');
            }
        } catch (\Throwable $exception) {
            $this->warn('Maintenance heartbeat is unavailable.');
        }
        if (!$issues) {
            $this->info('Database backup and restore prerequisites are available.');
        }

        return $issues ? self::FAILURE : self::SUCCESS;
    }
}
