@props(['name' => 'Farmview Motorparts'])
<div {{ $attributes->class('business-logo') }}>
    <svg width="58" height="48" viewBox="0 0 58 48" aria-hidden="true" fill="currentColor">
        <path d="M2 4h55l-6 10H18L2 4Z"/>
        <path d="M18 18h30l-6 10H25L15 44H2Z"/>
        <path fill="#5496ff" d="M0 18h13l-4 7z"/>
    </svg>
    @if (strcasecmp(trim($name), 'Farmview Motorparts') === 0)
        <span class="farmview-name">FARMVIEW<span>MOTORPARTS</span></span>
    @else
        <span class="business-name">{{ $name }}</span>
    @endif
</div>
