<?php

// Opt-in integration check. Creates and drops ONLY its own randomly named test database.
// Run: php tests/Integration/verify-backup.php --run
use App\Models\DatabaseBackup;
use App\Models\User;
use App\Services\DatabaseBackups;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

if (!in_array('--run', $argv, true)) {
    fwrite(STDERR, "This integration check requires --run and MySQL database-creation privileges.\n");
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2))->safeLoad();
if (!in_array($_ENV['DB_CONNECTION'] ?? '', ['mysql', 'mariadb']) || !empty($_ENV['DB_URL'])) {
    throw new RuntimeException('This check requires a MySQL/MariaDB connection.');
}
$database = 'codex_backup_verification_'.bin2hex(random_bytes(5));
$runtime = dirname(__DIR__, 2).'/storage/framework/testing/'.$database;
// Connect to the server WITHOUT selecting any existing database.
$server = new PDO('mysql:host='.($_ENV['DB_HOST'] ?? '127.0.0.1').';port='.($_ENV['DB_PORT'] ?? 3306),
    $_ENV['DB_USERNAME'] ?? 'root', $_ENV['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
foreach (['DB_DATABASE' => $database, 'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
    'APP_MAINTENANCE_DRIVER' => 'file', 'APP_CONFIG_CACHE' => $runtime.'/unused-config-cache.php'] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv($key.'='.$value);
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'logs', 'app/private'] as $directory) {
    mkdir($runtime.'/'.$directory, 0700, true);
}
$app->useStoragePath($runtime);
$app->make(Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['filesystems.disks.backups.root' => $runtime.'/backups']);
Storage::forgetDisk('backups');
$status = 1;
try {
    if (DB::connection()->getDatabaseName() !== $database) {
        throw new RuntimeException('Isolated connection guard failed.');
    }
    Artisan::call('migrate', ['--force' => true]);
    $admin = User::factory()->create(['name' => 'Backup Integration Original', 'role' => 'admin']);
    Auth::setUser($admin);
    $tables = collect(Schema::getTables())->pluck('name')->sort()->values()->all();
    $service = app(DatabaseBackups::class);
    $backup = $service->request();
    $service->processNext();
    $backup->refresh();
    if ($backup->status !== 'completed' || !is_file($service->verify($backup))) {
        throw new RuntimeException('A verified backup was not produced.');
    }
    $admin->update(['name' => 'Changed after backup']);
    $service->restore($backup, $database);
    if (User::findOrFail($admin->id)->name !== 'Backup Integration Original') {
        throw new RuntimeException('Restored records did not match the snapshot.');
    }
    if ($tables !== collect(Schema::getTables())->pluck('name')->sort()->values()->all()) {
        throw new RuntimeException('Restored schema did not match the snapshot.');
    }
    if (DatabaseBackup::where('status', 'completed')->count() < 2) {
        throw new RuntimeException('The pre-restore safety backup metadata was not retained.');
    }
    if (app()->isDownForMaintenance()) {
        throw new RuntimeException('Maintenance mode was not released after successful restore.');
    }
    echo "PASS: native MySQL dump, compression, checksum, isolated restore, schema/data comparison, and safety backup.\n";
    $status = 0;
} catch (Throwable $exception) {
    fwrite(STDERR, 'FAIL: '.$exception->getMessage()."\n");
} finally {
    // The application database was never used for schema, data, or restore operations.
    if ($app->isDownForMaintenance()) {
        Artisan::call('up');
    }
    DB::purge();
    if (preg_match('/^codex_backup_verification_[a-f0-9]{10}$/D', $database)) {
        $server->exec('DROP DATABASE `'.$database.'`');
    }
    $diskRoot = realpath(Storage::disk('backups')->path(''));
    if ($diskRoot && str_starts_with($diskRoot, realpath($runtime).DIRECTORY_SEPARATOR)) {
        Storage::disk('backups')->deleteDirectory('');
    }
}
exit($status);
