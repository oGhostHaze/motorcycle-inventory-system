@props(['active' => 0])

<div {{ $attributes->class(['responsive-filters']) }} x-data="{ expanded: false }">
    @isset($search)
        <div class="responsive-filter-search">{{ $search }}</div>
    @endisset
    <button type="button" class="btn btn-outline md:hidden" @click="expanded = !expanded"
        :aria-expanded="expanded.toString()" aria-controls="{{ $attributes->get('id', 'page-filters') }}-fields">
        <x-mary-icon name="o-funnel" class="w-5 h-5" />
        <span>Filters</span>
        @if ($active > 0)
            <span class="badge badge-primary">{{ $active }} active</span>
        @endif
        <x-mary-icon name="o-chevron-down" class="w-4 h-4" />
    </button>
    <div id="{{ $attributes->get('id', 'page-filters') }}-fields" class="responsive-filter-fields"
        :class="{ 'is-collapsed': !expanded }">
        {{ $slot }}
    </div>
    @isset($additional)
        <div class="responsive-filter-fields responsive-filter-additional" :class="{ 'is-collapsed': !expanded }">
            {{ $additional }}
        </div>
    @endisset
</div>
