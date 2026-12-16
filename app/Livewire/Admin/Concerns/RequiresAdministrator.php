<?php

namespace App\Livewire\Admin\Concerns;

trait RequiresAdministrator
{
    public function boot(): void
    {
        $this->requireAdministrator();
    }

    protected function requireAdministrator(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }
}
