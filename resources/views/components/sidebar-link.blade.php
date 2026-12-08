@props(['active' => false, 'icon' => null, 'site' => null, 'href', 'nested' => false])

@php
    $classes = $active
        ? 'bg-subtle text-ink'
        : 'text-ink-2 hover:bg-subtle/70 hover:text-ink';
@endphp

<a
    href="{{ $href }}"
    @if ($active) aria-current="page" @endif
    {{ $attributes->merge(['class' => 'group relative flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium transition '.$classes]) }}
    :class="sidebarExpanded ? 'lg:justify-start' : 'lg:justify-center lg:px-0'"
>
    @if ($active && ! $nested)
        <span class="absolute inset-y-2 -start-3 w-[3px] rounded-e-full bg-accent max-lg:hidden" :class="sidebarExpanded ? '' : 'lg:-start-2'"></span>
    @endif

    @if ($site)
        <x-site-avatar :site="$site" size="xs" />
    @elseif ($icon)
        <i class="bx {{ $icon }} shrink-0 text-lg {{ $active ? 'text-accent' : 'text-ink-3 group-hover:text-ink-2' }}"></i>
    @endif

    <span class="truncate max-lg:inline" :class="sidebarExpanded ? 'lg:inline' : 'lg:hidden'">{{ $slot }}</span>

    {{-- Tooltip when the rail is collapsed --}}
    <span
        class="pointer-events-none invisible absolute start-full top-1/2 z-50 ms-3 -translate-y-1/2 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-xs font-medium text-canvas opacity-0 shadow-pop transition group-hover:visible group-hover:opacity-100 max-lg:!hidden"
        :class="sidebarExpanded ? 'lg:hidden' : ''"
    >{{ $slot }}</span>
</a>
