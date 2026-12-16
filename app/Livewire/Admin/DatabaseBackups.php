<?php

namespace App\Livewire\Admin;

use App\Models\DatabaseBackup;
use App\Services\DatabaseBackups as BackupService;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

class DatabaseBackups extends Component
{
    use Concerns\RequiresAdministrator;
    use WithPagination;
    use Toast;

    public bool $showDelete = false;
    #[Locked]
    public ?int $deleteId = null;

    public function createBackup(): void
    {
        $this->requireAdministrator();
        try {
            app(BackupService::class)->request();
            $this->resetPage();
            $this->success('Backup requested. Maintenance normally starts it within one minute.');
        } catch (\RuntimeException $exception) {
            $this->error($exception->getMessage());
        }
    }

    public function confirmDelete(int $id): void
    {
        $this->requireAdministrator();
        DatabaseBackup::findOrFail($id);
        $this->deleteId = $id;
        $this->showDelete = true;
    }

    public function deleteBackup(): void
    {
        $this->requireAdministrator();
        abort_unless($this->showDelete && $this->deleteId, 422);
        try {
            $service = app(BackupService::class);
            $service->locked(fn () => $service->delete(DatabaseBackup::findOrFail($this->deleteId)));
            $this->reset('showDelete', 'deleteId');
            $this->success('Backup deleted.');
        } catch (\RuntimeException $exception) {
            $this->error($exception->getMessage());
        }
    }

    public function render()
    {
        $service = app(BackupService::class);
        $issues = $service->readiness();
        try {
            $heartbeat = $service->heartbeat();
        } catch (\Throwable $exception) {
            $heartbeat = null;
        }

        return view('livewire.admin.database-backups', [
            'backups' => DatabaseBackup::with('requester')->latest('id')->paginate(15),
            'issues' => $issues, 'heartbeat' => $heartbeat,
            'cronHealthy' => $heartbeat && time() - $heartbeat < 300,
            'busy' => DatabaseBackup::whereIn('status', ['pending', 'running'])->exists(),
            'keepCount' => app(\App\Services\Settings::class)->get('backup_keep_count'),
        ]);
    }
}
