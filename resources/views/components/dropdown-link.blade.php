@props(['icon' => null, 'active' => false])

<a {{ $attributes->merge(['class' => 'menu-item'.($active ? ' bg-subtle font-medium text-ink' : '')]) }}>
    @if ($icon)
        <i class="bx {{ $icon }} text-lg text-ink-3"></i>
    @endif
    <span class="flex-1 truncate">{{ $slot }}</span>
    @if ($active)
        <i class="bx bx-check text-lg text-accent"></i>
    @endif
</a>
