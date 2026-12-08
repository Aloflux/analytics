@php
    $periods = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        '7d' => 'Last 7 days',
        '14d' => 'Last 14 days',
        '30d' => 'Last 30 days',
        'month' => 'This month',
        'last_month' => 'Last month',
        '90d' => 'Last 90 days',
        '12m' => 'Last 12 months',
        'all' => 'All time',
        'custom' => 'Custom',
    ];

    // Visual groups inside the period menu.
    $periodGroups = [['today', 'yesterday'], ['7d', '14d', '30d', '90d'], ['month', 'last_month', '12m'], ['all', 'custom']];

    $segments = [
        'hostname' => ['label' => 'Subdomain', 'empty' => 'All subdomains', 'icon' => 'bx-sitemap'],
        'path' => ['label' => 'Page', 'empty' => 'All pages', 'icon' => 'bx-file'],
        'referrer' => ['label' => 'Source', 'empty' => 'All sources', 'icon' => 'bx-link'],
        'device' => ['label' => 'Device', 'empty' => 'All devices', 'icon' => 'bx-devices'],
        'country' => ['label' => 'Country', 'empty' => 'All countries', 'icon' => 'bx-world'],
        'browser' => ['label' => 'Browser', 'empty' => 'All browsers', 'icon' => 'bx-window'],
        'utm_source' => ['label' => 'UTM source', 'empty' => 'All campaigns', 'icon' => 'bx-purchase-tag-alt'],
    ];

    $activeFilters = collect($filters)->filter(fn ($value, $key) => isset($segments[$key]) && $value !== null && $value !== '');
    $clearAll = collect($segments)->map(fn () => '')->all();
    $sameYear = $from->year === $to->year;
    $dateSpan = $from->isSameDay($to)
        ? $from->format('M j, Y')
        : $from->format($sameYear ? 'M j' : 'M j, Y').' – '.$to->format('M j, Y');
@endphp

<div x-data="{ panel: false }" class="space-y-3">
    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center gap-2">
        <x-dropdown align="left" width="w-56">
            <x-slot name="trigger">
                <button type="button" class="btn btn-secondary">
                    <i class="bx bx-calendar text-ink-3"></i>
                    <span class="text-ink">{{ $rangeLabel }}</span>
                    <i class="bx bx-chevron-down -me-1 text-ink-3"></i>
                </button>
            </x-slot>
            <x-slot name="content">
                @foreach ($periodGroups as $group)
                    @if (! $loop->first)
                        <div class="-mx-1 my-1 h-px bg-line"></div>
                    @endif
                    @foreach ($group as $value)
                        <x-dropdown-link :href="$filterUrl(['range' => $value])" :active="$range === $value">
                            {{ $periods[$value] }}
                        </x-dropdown-link>
                    @endforeach
                @endforeach
            </x-slot>
        </x-dropdown>

        <span class="hidden text-sm tabular-nums text-ink-3 sm:inline">{{ $dateSpan }}</span>

        <div class="ms-auto flex items-center gap-2">
            @if ($refresh ?? false)
                <x-refresh-picker />
            @endif
            @if ($activeFilters->isNotEmpty())
                <a href="{{ $filterUrl($clearAll) }}" class="btn btn-ghost btn-sm text-ink-3">
                    Clear traffic filters
                </a>
            @endif
            @if (count($filterOptions ?? []) > 0)
            <button
                type="button"
                @click="panel = ! panel"
                class="btn btn-secondary"
                :class="panel && '!border-accent/50 !text-ink'"
                :aria-expanded="panel"
            >
                <i class="bx bx-filter-alt text-ink-3"></i>
                Filter
                @if ($activeFilters->isNotEmpty())
                    <span class="-me-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-accent px-1.5 text-2xs font-semibold text-accent-fg">{{ $activeFilters->count() }}</span>
                @endif
            </button>
            @endif
        </div>
    </div>

    {{-- Active filter chips --}}
    @if ($activeFilters->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($activeFilters as $key => $value)
                <span class="inline-flex items-center gap-1.5 rounded-lg border border-accent/25 bg-accent-soft py-1 pe-1 ps-2.5 text-xs text-accent-ink">
                    <i class="bx {{ $segments[$key]['icon'] }} text-sm"></i>
                    <span class="opacity-80">{{ $segments[$key]['label'] }} is</span>
                    <span class="max-w-[16rem] truncate font-semibold">{{ $key === 'country' ? \App\Services\Analytics\CountryCode::name($value) : $value }}</span>
                    <a href="{{ $filterUrl([$key => '']) }}" class="ms-0.5 flex h-5 w-5 items-center justify-center rounded-md transition hover:bg-accent/15" aria-label="Remove {{ $segments[$key]['label'] }} filter">
                        <i class="bx bx-x text-base"></i>
                    </a>
                </span>
            @endforeach
        </div>
    @endif

    {{-- Custom date range --}}
    @if ($range === 'custom')
        <form method="GET" action="{{ $filterUrl(['range' => 'custom']) }}" class="card flex flex-wrap items-end gap-3 p-4">
            <input type="hidden" name="range" value="custom">
            @foreach ($filters as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <div>
                <label for="from" class="eyebrow">From</label>
                <input id="from" type="date" name="from" value="{{ $from->toDateString() }}" min="{{ $earliest->toDateString() }}" max="{{ now()->toDateString() }}" class="input mt-1.5 w-auto" required>
            </div>
            <div>
                <label for="to" class="eyebrow">To</label>
                <input id="to" type="date" name="to" value="{{ $to->toDateString() }}" min="{{ $earliest->toDateString() }}" max="{{ now()->toDateString() }}" class="input mt-1.5 w-auto" required>
            </div>
            <button type="submit" class="btn btn-primary">Apply dates</button>
        </form>
    @endif

    {{-- Segment panel --}}
    @if (count($filterOptions ?? []) > 0)
    <div
        x-show="panel"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        class="card p-4 sm:p-5"
    >
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-semibold text-ink">Traffic</h3>
                <p class="mt-0.5 text-sm text-ink-3">Slice the report by page, source, device, country, browser, or campaign.</p>
            </div>
            <button type="button" @click="panel = false" class="btn btn-ghost btn-sm btn-icon" aria-label="Close filters">
                <i class="bx bx-x"></i>
            </button>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($segments as $key => $meta)
                @continue(! isset($filterOptions[$key]))
                <label class="block">
                    <span class="mb-1.5 flex items-center gap-1.5 text-xs font-medium text-ink-2">
                        <i class="bx {{ $meta['icon'] }} text-sm text-ink-3"></i>
                        {{ $meta['label'] }}
                    </span>
                    <select class="input" onchange="window.location = this.value">
                        <option value="{{ $filterUrl([$key => '']) }}" @selected(! isset($filters[$key]))>{{ $meta['empty'] }}</option>
                        @foreach ($filterOptions[$key] as $option)
                            <option value="{{ $filterUrl([$key => $option->value]) }}" @selected(($filters[$key] ?? null) === $option->value)>
                                {{ $key === 'country' ? \App\Services\Analytics\CountryCode::name($option->value) : $option->value }} ({{ number_format($option->visitors) }})
                            </option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </div>
    </div>
@endif
</div>
