<?php

namespace App\Console\Commands;

use App\Models\DatabaseBackup;
use App\Services\DatabaseBackups;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RestoreDatabaseBackup extends Command
{
    protected $signature = 'backup:restore {backup : Backup ID} {--confirm-database= : Exact active database name} {--force : Confirm replacement of all active database content}';
    protected $description = 'Restore a verified backup after maintenance mode and a successful pre-restore backup';

    public function handle(DatabaseBackups $backups): int
    {
        if (!$this->option('force') || $this->option('confirm-database') !== DB::connection()->getDatabaseName()) {
            $this->error('Restore refused. Supply --force and --confirm-database with the exact active database name.');

            return self::FAILURE;
        }
        try {
            $source = DatabaseBackup::findOrFail($this->argument('backup'));
            $backups->restore($source, $this->option('confirm-database'));
            $this->info('Database restored. Verify the application before resuming normal operations.');

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error('Restore failed. Check maintenance mode and the pre-restore backup before recovery.');

            return self::FAILURE;
        }
    }
}
