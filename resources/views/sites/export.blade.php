@php
    $downloads = [
        ['key' => 'events', 'label' => 'Pageviews', 'help' => 'Every recorded hit in this range', 'icon' => 'bx-list-ul'],
        ['key' => 'daily', 'label' => 'Daily totals', 'help' => 'Visitors, pageviews, and sessions by day', 'icon' => 'bx-calendar'],
        ['key' => 'pages', 'label' => 'Pages', 'help' => 'Top paths', 'icon' => 'bx-file'],
        ['key' => 'referrers', 'label' => 'Referrers', 'help' => 'Traffic sources', 'icon' => 'bx-link'],
        ['key' => 'countries', 'label' => 'Countries', 'help' => 'Country names and codes', 'icon' => 'bx-world'],
        ['key' => 'devices', 'label' => 'Devices', 'help' => 'Desktop, mobile, tablet', 'icon' => 'bx-devices'],
        ['key' => 'browsers', 'label' => 'Browsers', 'help' => 'Chrome, Firefox, and others', 'icon' => 'bx-window'],
        ['key' => 'os', 'label' => 'Operating systems', 'help' => 'macOS, Windows, Android', 'icon' => 'bx-chip'],
        ['key' => 'utm_source', 'label' => 'UTM sources', 'help' => 'Campaign sources', 'icon' => 'bx-purchase-tag-alt'],
    ];
@endphp

<x-app-layout>
    <x-slot name="title">Export — {{ $site->name }}</x-slot>

    <x-page width="max-w-7xl">
        <x-flash />

        <x-page-header title="Analyse and download">
            <x-slot name="meta">
                {{ $site->domain }} · {{ $rangeLabel }} · {{ number_format($overview['pageviews']) }} pageviews
            </x-slot>
            <x-slot name="actions">
                <x-button variant="secondary" :href="$dashboardUrl" icon="bx-line-chart">Dashboard</x-button>
            </x-slot>
        </x-page-header>

        <x-traffic-filters
            :site="$site"
            :range="$range"
            :range-label="$rangeLabel"
            :from="$from"
            :to="$to"
            :earliest="$earliest"
            :filters="$filters"
            :filter-url="$filterUrl"
            :filter-options="$filterOptions"
        />

        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px bg-line md:grid-cols-4">
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Visitors" :value="number_format($overview['visitors'])" icon="bx-user" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Pageviews" :value="number_format($overview['pageviews'])" icon="bx-show" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Bounce rate" :value="$overview['bounce_rate'].'%'" icon="bx-exit" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Avg. duration" :value="gmdate('i:s', $overview['avg_duration_seconds'])" icon="bx-time-five" />
            </div>
        </section>

        <x-card title="Download CSV" description="Files use the period and filters above. Open them in Excel, Sheets, or any notebook." icon="bx-spreadsheet">
            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($downloads as $download)
                    <a
                        href="{{ $downloadUrl($download['key']) }}"
                        class="group flex items-center gap-3 rounded-lg border border-line bg-canvas/50 px-3.5 py-3 transition hover:border-accent/40 hover:bg-accent-soft/40"
                    >
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-line bg-surface text-ink-3 transition group-hover:border-accent/30 group-hover:text-accent">
                            <i class="bx {{ $download['icon'] }} text-lg"></i>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-ink">{{ $download['label'] }}</span>
                            <span class="mt-0.5 block truncate text-xs text-ink-3">{{ $download['help'] }}</span>
                        </span>
                        <i class="bx bx-download text-lg text-ink-3 opacity-0 transition group-hover:text-accent group-hover:opacity-100"></i>
                    </a>
                @endforeach
            </div>
        </x-card>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink">
                        <i class="bx bx-table text-lg text-ink-3"></i>
                        Pageviews
                    </h2>
                    <p class="mt-0.5 text-sm text-ink-3">Newest first. Download the full set from the cards above.</p>
                </div>
                <x-button :href="$downloadUrl('events')" icon="bx-download" size="sm">Download pageviews</x-button>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-y border-line bg-subtle/60">
                        <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                            <th class="px-5 py-2.5 sm:px-6">Time</th>
                            <th class="px-5 py-2.5">Page</th>
                            <th class="px-5 py-2.5">Source</th>
                            <th class="px-5 py-2.5">Country</th>
                            <th class="px-5 py-2.5">Device</th>
                            <th class="px-5 py-2.5">Browser</th>
                            <th class="px-5 py-2.5 text-end sm:px-6">Duration</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($events as $event)
                            <tr class="text-ink-2 transition-colors hover:bg-subtle/50">
                                <td class="whitespace-nowrap px-5 py-2.5 tabular-nums text-ink-3 sm:px-6">{{ $event->occurred_at?->timezone($site->timezone)->format('M j, Y H:i') }}</td>
                                <td class="max-w-[16rem] truncate px-5 py-2.5 font-mono text-[0.8125rem] text-ink" title="{{ $event->pathname }}">{{ $event->pathname }}</td>
                                <td class="max-w-[12rem] truncate px-5 py-2.5">{{ $event->referrer_domain ?: 'Direct' }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5">{{ \App\Services\Analytics\CountryCode::name($event->country_code) }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5 capitalize">{{ $event->device_type ?: '-' }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5">{{ $event->browser ?: '-' }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5 text-end tabular-nums sm:px-6">{{ $event->duration_seconds !== null ? gmdate('i:s', $event->duration_seconds) : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-5 py-14 text-center">
                                    <i class="bx bx-table text-2xl text-ink-3/70"></i>
                                    <p class="mt-1.5 text-sm text-ink-3">No pageviews in this range.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($events->hasPages())
                <div class="border-t border-line px-5 py-3 sm:px-6">
                    {{ $events->links() }}
                </div>
            @endif
        </section>
    </x-page>
</x-app-layout>
