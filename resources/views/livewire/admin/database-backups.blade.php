<div wire:poll.5s.visible>
    <x-mary-header title="Database Backup" subtitle="Manual backups · private server storage" separator class="responsive-mary-header">
        <x-slot:actions><x-mary-button label="Create backup" icon="o-server" wire:click="createBackup" spinner="createBackup" class="btn-primary" :disabled="count($issues) > 0 || $busy" /></x-slot:actions>
    </x-mary-header>
    <div class="space-y-4 mb-6">
        @foreach ($issues as $issue)<x-mary-alert :title="$issue" icon="o-exclamation-triangle" class="alert-error" />@endforeach
        @if (!$cronHealthy)
            <x-mary-alert title="Maintenance cron has not checked in within five minutes." description="A requested backup will wait until the hosting cron command runs. Check the hPanel cron output." icon="o-clock" class="alert-warning" />
        @endif
        <p class="text-sm text-base-content/70">The latest {{ $keepCount }} successful backups are retained. Cleanup runs after a successful backup. Database backups do not include product images, application files, or your application key.</p>
    </div>
    <div class="overflow-x-auto"><table class="table" data-mobile-cards>
        <thead><tr><th>Requested</th><th>By</th><th>Status</th><th>Size</th><th>Completed</th><th>Actions</th></tr></thead>
        <tbody>
            @forelse ($backups as $backup)
                @php
                    $missing = $backup->status === 'completed' && !app(\App\Services\DatabaseBackups::class)->exists($backup);
                    $status = $missing ? 'missing' : $backup->status;
                @endphp
                <tr wire:key="backup-{{ $backup->id }}">
                    <td>{{ $backup->created_at->format('M d, Y H:i') }}<div class="text-xs text-base-content/60">#{{ $backup->id }}</div></td>
                    <td>{{ $backup->requester?->name ?? 'System / deleted user' }}</td>
                    <td><span class="badge {{ $status === 'completed' ? 'badge-success' : (in_array($status, ['failed', 'missing', 'interrupted']) ? 'badge-error' : 'badge-outline') }}">{{ ucfirst($status) }}</span>@if ($backup->error)<p class="mt-2 text-sm">{{ $backup->error }}</p>@endif</td>
                    <td>{{ $backup->size ? number_format($backup->size / 1048576, 2).' MB' : '—' }}</td>
                    <td>{{ $backup->completed_at?->format('M d, Y H:i') ?? '—' }}</td>
                    <td><div class="flex flex-wrap gap-2">
                        @if ($status === 'completed')<x-mary-button label="Download" icon="o-arrow-down-tray" :link="route('admin.backup.download', $backup)" class="btn-outline btn-sm" external />@endif
                        @if (in_array($status, ['completed', 'failed', 'missing', 'interrupted']))<x-mary-button label="Delete" icon="o-trash" wire:click="confirmDelete({{ $backup->id }})" class="btn-ghost btn-sm text-error" />@endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center py-8">No backups yet. Create your first backup when readiness checks pass.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="mt-4">{{ $backups->links() }}</div>
    <x-mary-modal wire:model="showDelete" title="Delete this backup?">
        <p>This permanently removes the server copy of backup #{{ $deleteId }}. Download a copy first if you need to keep it.</p>
        <x-slot:actions><x-mary-button label="Cancel" @click="$wire.showDelete = false" /><x-mary-button label="Delete backup" wire:click="deleteBackup" class="btn-error" spinner="deleteBackup" /></x-slot:actions>
    </x-mary-modal>
</div>
