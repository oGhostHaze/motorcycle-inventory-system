<?php

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Livewire\Component;
use Livewire\WithPagination;

class ActivityLogs extends Component
{
    use Concerns\RequiresAdministrator;
    use WithPagination;

    public string $search = '';
    public string $actor = '';
    public string $action = '';
    public string $module = '';
    public string $from = '';
    public string $to = '';
    public ?int $selectedId = null;
    public bool $showDetails = false;

    public function updated($property): void
    {
        if (in_array($property, ['search', 'actor', 'action', 'module', 'from', 'to'])) {
            $this->resetPage();
        }
    }

    private function query()
    {
        $this->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d',
            'search' => 'string|max:190', 'actor' => 'nullable|integer', 'action' => 'string|max:100', 'module' => 'string|max:100']);
        if ($this->from !== '' && $this->to !== '' && $this->to < $this->from) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'The end date must be on or after the start date.']);
        }

        return ActivityLog::query()->with('user')
            ->when($this->search !== '', function ($query) {
                $query->where(fn ($q) => $q->whereLike('description', '%'.$this->search.'%')
                    ->orWhereLike('action', '%'.$this->search.'%')->orWhere('model_id', $this->search));
            })
            ->when($this->actor !== '', fn ($q) => $this->actor === '0' ? $q->whereNull('user_id') : $q->where('user_id', $this->actor))
            ->when($this->action !== '', fn ($q) => $q->where('action', $this->action))
            ->when($this->module !== '', fn ($q) => $q->whereLike('action', $this->module.'.%'))
            ->when($this->from !== '', fn ($q) => $q->where('created_at', '>=', \Carbon\Carbon::parse($this->from)->startOfDay()))
            ->when($this->to !== '', fn ($q) => $q->where('created_at', '<=', \Carbon\Carbon::parse($this->to)->endOfDay()))
            ->orderByDesc('id');
    }

    public function details(int $id): void
    {
        $this->requireAdministrator();
        ActivityLog::findOrFail($id);
        $this->selectedId = $id;
        $this->showDetails = true;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'actor', 'action', 'module', 'from', 'to');
        $this->resetPage();
    }

    public static function csvCell(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[\s\x00-\x1F]*[=+@-]/u', $value) ? "'".$value : $value;
    }

    public function export()
    {
        $this->requireAdministrator();
        $query = $this->query();

        return response()->streamDownload(function () use ($query) {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['Time (Asia/Manila)', 'Actor', 'Action', 'Record type', 'Record ID', 'Description', 'IP address']);
            foreach ($query->lazyByIdDesc(500) as $entry) {
                fputcsv($stream, array_map([self::class, 'csvCell'], [
                    $entry->created_at->format('Y-m-d H:i:s'), $entry->user?->name ?? 'System / deleted user',
                    $entry->action, class_basename($entry->model_type ?? ''), $entry->model_id,
                    $entry->description, $entry->ip_address,
                ]));
            }
            fclose($stream);
        }, 'activity-logs-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $actions = ActivityLog::select('action')->distinct()->orderBy('action')->pluck('action');

        return view('livewire.admin.activity-logs', [
            'entries' => $this->query()->paginate(25),
            'actors' => User::orderBy('name')->get(['id', 'name']),
            'actions' => $actions->map(fn ($value) => ['id' => $value, 'name' => $value]),
            'modules' => $actions->map(fn ($value) => explode('.', $value)[0])->unique()->sort()->map(fn ($value) => ['id' => $value, 'name' => ucfirst($value)])->values(),
            'selected' => $this->showDetails && $this->selectedId ? ActivityLog::with('user')->find($this->selectedId) : null,
        ]);
    }
}
