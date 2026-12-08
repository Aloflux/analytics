@props(['padding' => 'p-5 sm:p-6', 'title' => null, 'description' => null, 'icon' => null])

<section {{ $attributes->merge(['class' => 'card '.$padding]) }}>
    @if ($title || isset($actions))
        <header class="mb-5 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink">
                    @if ($icon)
                        <i class="bx {{ $icon }} text-lg text-ink-3"></i>
                    @endif
                    {{ $title }}
                </h2>
                @if ($description)
                    <p class="mt-1 text-sm text-ink-3">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    {{ $slot }}
</section>
