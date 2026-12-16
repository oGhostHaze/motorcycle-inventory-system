@props(['id'])

<div class="mobile-secondary-actions" x-data="{ expanded: false }" @click.outside="expanded = false"
    @keydown.escape.stop="expanded = false; $refs.trigger.focus()">
    <button type="button" x-ref="trigger" class="btn btn-outline md:hidden" @click="expanded = !expanded"
        aria-controls="{{ $id }}" :aria-expanded="expanded.toString()">
        <x-mary-icon name="o-ellipsis-horizontal" class="w-5 h-5" /><span>Actions</span>
    </button>
    <div id="{{ $id }}" class="mobile-secondary-action-items" :class="{ 'is-collapsed': !expanded }">
        {{ $slot }}
    </div>
</div>
