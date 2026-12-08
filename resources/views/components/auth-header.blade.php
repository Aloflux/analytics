@props(['title', 'icon' => null])

<div class="mb-8">
    @if ($icon)
        <div class="mb-5 flex h-11 w-11 items-center justify-center rounded-xl border border-line bg-surface text-accent shadow-card">
            <i class="bx {{ $icon }} text-xl"></i>
        </div>
    @endif
    <h1 class="text-2xl font-semibold tracking-tight text-ink">{{ $title }}</h1>
    @if (trim($slot) !== '')
        <p class="mt-2 text-sm leading-relaxed text-ink-3">{{ $slot }}</p>
    @endif
</div>
