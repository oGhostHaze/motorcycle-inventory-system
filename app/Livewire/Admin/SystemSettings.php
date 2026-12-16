<?php

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\DatabaseBackup;
use App\Services\Settings;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Mary\Traits\Toast;

class SystemSettings extends Component
{
    use Concerns\RequiresAdministrator;
    use Toast;

    public array $values = [];
    public bool $showRetentionConfirmation = false;
    #[Locked]
    public array $pendingRetention = [];
    #[Locked]
    public array $retentionImpact = [];

    public function mount(Settings $settings): void
    {
        $this->values = $settings->all();
    }

    public function save(string $section): void
    {
        $this->requireAdministrator();
        $keys = Settings::SECTIONS[$section] ?? abort(422);
        $values = array_intersect_key($this->values, array_flip($keys));
        $rules = [];
        foreach ($keys as $key) {
            $rules['values.'.$key] = Settings::RULES[$key];
        }
        $this->validate($rules);
        $settings = app(Settings::class);
        if ($section === 'retention' && (
            (int) $values['activity_retention_months'] < (int) $settings->get('activity_retention_months') ||
            (int) $values['backup_keep_count'] < (int) $settings->get('backup_keep_count')
        )) {
            $this->pendingRetention = $values;
            $cutoff = now()->subMonthsNoOverflow((int) $values['activity_retention_months']);
            $this->retentionImpact = [
                'cutoff' => $cutoff->format('M d, Y H:i'),
                'logs' => ActivityLog::where('created_at', '<', $cutoff)->count(),
                'backups' => max(0, DatabaseBackup::where('status', 'completed')->count() - (int) $values['backup_keep_count']),
            ];
            $this->showRetentionConfirmation = true;

            return;
        }
        $settings->saveSection($section, $values);
        $this->success('Settings saved.');
    }

    public function confirmRetention(): void
    {
        $this->requireAdministrator();
        abort_unless($this->showRetentionConfirmation && $this->pendingRetention, 422);
        app(Settings::class)->saveSection('retention', $this->pendingRetention);
        $this->reset('pendingRetention', 'retentionImpact', 'showRetentionConfirmation');
        $this->success('Retention settings saved. Cleanup follows the displayed maintenance rules.');
    }

    public function render()
    {
        return view('livewire.admin.system-settings');
    }
}
