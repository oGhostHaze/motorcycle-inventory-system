<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([
            \Illuminate\Auth\Events\Login::class => 'auth.login',
            \Illuminate\Auth\Events\Logout::class => 'auth.logout',
            \Illuminate\Auth\Events\Failed::class => 'auth.failed',
            \Illuminate\Auth\Events\PasswordReset::class => 'auth.password_reset',
        ] as $event => $action) {
            \Illuminate\Support\Facades\Event::listen($event, function ($event) use ($action) {
                try {
                    $entry = app(\App\Services\Audit::class)->record($action, $event->user ?? null);
                    if ($action === 'auth.login' || $action === 'auth.logout' || $action === 'auth.password_reset') {
                        $entry->update(['user_id' => $event->user?->id]);
                    }
                } catch (\Throwable $exception) {
                    // Authentication must remain available if the audit store is unavailable.
                    \Illuminate\Support\Facades\Log::error('Authentication audit unavailable', ['action' => $action]);
                }
            });
        }
    }
}
