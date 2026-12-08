@props(['site', 'size' => 'md'])

@php
    $hue = crc32((string) $site->domain) % 360;
    $initial = mb_strtoupper(mb_substr(trim((string) ($site->name ?: $site->domain)), 0, 1));
    $sizes = [
        'xs' => 'h-5 w-5 rounded text-[10px]',
        'sm' => 'h-6 w-6 rounded-md text-[11px]',
        'md' => 'h-9 w-9 rounded-lg text-sm',
        'lg' => 'h-11 w-11 rounded-xl text-base',
    ];
@endphp

<span
    {{ $attributes->merge(['class' => 'site-avatar inline-flex shrink-0 items-center justify-center font-semibold '.$sizes[$size]]) }}
    style="--hue: {{ $hue }}"
    aria-hidden="true"
>{{ $initial }}</span>
