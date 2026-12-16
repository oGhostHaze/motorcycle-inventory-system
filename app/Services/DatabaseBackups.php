<?php

namespace App\Services;

use App\Models\DatabaseBackup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class DatabaseBackups
{
    public function root(): string
    {
        $root = Storage::disk('backups')->path('');
        if (!is_dir($root) && !mkdir($root, 0700, true) && !is_dir($root)) {
            throw new \RuntimeException('Cannot create the private backup directory.');
        }
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? public_path();
        if ($documentRoot && realpath($documentRoot)) {
            $public = strtolower(str_replace('\\', '/', realpath($documentRoot)));
            $private = strtolower(str_replace('\\', '/', realpath($root)));
            if ($private === $public || str_starts_with($private, $public.'/')) {
                throw new \RuntimeException('Backup storage must be outside the web document root.');
            }
        }

        return rtrim($root, '/\\').DIRECTORY_SEPARATOR;
    }

    public function binary(string $kind): string
    {
        $configured = config("backups.{$kind}_binary");
        $path = is_file($configured) ? $configured : (new ExecutableFinder)->find($configured);
        if (!$path || !is_file($path)) {
            throw new \RuntimeException("The {$kind} database tool is not available. Configure BACKUP_".strtoupper($kind).'_BINARY.');
        }

        return $path;
    }

    public function readiness(): array
    {
        $issues = [];
        try {
            $root = $this->root();
            if (!is_writable($root)) {
                $issues[] = 'Private backup storage is not writable.';
            }
            if (disk_free_space($root) < config('backups.minimum_free_bytes')) {
                $issues[] = 'Less than 100 MB of free backup storage remains.';
            }
            $this->binary('dump');
        } catch (\Throwable $exception) {
            $issues[] = $exception->getMessage();
        }
        if (!function_exists('proc_open')) {
            $issues[] = 'PHP process execution (proc_open) is unavailable.';
        }
        if (!function_exists('gzopen')) {
            $issues[] = 'PHP gzip support is unavailable.';
        }
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'])) {
            $issues[] = 'Database backups require MySQL or MariaDB.';
        }

        return $issues;
    }

    public function heartbeat(): ?int
    {
        $file = $this->root().'heartbeat';

        return is_file($file) ? (int) file_get_contents($file) : null;
    }

    public function locked(callable $operation): mixed
    {
        $handle = fopen($this->root().'.operation.lock', 'c');
        if (!$handle || !flock($handle, LOCK_EX | LOCK_NB)) {
            if ($handle) {
                fclose($handle);
            }
            throw new \RuntimeException('Another backup or restore operation is running.');
        }
        try {
            return $operation();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function request(): DatabaseBackup
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        if ($issues = $this->readiness()) {
            throw new \RuntimeException(implode(' ', $issues));
        }

        return $this->locked(function () {
            if (DatabaseBackup::whereIn('status', ['pending', 'running'])->exists()) {
                throw new \RuntimeException('A backup is already pending or running.');
            }

            return DB::transaction(function () {
                $backup = DatabaseBackup::create(['requested_by' => auth()->id(), 'status' => 'pending']);
                app(Audit::class)->record('backup.requested', $backup, 'Requested a manual database backup');

                return $backup;
            });
        });
    }

    public function processNext(): ?DatabaseBackup
    {
        return $this->locked(function () {
            file_put_contents($this->root().'heartbeat', (string) time(), LOCK_EX);
            if (app()->isDownForMaintenance()) {
                return null;
            }
            // Holding the filesystem lock proves no previous process is still running.
            foreach (DatabaseBackup::where('status', 'running')->get() as $interrupted) {
                $interrupted->update(['status' => 'interrupted', 'error' => 'The previous process stopped before completion.']);
                app(Audit::class)->record('backup.interrupted', $interrupted);
            }
            foreach (array_merge(glob($this->root().'*.partial') ?: [], glob($this->root().'*.credentials') ?: []) as $partial) {
                unlink($partial);
            }
            $backup = DatabaseBackup::where('status', 'pending')->oldest('id')->first();
            if ($backup) {
                $this->perform($backup);
            }

            return $backup;
        });
    }

    protected function clientOptions(): string
    {
        $config = DB::connection()->getConfig();
        $file = $this->root().Str::uuid().'.credentials';
        $quote = fn ($value) => '"'.str_replace(["\\", '"', "\n", "\r"], ["\\\\", '\\"', '\\n', '\\r'], (string) $value).'"';
        $options = ['user' => $config['username'] ?? '', 'password' => $config['password'] ?? '',
            'host' => $config['host'] ?? '127.0.0.1', 'port' => $config['port'] ?? 3306];
        if (!empty($config['unix_socket'])) {
            $options['socket'] = $config['unix_socket'];
        }
        $contents = "[client]\n";
        foreach ($options as $key => $value) {
            $contents .= $key.'='.$quote($value)."\n";
        }
        if (file_put_contents($file, $contents, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write private database client configuration.');
        }
        chmod($file, 0600);

        return $file;
    }

    protected function perform(DatabaseBackup $backup, bool $prune = true): void
    {
        $partial = $this->root().$backup->id.'-'.Str::uuid().'.partial';
        $name = 'backup-'.$backup->id.'-'.Str::uuid().'.sql.gz';
        $final = $this->root().$name;
        $credentials = null;
        $gzip = null;
        $process = null;
        try {
            if ($issues = $this->readiness()) {
                throw new \RuntimeException(implode(' ', $issues));
            }
            $backup->update(['status' => 'running', 'started_at' => now(), 'error' => null]);
            $this->assertTransactionalTables();
            $credentials = $this->clientOptions();
            $gzip = gzopen($partial, 'wb6');
            if (!$gzip) {
                throw new \RuntimeException('Cannot create backup file.');
            }
            chmod($partial, 0600);
            $process = new Process([
                $this->binary('dump'), '--defaults-extra-file='.$credentials,
                '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--hex-blob',
                '--triggers', '--routines', '--events', '--', DB::connection()->getDatabaseName(),
            ]);
            $process->setTimeout(config('backups.timeout'));
            $bytes = 0;
            $process->start(function ($type, $data) use ($gzip, &$bytes) {
                if ($type === Process::OUT) {
                    if (gzwrite($gzip, $data) !== strlen($data)) {
                        throw new \RuntimeException('Backup storage write failed.');
                    }
                    $bytes += strlen($data);
                }
            });
            while ($process->isRunning()) {
                $process->checkTimeout();
                $process->clearOutput();
                $process->clearErrorOutput();
                usleep(50000);
            }
            if (!$process->isSuccessful() || !$bytes) {
                throw new \RuntimeException('Database export failed. Check database tool permissions and connection settings.');
            }
            gzclose($gzip);
            $gzip = null;
            if (!rename($partial, $final)) {
                throw new \RuntimeException('Cannot finalize backup file.');
            }
            DB::transaction(function () use ($backup, $name, $final) {
                $backup->update(['status' => 'completed', 'path' => $name, 'size' => filesize($final),
                    'sha256' => hash_file('sha256', $final), 'completed_at' => now()]);
                app(Audit::class)->record('backup.completed', $backup, 'Database backup completed', null,
                    ['size' => $backup->size, 'sha256' => $backup->sha256]);
            });
        } catch (\Throwable $exception) {
            if ($process instanceof Process && $process->isRunning()) {
                $process->stop(0);
            }
            if (is_resource($gzip)) {
                gzclose($gzip);
            }
            foreach ([$partial, $final] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            $message = $exception instanceof \Symfony\Component\Process\Exception\ProcessTimedOutException
                ? 'Database export exceeded its time limit.' : 'Database export failed. Check readiness, storage, and database permissions.';
            $backup->update(['status' => 'failed', 'error' => $message]);
            app(Audit::class)->record('backup.failed', $backup, $message);
            throw new \RuntimeException($message);
        } finally {
            if ($credentials && is_file($credentials)) {
                unlink($credentials);
            }
        }
        // Cleanup failure must not turn a valid backup into a failed backup.
        if ($prune) {
            $this->prune();
        }
    }

    public function artifact(DatabaseBackup $backup): string
    {
        if (!preg_match('/^backup-\d+-[a-f0-9-]{36}\.sql\.gz$/D', $backup->path ?? '')) {
            throw new \RuntimeException('Invalid backup artifact reference.');
        }
        $path = $this->root().$backup->path;
        if (!is_file($path) || is_link($path)) {
            throw new \RuntimeException('The backup file is missing.');
        }

        return $path;
    }

    protected function assertTransactionalTables(): void
    {
        if (DB::select("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB'", [DB::connection()->getDatabaseName()])) {
            throw new \RuntimeException('Consistent live backups require InnoDB tables.');
        }
    }

    public function verify(DatabaseBackup $backup): string
    {
        if ($backup->status !== 'completed') {
            throw new \RuntimeException('This backup is not available.');
        }
        $path = $this->artifact($backup);
        if (!hash_equals($backup->sha256 ?? '', hash_file('sha256', $path))) {
            throw new \RuntimeException('The backup checksum does not match.');
        }

        return $path;
    }

    public function exists(DatabaseBackup $backup): bool
    {
        try {
            $this->artifact($backup);

            return true;
        } catch (\RuntimeException $exception) {
            return false;
        }
    }

    public function delete(DatabaseBackup $backup): void
    {
        if (!in_array($backup->status, ['completed', 'failed', 'interrupted', 'missing'])) {
            throw new \RuntimeException('This backup cannot be deleted in its current state.');
        }
        DB::transaction(function () use ($backup) {
            app(Audit::class)->record('backup.deleted', $backup, 'Deleted database backup artifact');
            if ($backup->path) {
                try {
                    $path = $this->artifact($backup);
                } catch (\RuntimeException $exception) {
                    if ($exception->getMessage() !== 'The backup file is missing.') {
                        throw $exception;
                    }
                    $path = null;
                }
                if ($path && !unlink($path)) {
                    throw new \RuntimeException('Cannot delete the backup file.');
                }
            }
            $backup->update(['status' => 'deleted']);
        });
    }

    public function prune(): int
    {
        $keep = (int) app(Settings::class)->get('backup_keep_count');
        $count = 0;
        $retained = 0;
        foreach (DatabaseBackup::where('status', 'completed')->orderByDesc('completed_at')->orderByDesc('id')->get() as $backup) {
            try {
                $this->artifact($backup);
            } catch (\RuntimeException $exception) {
                $backup->update(['status' => 'missing', 'error' => 'The backup artifact is unavailable.']);
                app(Audit::class)->record('backup.missing', $backup);
                continue;
            }
            if (++$retained > $keep) {
                $this->delete($backup);
                $count++;
            }
        }

        return $count;
    }

    public function restore(DatabaseBackup $source, string $confirmation): void
    {
        if ($confirmation !== DB::connection()->getDatabaseName()) {
            throw new \RuntimeException('The confirmation must match the active database name.');
        }
        $this->locked(function () use ($source) {
            $path = $this->verify($source);
            $this->binary('restore');
            if ($issues = $this->readiness()) {
                throw new \RuntimeException(implode(' ', $issues));
            }
            app(Audit::class)->record('backup.restore_started', $source, 'Started an administrator database restoration');
            $wasDown = app()->isDownForMaintenance();
            if (!$wasDown) {
                \Illuminate\Support\Facades\Artisan::call('down', ['--retry' => 60]);
            }
            $credentials = null;
            $stream = null;
            try {
                $safety = DatabaseBackup::create(['status' => 'pending']);
                $this->perform($safety, false);
                $credentials = $this->clientOptions();
                // Process input accepts a stream; PHP's compression wrapper avoids loading the SQL into memory.
                $stream = fopen('compress.zlib://'.$path, 'rb');
                if (!$stream) {
                    throw new \RuntimeException('Cannot read the compressed database backup.');
                }
                $process = new Process([$this->binary('restore'), '--defaults-extra-file='.$credentials,
                    '--binary-mode', '--', DB::connection()->getDatabaseName()]);
                $process->setInput($stream)->setTimeout(config('backups.timeout'))->disableOutput();
                $process->run();
                if (!$process->isSuccessful()) {
                    throw new \RuntimeException('Database import failed. Maintenance mode remains enabled. Use the pre-restore backup to recover.');
                }
                DB::purge();
                \Illuminate\Support\Facades\Cache::forget('system-settings.v1');
                DatabaseBackup::whereIn('status', ['pending', 'running'])->update([
                    'status' => 'interrupted', 'error' => 'Request interrupted by database restoration.',
                ]);
                // Retain the safety backup's metadata even though its row was replaced by the older dump.
                DatabaseBackup::updateOrCreate(['path' => $safety->path], \Illuminate\Support\Arr::except($safety->getAttributes(), ['id']));
                // A dump contains its own "running" row, before completion metadata was written.
                DatabaseBackup::updateOrCreate(['path' => $source->path], \Illuminate\Support\Arr::except($source->getAttributes(), ['id']));
                app(Audit::class)->record('backup.restored', null, 'Restored a database backup', null,
                    ['backup_id' => $source->id, 'target_database' => DB::connection()->getDatabaseName()]);
                if (!$wasDown) {
                    \Illuminate\Support\Facades\Artisan::call('up');
                }
            } catch (\Throwable $exception) {
                try {
                    app(Audit::class)->record('backup.restore_failed', null, 'Database restoration did not complete; maintenance mode remains enabled');
                } catch (\Throwable $auditFailure) {
                    \Illuminate\Support\Facades\Log::error('Database restore and its audit record failed. Maintenance mode remains enabled.');
                }
                throw $exception;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                if ($credentials && is_file($credentials)) {
                    unlink($credentials);
                }
            }
        });
    }
}
