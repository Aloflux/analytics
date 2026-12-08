@props(['label', 'value', 'icon' => 'bx-user', 'hint' => null])

<div {{ $attributes->merge(['class' => 'min-w-0']) }}>
    <div class="flex items-center gap-1.5 text-xs font-medium text-ink-3">
        <i class="bx {{ $icon }} text-sm"></i>
        <span>{{ $label }}</span>
    </div>
    <p class="mt-1.5 text-2xl font-semibold tabular-nums tracking-tight text-ink sm:text-[1.75rem]">{{ $value }}</p>
    @if ($hint)
        <p class="mt-0.5 text-xs text-ink-3">{{ $hint }}</p>
    @endif
</div>
