<?php

namespace App\Http\Controllers;

use App\Models\DatabaseBackup;
use App\Services\Audit;
use App\Services\DatabaseBackups;

class BackupDownloadController extends Controller
{
    public function __invoke(DatabaseBackup $backup, DatabaseBackups $service)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
        try {
            [$path, $stream] = $service->locked(function () use ($service, $backup) {
                $path = $service->verify($backup);
                $stream = fopen($path, 'rb');
                if (!$stream) {
                    throw new \RuntimeException('The backup file cannot be opened.');
                }

                return [$path, $stream];
            });
        } catch (\RuntimeException $exception) {
            abort(409, $exception->getMessage());
        }
        try {
            app(Audit::class)->record('backup.downloaded', $backup, 'Downloaded a database backup');
        } catch (\Throwable $exception) {
            fclose($stream);
            throw $exception;
        }

        return response()->streamDownload(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, basename($path), ['Content-Type' => 'application/gzip', 'Cache-Control' => 'private, no-store']);
    }
}
