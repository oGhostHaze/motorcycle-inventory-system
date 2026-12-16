<div class="space-y-6">
    <x-mary-header title="System Settings" subtitle="Business details, sales defaults, and data retention" separator class="responsive-mary-header" />
    <x-mary-card title="Business details" subtitle="Used on navigation and printed invoices">
        <form wire:submit="save('business')" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-mary-input label="Business name" wire:model="values.business_name" />
                <x-mary-input label="Email" type="email" wire:model="values.business_email" />
                <x-mary-input label="Phone" wire:model="values.business_phone" />
                <x-mary-textarea label="Business address" wire:model="values.business_address" rows="2" />
            </div>
            <x-mary-button label="Save business details" type="submit" class="btn-primary" spinner="save" />
        </form>
    </x-mary-card>
    <x-mary-card title="Sales & receipts" subtitle="PHP (₱) currency · Asia/Manila timezone">
        <form wire:submit="save('sales')" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-mary-input label="Default tax rate (%)" wire:model="values.pos_tax_percent" type="number" min="0" max="100" step="0.01" hint="Applies to new sales. Existing and held-sale amounts are preserved." />
                <x-mary-input label="Receipt heading" wire:model="values.receipt_heading" />
            </div>
            <x-mary-textarea label="Receipt footer" wire:model="values.receipt_footer" rows="3" />
            <x-mary-button label="Save sales defaults" type="submit" class="btn-primary" spinner="save" />
        </form>
    </x-mary-card>
    <x-mary-card title="Data retention" subtitle="Choose how much history stays on this server">
        <form wire:submit="save('retention')" class="space-y-4">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-mary-input label="Activity logs to retain (months)" wire:model="values.activity_retention_months" type="number" min="1" max="24" hint="Daily maintenance removes older logs using calendar-month boundaries." />
                <x-mary-input label="Successful backups to retain" wire:model="values.backup_keep_count" type="number" min="1" max="100" hint="Cleanup runs only after a new backup succeeds. Backup creation is manual." />
            </div>
            <x-mary-button label="Save retention settings" type="submit" class="btn-primary" spinner="save" />
        </form>
    </x-mary-card>
    <x-mary-modal wire:model="showRetentionConfirmation" title="Reduce retained history?">
        <p>Daily maintenance will remove activity logs before <strong>{{ $retentionImpact['cutoff'] ?? '' }}</strong> (currently {{ $retentionImpact['logs'] ?? 0 }} records).</p>
        <p class="mt-3">After the next successful backup, up to {{ $retentionImpact['backups'] ?? 0 }} existing backups become eligible for cleanup. Download any copies you need first.</p>
        <x-slot:actions>
            <x-mary-button label="Cancel" @click="$wire.showRetentionConfirmation = false" />
            <x-mary-button label="Confirm retention change" wire:click="confirmRetention" class="btn-warning" spinner="confirmRetention" />
        </x-slot:actions>
    </x-mary-modal>
</div>
