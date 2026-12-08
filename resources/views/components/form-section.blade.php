@props(['title', 'description' => null, 'tone' => 'default'])

<section {{ $attributes->merge(['class' => 'grid gap-4 border-t border-line pt-8 first-of-type:border-t-0 first-of-type:pt-0 lg:grid-cols-[16rem_1fr] lg:gap-10']) }}>
    <div>
        <h2 class="text-sm font-semibold {{ $tone === 'danger' ? 'text-danger' : 'text-ink' }}">{{ $title }}</h2>
        @if ($description)
            <p class="mt-1 text-sm leading-relaxed text-ink-3">{{ $description }}</p>
        @endif
    </div>

    <div class="card p-5 sm:p-6 {{ $tone === 'danger' ? 'border-danger/30' : '' }}">
        {{ $slot }}
    </div>
</section>
