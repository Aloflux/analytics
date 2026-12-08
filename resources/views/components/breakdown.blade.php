@props(['title', 'icon' => 'bx-bar-chart-alt-2', 'rows', 'filterUrl' => null, 'filterKey' => null, 'column' => 'Visitors'])

@php
    $max = max(1, (int) collect($rows)->max('visitors'));

    $flag = function (?string $code): ?string {
        $code = \App\Services\Analytics\CountryCode::normalize($code);

        return $code
            ? mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65)
            : null;
    };
@endphp

<section {{ $attributes->merge(['class' => 'card flex flex-col p-5']) }}>
    <header class="mb-3 flex items-center justify-between gap-3">
        <h3 class="flex items-center gap-2 text-sm font-semibold text-ink">
            <i class="bx {{ $icon }} text-lg text-ink-3"></i>
            {{ $title }}
        </h3>
        @if (count($rows) > 0)
            <span class="eyebrow">{{ $column }}</span>
        @endif
    </header>

    @if (count($rows) === 0)
        <div class="flex flex-1 flex-col items-center justify-center rounded-lg border border-dashed border-line py-10 text-center">
            <i class="bx bx-bar-chart text-2xl text-ink-3/70"></i>
            <p class="mt-1.5 text-sm text-ink-3">No data in this range</p>
        </div>
    @else
        <ul class="-mx-1 space-y-1">
            @foreach ($rows as $row)
                @php
                    $isCountry = $filterKey === 'country';
                    $label = $isCountry ? \App\Services\Analytics\CountryCode::name($row->value) : $row->value;
                    $width = max(2, round(($row->visitors / $max) * 100));
                @endphp
                <li class="group relative">
                    <div
                        class="absolute inset-y-0 start-0 rounded-md bg-accent/10 transition-colors group-hover:bg-accent/[0.16]"
                        style="width: {{ $width }}%"
                    ></div>
                    <div class="relative flex h-8 items-center justify-between gap-3 px-2.5 text-sm">
                        <span class="flex min-w-0 items-center gap-2">
                            @if ($isCountry && ($emoji = $flag($row->value)))
                                <span class="text-base leading-none" aria-hidden="true">{{ $emoji }}</span>
                            @endif
                            @if ($filterUrl && $filterKey)
                                <a href="{{ $filterUrl([$filterKey => $row->value]) }}" class="truncate text-ink hover:text-accent hover:underline hover:decoration-accent/40 hover:underline-offset-4" title="Filter by {{ $label }}">{{ $label }}</a>
                            @else
                                <span class="truncate text-ink" title="{{ $label }}">{{ $label }}</span>
                            @endif
                        </span>
                        <span class="shrink-0 font-medium tabular-nums text-ink-2">{{ number_format($row->visitors) }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
