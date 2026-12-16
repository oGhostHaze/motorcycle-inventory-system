<?php

// Local-only, synthetic-data preview. Run: php -S 127.0.0.1:8099 tests/Browser/router.php
// No production accounts, database reads, or business mutations are used.
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Livewire\Component;
use Livewire\Livewire;

$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/build/')) {
    $asset = realpath($root.'/public'.$path);
    $build = realpath($root.'/public/build').DIRECTORY_SEPARATOR;
    if ($asset && str_starts_with($asset, $build) && is_file($asset)) {
        header('Content-Type: '.(str_ends_with($asset, '.css') ? 'text/css' : 'application/javascript'));
        readfile($asset);
        return;
    }
    http_response_code(404);
    return;
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$request = Request::capture();
$app->instance('request', $request);
$app->make(Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['app.debug' => false, 'debugbar.enabled' => false, 'session.driver' => 'file',
    'session.cookie' => 'responsive_preview_session', 'session.domain' => null, 'session.secure' => false, 'cache.default' => 'array',
    'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
Auth::setUser((new User)->forceFill(['id' => 900, 'name' => 'Responsive Tester', 'email' => 'responsive@example.test', 'role' => 'admin']));
View::addNamespace('responsive-browser', __DIR__);

class ResponsivePreview extends Component
{
    public string $search = '';
    public string $statusFilter = '';
    public bool $showModal = false;
    public string $name = 'Brake pads for a motorcycle with a deliberately long product name';
    public bool $reversed = false;

    public function save(): void
    {
        $this->validate(['name' => 'required|min:3']);
        $this->showModal = false;
    }

    public function render()
    {
        return view('responsive-browser::preview');
    }
}

Livewire::component('responsive-preview', ResponsivePreview::class);
Route::middleware('web')->get('/', function () {
    return Blade::render('<x-app-layout><livewire:responsive-preview /></x-app-layout>');
});

$app->handleRequest($request);
