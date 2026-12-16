<div>
    <x-mary-header class="responsive-mary-header" title="Responsive inventory preview" subtitle="Synthetic records for browser verification" separator>
        <x-slot:actions>
            <x-mobile-secondary-actions id="preview-secondary-actions">
                <x-mary-button label="Export" class="btn-outline" />
                <x-mary-button label="Import" class="btn-outline" />
            </x-mobile-secondary-actions>
            <x-mary-button label="Add Product" icon="o-plus" wire:click="$set('showModal', true)" class="btn-primary" />
        </x-slot:actions>
    </x-mary-header>

    <x-responsive-filters id="preview-filters" :active="(int) ($statusFilter !== '')" class="grid grid-cols-1 gap-4 mb-6 md:grid-cols-2 lg:grid-cols-4">
        <x-slot:search><x-mary-input label="Search" wire:model.live="search" /></x-slot:search>
        <x-mary-select label="Status" wire:model.live="statusFilter" :options="[['id' => '', 'name' => 'All'], ['id' => 'active', 'name' => 'Active']]" />
        <x-mary-button label="Clear Filters" wire:click="$set('statusFilter', '')" class="btn-outline" />
    </x-responsive-filters>

    <div class="overflow-x-auto">
        <table data-mobile-cards class="table">
            <thead><tr><th wire:click="$toggle('reversed')" aria-sort="{{ $reversed ? 'descending' : 'ascending' }}">Product</th><th>SKU</th><th>Stock</th><th>Price</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                @if (!$search || str_contains(strtolower($name), strtolower($search)))
                    <tr wire:key="preview-product"><td><strong>{{ $name }}</strong></td><td>LONG-SKU-1234567890-EXAMPLE</td><td>12</td><td>₱123,456.00</td><td><span class="badge badge-success">Active</span></td>
                        <td><x-mary-button icon="o-pencil" tooltip="Edit product" wire:click="$set('showModal', true)" class="btn-ghost btn-sm" /></td></tr>
                @else
                    <tr><td colspan="6">No products found</td></tr>
                @endif
            </tbody>
        </table>
    </div>

    <h2 class="text-xl font-bold mt-8 mb-4">Report table</h2>
    <div class="overflow-x-auto">
        <table class="table" style="min-width: 900px">
            <thead><tr><th>Period</th><th>Warehouse</th><th>Revenue</th><th>Cost</th><th>Profit</th><th>Transactions</th></tr></thead>
            <tbody><tr><td>December</td><td>Main warehouse</td><td>₱123,456.00</td><td>₱100,000.00</td><td>₱23,456.00</td><td>20</td></tr></tbody>
        </table>
    </div>

    <x-mary-modal wire:model="showModal" title="Edit Product">
        <x-mary-input label="Product name" wire:model="name" />
        <div class="grid grid-cols-2 gap-4 mt-4 responsive-phone-grid">
            <x-mary-input label="SKU" value="LONG-SKU-1234567890" />
            <x-mary-input label="Selling price" type="number" value="123456" />
        </div>
        <x-slot:actions>
            <x-mary-button label="Cancel" wire:click="$set('showModal', false)" />
            <x-mary-button label="Save" wire:click="save" class="btn-primary" />
        </x-slot:actions>
    </x-mary-modal>
</div>
