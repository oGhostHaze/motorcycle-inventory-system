<div>
    <x-mary-header title="Activity Logs" subtitle="User actions and system events · Asia/Manila" separator class="responsive-mary-header">
        <x-slot:actions><x-mary-button label="Export filtered CSV" icon="o-document-arrow-down" wire:click="export" spinner="export" class="btn-outline" /></x-slot:actions>
    </x-mary-header>
    <x-responsive-filters id="activity-log-filters" :active="collect([$actor, $action, $module, $from, $to])->filter(fn ($v) => $v !== '')->count()" class="grid grid-cols-1 gap-4 mb-6 md:grid-cols-2 lg:grid-cols-4">
        <x-slot:search><x-mary-input label="Search" placeholder="Description, action, or record ID" wire:model.live.debounce.300ms="search" icon="o-magnifying-glass" /></x-slot:search>
        <x-mary-select label="Actor" wire:model.live="actor" :options="collect([['id' => '', 'name' => 'All actors'], ['id' => '0', 'name' => 'System / deleted user']])->concat($actors->map(fn ($u) => ['id' => (string) $u->id, 'name' => $u->name]))" />
        <x-mary-select label="Action" wire:model.live="action" :options="$actions" placeholder="All actions" placeholder-value="" />
        <x-mary-select label="Module" wire:model.live="module" :options="$modules" placeholder="All modules" placeholder-value="" />
        <x-mary-input label="From" type="date" wire:model.live="from" />
        <x-mary-input label="Through" type="date" wire:model.live="to" />
        <div class="flex items-end"><x-mary-button label="Clear filters" wire:click="clearFilters" class="btn-ghost" /></div>
    </x-responsive-filters>
    <div class="overflow-x-auto"><table class="table" data-mobile-cards>
        <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Record</th><th>Description</th><th>Details</th></tr></thead>
        <tbody>
            @forelse ($entries as $entry)
                <tr wire:key="activity-{{ $entry->id }}">
                    <td class="whitespace-nowrap">{{ $entry->created_at->format('M d, Y H:i:s') }}</td>
                    <td>{{ $entry->user?->name ?? 'System / deleted user' }}</td>
                    <td><span class="badge badge-outline">{{ $entry->action }}</span></td>
                    <td>{{ class_basename($entry->model_type ?? '') }} {{ $entry->model_id ? '#'.$entry->model_id : '' }}</td>
                    <td>{{ $entry->description }}</td>
                    <td><x-mary-button label="View" icon="o-eye" wire:click="details({{ $entry->id }})" class="btn-ghost btn-sm" /></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center py-8">No activity matches these filters.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="mt-4">{{ $entries->links() }}</div>
    <x-mary-modal wire:model="showDetails" title="Activity details" box-class="max-w-3xl">
        @if ($selected)
            <dl class="space-y-2 text-sm">
                <div><dt class="font-semibold">Action</dt><dd>{{ $selected->action }}</dd></div>
                <div><dt class="font-semibold">Description</dt><dd>{{ $selected->description }}</dd></div>
                <div><dt class="font-semibold">Actor & time</dt><dd>{{ $selected->user?->name ?? 'System / deleted user' }} · {{ $selected->created_at->format('M d, Y H:i:s') }}</dd></div>
                <div><dt class="font-semibold">IP address</dt><dd>{{ $selected->ip_address ?? 'Console / unavailable' }}</dd></div>
                <div><dt class="font-semibold">Browser / device</dt><dd class="break-words">{{ $selected->user_agent ?? 'Console / unavailable' }}</dd></div>
            </dl>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-5">
                @foreach (['old_values' => 'Before', 'new_values' => 'After'] as $field => $label)
                    <div class="min-w-0"><h3 class="font-semibold mb-2">{{ $label }}</h3><pre class="text-xs whitespace-pre-wrap break-words p-3 bg-base-200 rounded-lg">{{ json_encode($selected->$field ?: new stdClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                @endforeach
            </div>
        @else
            <p>This activity record is no longer retained.</p>
        @endif
        <x-slot:actions><x-mary-button label="Close" @click="$wire.showDetails = false" /></x-slot:actions>
    </x-mary-modal>
</div>
