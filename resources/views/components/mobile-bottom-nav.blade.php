@php
    // Keep the same role visibility as the desktop sidebar.
    $user = auth()->user();
    $admin = $user->role === 'admin' || $user->email === 'admin@motoshop.com' || $user->isAdmin() || $user->id === 1;
    $manager = $admin || $user->isManager();
    $sales = $manager || $user->isCashier();
    $inventory = $manager || $user->isWarehouseStaff();
    $groups = [
        'Inventory' => $inventory ? [
            ['Products', 'inventory.products', 'o-cube'],
            ['Services', 'inventory.services', 'o-wrench-screwdriver'],
            ['Categories', 'inventory.categories', 'o-tag'],
            ['Stock Levels', 'inventory.stock-levels', 'o-chart-bar'],
            ['Stock Movements', 'inventory.stock-movements', 'o-arrow-path'],
            ['Stock Adjustments', 'inventory.stock-adjustments', 'o-adjustments-horizontal'],
            ['Low Stock Alerts', 'inventory.low-stock-alerts', 'o-exclamation-triangle'],
            ['Warehouses', 'inventory.warehouses', 'o-building-office'],
            ['Inventory Locations', 'inventory.locations', 'o-map-pin'],
        ] : [],
        'Sales' => $sales ? [
            ['Point of Sale', 'sales.pos', 'o-shopping-cart'],
            ['Sales History', 'sales.history', 'o-document-text'],
            ['Returns & Exchanges', 'sales.returns', 'o-arrow-uturn-left'],
            ['Shift Management', 'sales.shifts', 'o-clock'],
            ['Customers', 'sales.customers', 'o-users'],
        ] : [],
        'Purchasing' => $inventory ? [
            ['Purchase Orders', 'purchasing.purchase-orders', 'o-document-plus'],
            ['Suppliers', 'purchasing.suppliers', 'o-truck'],
        ] : [],
        'Reports' => $manager ? [
            ['Sales Reports', 'reports.sales', 'o-chart-bar'],
            ['Inventory Reports', 'reports.inventory', 'o-cube'],
            ['Financial Reports', 'reports.financial', 'o-banknotes'],
            ['Customer Reports', 'reports.customers', 'o-users'],
        ] : [],
        'Administration' => $admin ? [
            ['Warranty Tracking', 'admin.warranty-tracking', 'o-shield-check'],
            ['User Management', 'admin.users', 'o-users'],
            ['Recompute Totals', 'admin.recompute', 'o-calculator'],
            ['System Settings', 'admin.settings', 'o-adjustments-horizontal'],
            ['Activity Logs', 'admin.activity-logs', 'o-clipboard-document-list'],
            ['Database Backup', 'admin.backup', 'o-server'],
        ] : [],
        'Account' => [
            ['Profile', 'profile.show', 'o-user'],
            ['User Manual', 'user-manual', 'o-book-open'],
        ],
    ];
@endphp

<nav class="mobile-bottom-navigation fixed bottom-0 left-0 right-0 z-40 border-t lg:hidden bg-base-100 border-base-300"
    aria-label="Mobile navigation" x-data="{
        panel: null,
        close() {
            const previous = this.panel;
            this.panel = null;
            if (previous) this.$nextTick(() => this.$refs[previous + 'Trigger'].focus());
        },
        toggle(name) { this.panel === name ? this.close() : this.panel = name; }
    }" @keydown.escape.window="if (panel) close()" x-on:livewire:navigated.window="panel = null"
    @resize.window="if (window.innerWidth >= 1024) panel = null">
    <div x-cloak x-show="panel !== null" class="fixed inset-0 bg-black/40" @click="close()" aria-hidden="true"></div>

    @foreach (['inventory' => 'Inventory', 'more' => 'More'] as $panel => $title)
        <section x-cloak x-show="panel === '{{ $panel }}'" x-trap.inert.noscroll="panel === '{{ $panel }}'"
            id="mobile-{{ $panel }}-panel" role="dialog" aria-modal="true" aria-labelledby="mobile-{{ $panel }}-title"
            class="mobile-navigation-panel absolute inset-x-0 bottom-full border-t bg-base-100 border-base-300 p-4">
            <div class="flex items-center justify-between mb-3">
                <h2 id="mobile-{{ $panel }}-title" class="text-lg font-semibold">{{ $title }}</h2>
                <button type="button" class="btn btn-ghost btn-circle" aria-label="Close {{ $title }} menu" @click="close()">
                    <x-mary-icon name="o-x-mark" class="w-5 h-5" />
                </button>
            </div>
            @foreach ($groups as $heading => $links)
                @if (count($links) && ($panel === 'more' || $heading === 'Inventory'))
                    <h3 class="text-sm font-semibold mt-4 mb-2">{{ $heading }}</h3>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-1">
                        @foreach ($links as [$label, $route, $icon])
                            <li>
                                <a href="{{ route($route) }}" @click="panel = null"
                                    @if(request()->routeIs($route)) aria-current="page" @endif
                                    class="flex items-center gap-3 rounded-lg p-3 {{ request()->routeIs($route) ? 'bg-primary text-primary-content' : 'hover:bg-base-200' }}">
                                    <x-mary-icon :name="$icon" class="w-5 h-5 shrink-0" />
                                    <span>{{ $label }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
            @if ($panel === 'more')
                @if (Laravel\Jetstream\Jetstream::hasApiFeatures())
                    <a href="{{ route('api-tokens.index') }}" class="flex items-center gap-3 rounded-lg p-3 hover:bg-base-200">API Tokens</a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button type="submit" class="btn btn-ghost w-full justify-start">
                        <x-mary-icon name="o-power" class="w-5 h-5" /> Logout
                    </button>
                </form>
            @endif
        </section>
    @endforeach

    <div class="relative flex h-16 bg-base-100 mobile-navigation-items">
        <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif
            class="mobile-navigation-item {{ request()->routeIs('dashboard') ? 'text-primary' : 'text-base-content/60' }}">
            <x-mary-icon name="o-home" class="w-6 h-6" /><span>Home</span>
        </a>
        @if ($sales)
            <a href="{{ route('sales.pos') }}" @if(request()->routeIs('sales.pos')) aria-current="page" @endif
                class="mobile-navigation-item {{ request()->routeIs('sales.pos') ? 'text-primary' : 'text-base-content/60' }}">
                <x-mary-icon name="o-shopping-cart" class="w-6 h-6" /><span>POS</span>
            </a>
        @endif
        @if ($inventory)
            <button type="button" x-ref="inventoryTrigger" @click="toggle('inventory')" :aria-expanded="(panel === 'inventory').toString()"
                aria-controls="mobile-inventory-panel" aria-haspopup="dialog"
                class="mobile-navigation-item {{ request()->routeIs('inventory.*') ? 'text-primary' : 'text-base-content/60' }}">
                <x-mary-icon name="o-cube" class="w-6 h-6" /><span>Inventory</span>
            </button>
        @endif
        @if ($sales)
            <a href="{{ route('sales.history') }}" @if(request()->routeIs('sales.history')) aria-current="page" @endif
                class="mobile-navigation-item {{ request()->routeIs('sales.history') ? 'text-primary' : 'text-base-content/60' }}">
                <x-mary-icon name="o-document-text" class="w-6 h-6" /><span>Sales</span>
            </a>
        @endif
        <button type="button" x-ref="moreTrigger" @click="toggle('more')" :aria-expanded="(panel === 'more').toString()"
            aria-controls="mobile-more-panel" aria-haspopup="dialog" class="mobile-navigation-item text-base-content/60">
            <x-mary-icon name="o-ellipsis-horizontal" class="w-6 h-6" /><span>More</span>
        </button>
    </div>
</nav>
