@props(['title', 'description' => null])

<div {{ $attributes->merge(['class' => 'flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="flex min-w-0 items-center gap-3.5">
        @isset($leading)
            {{ $leading }}
        @endisset
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h1 class="truncate text-xl font-semibold tracking-tight text-ink sm:text-2xl">{{ $title }}</h1>
                @isset($badge)
                    {{ $badge }}
                @endisset
            </div>
            @if ($description || isset($meta))
                <p class="mt-1 truncate text-sm text-ink-3">{{ $meta ?? $description }}</p>
            @endif
        </div>
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
