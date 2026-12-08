@props(['name', 'checked' => false, 'label', 'description' => null])

<label class="flex cursor-pointer items-start justify-between gap-4">
    <span class="min-w-0">
        <span class="block text-sm font-medium text-ink">{{ $label }}</span>
        @if ($description)
            <span class="mt-0.5 block text-xs text-ink-3">{{ $description }}</span>
        @endif
    </span>
    <span class="relative mt-0.5 inline-flex shrink-0">
        <input type="hidden" name="{{ $name }}" value="0">
        <input type="checkbox" name="{{ $name }}" value="1" @checked($checked) {{ $attributes->merge(['class' => 'peer sr-only']) }}>
        <span class="h-5 w-9 rounded-full bg-line-strong transition peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-surface"></span>
        <span class="absolute start-0.5 top-0.5 h-4 w-4 rounded-full bg-white shadow transition peer-checked:translate-x-4 rtl:peer-checked:-translate-x-4"></span>
    </span>
</label>
