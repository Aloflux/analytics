@props(['variant' => 'primary', 'size' => null, 'icon' => null, 'iconOnly' => false, 'href' => null])

@php
    $classes = collect([
        'btn',
        'btn-'.$variant,
        $size === 'sm' ? 'btn-sm' : null,
        $iconOnly ? 'btn-icon' : null,
    ])->filter()->implode(' ');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<i class="bx {{ $icon }}"></i>@endif
        {{ $slot }}
    </a>
@else
    <button {{ $attributes->merge(['type' => 'button', 'class' => $classes]) }}>
        @if ($icon)<i class="bx {{ $icon }}"></i>@endif
        {{ $slot }}
    </button>
@endif
