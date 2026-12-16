<?php

namespace App\Console\Commands;

use App\Services\Audit;
use App\Services\DatabaseBackups;
use Illuminate\Console\Command;

class AdminMaintenance extends Command
{
    protected $signature = 'admin:maintenance';
    protected $description = 'Process one manually requested backup and prune expired activity logs once daily';

    public function handle(DatabaseBackups $backups, Audit $audit): int
    {
        $failed = false;
        try {
            $backup = $backups->processNext();
            $this->info($backup ? "Backup #{$backup->id}: {$backup->status}" : 'Maintenance heartbeat updated; no backup requested.');
        } catch (\RuntimeException $exception) {
            $this->error($exception->getMessage());
            $failed = true;
        }
        try {
            $backups->locked(function () use ($backups, $audit) {
                if (app()->isDownForMaintenance()) {
                    return;
                }
                $marker = $backups->root().'last-log-prune';
                $today = now()->toDateString();
                if (!is_file($marker) || trim(file_get_contents($marker)) !== $today) {
                    $this->info('Expired activity records removed: '.$audit->prune());
                    file_put_contents($marker, $today, LOCK_EX);
                }
            });
        } catch (\Throwable $exception) {
            $this->error('Daily cleanup did not complete. Check storage and database availability.');
            $failed = true;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
