<?php

// Reuse the isolated preview server with a persistent SQLite fixture, never the application's database.
// Run: php -S 127.0.0.1:8099 -t public tests/Browser/admin-router.php
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/build/')) {
    $file = realpath($root.'/public'.$path);
    if ($file && str_starts_with($file, realpath($root.'/public/build').DIRECTORY_SEPARATOR) && is_file($file)) {
        header('Content-Type: '.(str_ends_with($file, '.css') ? 'text/css' : 'application/javascript'));
        readfile($file);
        return;
    }
    http_response_code(404);
    return;
}
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->safeLoad();
$fixture = $root.'/storage/framework/testing/admin-preview.sqlite';
if (!is_dir(dirname($fixture))) {
    mkdir(dirname($fixture), 0700, true);
}
$new = !file_exists($fixture);
if ($new) {
    touch($fixture);
}
foreach (['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $fixture, 'DB_URL' => '', 'APP_ENV' => 'testing',
    'CACHE_STORE' => 'array', 'APP_CONFIG_CACHE' => dirname($fixture).'/unused-config-cache.php'] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv($key.'='.$value);
}
$app = require $root.'/bootstrap/app.php';
$request = Request::capture();
$app->instance('request', $request);
$app->make(Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['app.debug' => true, 'debugbar.enabled' => false, 'cache.default' => 'array',
    'database.default' => 'sqlite', 'database.connections.sqlite.database' => $fixture,
    'session.driver' => 'file', 'session.cookie' => 'admin_preview_session', 'session.domain' => null,
    'session.secure' => false, 'filesystems.disks.backups.root' => storage_path('framework/testing/admin-preview-backups')]);
DB::purge();
if ($new) {
    Artisan::call('migrate', ['--force' => true]);
    $admin = User::factory()->create(['name' => 'Preview Administrator', 'email' => 'preview@example.test', 'role' => 'admin']);
    Auth::setUser($admin);
    app(\App\Services\Settings::class)->saveSection('business', [
        'business_name' => 'Farmview Preview', 'business_address' => 'Synthetic test address',
        'business_email' => 'preview@example.test', 'business_phone' => '',
    ]);
} else {
    Auth::setUser(User::where('email', 'preview@example.test')->firstOrFail());
}
if (!\App\Models\DatabaseBackup::exists()) {
    $backup = \App\Models\DatabaseBackup::create(['requested_by' => auth()->id(), 'status' => 'completed', 'completed_at' => now()]);
    $name = 'backup-'.$backup->id.'-'.\Illuminate\Support\Str::uuid().'.sql.gz';
    $bytes = gzencode('-- Synthetic preview artifact; no application data');
    \Illuminate\Support\Facades\Storage::disk('backups')->put($name, $bytes);
    $backup->update(['path' => $name, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]);
    \App\Models\DatabaseBackup::create(['requested_by' => auth()->id(), 'status' => 'failed', 'error' => 'Synthetic example: export did not complete.']);
}
$app->handleRequest($request);
