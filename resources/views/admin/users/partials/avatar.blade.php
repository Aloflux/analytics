@php
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->take(2)->implode('');
@endphp
<span
    class="site-avatar inline-flex shrink-0 items-center justify-center font-semibold {{ ($size ?? 'sm') === 'lg' ? 'h-11 w-11 rounded-xl text-base' : 'h-8 w-8 rounded-lg text-xs' }}"
    style="--hue: {{ crc32($user->email) % 360 }}"
    aria-hidden="true"
>{{ $initials ?: '?' }}</span>
