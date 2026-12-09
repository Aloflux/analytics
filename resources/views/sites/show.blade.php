@php
    $snippet = '<script defer src="'.url('/tracker.js').'" data-site="'.$site->domain.'"></script>';
    $releaseSnippet = '<script defer src="'.url('/tracker.js').'" data-site="'.$site->domain.'" data-release="1.4.2"></script>';
    $awaitingData = $overview['pageviews'] === 0;
@endphp

<x-app-layout>
    <x-slot name="title">{{ $site->name }}</x-slot>

    <x-page>
        <x-flash />

        <x-page-header :title="$site->name">
            <x-slot name="leading">
                <x-site-avatar :site="$site" size="lg" class="max-sm:hidden" />
            </x-slot>
            <x-slot name="badge">
                <span class="chip" title="Visitors in the last few minutes">
                    <span class="h-1.5 w-1.5 rounded-full {{ $realtimeVisitors > 0 ? 'live-dot bg-success' : 'bg-line-strong' }}"></span>
                    <span class="tabular-nums">{{ $realtimeVisitors }} live</span>
                </span>
            </x-slot>
            <x-slot name="meta">
                <a href="https://{{ $site->domain }}" target="_blank" rel="noopener" class="hover:text-ink hover:underline hover:underline-offset-4">{{ $site->domain }}</a>
                <span class="text-ink-3/50">·</span>
                {{ $rangeLabel }}
            </x-slot>
            <x-slot name="actions">
                <x-button variant="secondary" :href="$exportUrl" icon="bx-download">Export</x-button>
                @can('update', $site)
                    <x-button variant="secondary" :href="route('sites.edit', $site)" icon="bx-cog" icon-only title="Settings" aria-label="Settings" />
                @endcan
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
            :refresh="true"
        />

        {{-- Install / snippet --}}
        <details class="group card overflow-hidden {{ $awaitingData ? 'border-accent/40 ring-4 ring-accent/5' : '' }}" {{ $awaitingData ? 'open' : '' }}>
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-3.5 transition hover:bg-subtle/50">
                <span class="flex items-center gap-3">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg {{ $awaitingData ? 'bg-accent-soft text-accent' : 'bg-subtle text-ink-3' }}">
                        <i class="bx bx-code-alt text-lg"></i>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold text-ink">Tracking snippet</span>
                        <span class="block text-xs text-ink-3">
                            {{ $awaitingData ? 'Waiting for the first pageview in this range' : 'Installed · cookie-free' }}
                        </span>
                    </span>
                </span>
                <i class="bx bx-chevron-down text-xl text-ink-3 transition group-open:rotate-180"></i>
            </summary>

            <div class="border-t border-line px-5 pb-5 pt-4">
                <p class="text-sm text-ink-2">
                    Paste this right before the closing <code class="inline-code">&lt;/body&gt;</code> tag. No cookies, no consent banner.
                </p>
                <div
                    x-data="{ copied: false, snippet: {{ \Illuminate\Support\Js::from($snippet) }} }"
                    class="relative mt-3"
                >
                    <pre class="code-block pe-24"><code x-text="snippet"></code></pre>
                    <button
                        type="button"
                        @click="navigator.clipboard.writeText(snippet); copied = true; setTimeout(() => copied = false, 1600)"
                        class="absolute end-2 top-1/2 inline-flex h-7 -translate-y-1/2 items-center gap-1.5 rounded-md bg-white/10 px-2.5 text-xs font-medium text-white transition hover:bg-white/20"
                    >
                        <i class="bx text-sm" :class="copied ? 'bx-check' : 'bx-copy'"></i>
                        <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                    </button>
                </div>
                <p class="mt-4 text-sm text-ink-2">
                    Optional: add <code class="inline-code">data-release</code> with your app’s version or commit SHA. Errors then show which release introduced them, and the Errors page shows crash-free sessions per release.
                </p>
                <pre class="code-block mt-2"><code>{{ $releaseSnippet }}</code></pre>
            </div>
        </details>

        {{-- Overview --}}
        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px border-b border-line bg-line md:grid-cols-4">
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Visitors" :value="number_format($overview['visitors'])" icon="bx-user" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Pageviews" :value="number_format($overview['pageviews'])" icon="bx-show" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Bounce rate" :value="$overview['bounce_rate'].'%'" icon="bx-exit" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Avg. duration" :value="gmdate('i:s', $overview['avg_duration_seconds'])" icon="bx-time-five" />
            </div>

            <div class="p-5 sm:p-6">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink">
                        <span class="h-2 w-2 rounded-full bg-accent"></span>
                        Visitors
                    </h2>
                    <span class="text-xs text-ink-3">{{ $rangeLabel }}</span>
                </div>
                <div class="relative h-56 sm:h-72">
                    <canvas id="visitorsChart" aria-label="Visitors over time" role="img"></canvas>
                </div>
            </div>
        </section>

        {{-- Health --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
            <a href="{{ route('sites.uptime', $site) }}" class="card group flex items-center gap-4 p-5 transition hover:border-line-strong">
                <span @class([
                    'flex h-11 w-11 shrink-0 items-center justify-center rounded-lg',
                    'bg-success-soft text-success' => $site->uptime_status === 'up',
                    'bg-danger-soft text-danger' => $site->uptime_status === 'down',
                    'bg-subtle text-ink-3' => ! $site->uptime_status || ! $site->uptime_enabled,
                ])><i class="bx bx-pulse text-2xl"></i></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-ink">
                        Uptime ·
                        @if (! $site->uptime_enabled) Paused
                        @elseif ($site->uptime_status === 'down') <span class="text-danger">Down</span>
                        @elseif ($site->uptime_status === 'up') <span class="text-success">Operational</span>
                        @else Waiting for first check
                        @endif
                    </p>
                    <p class="mt-0.5 text-sm text-ink-3">
                        {{ $health['uptime'] === null ? 'No checks yet' : $health['uptime'].'% over 30 days' }}
                        @if ($health['response']) · {{ number_format($health['response']) }} ms avg @endif
                    </p>
                </div>
                <i class="bx bx-chevron-right text-xl text-ink-3 transition group-hover:translate-x-0.5"></i>
            </a>
            <a href="{{ route('sites.errors', $site).'?range='.$range }}" class="card group flex items-center gap-4 p-5 transition hover:border-line-strong">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg {{ $health['unresolved'] > 0 ? 'bg-danger-soft text-danger' : 'bg-success-soft text-success' }}">
                    <i class="bx {{ $health['unresolved'] > 0 ? 'bx-bug' : 'bx-check-shield' }} text-2xl"></i>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-ink">Errors · {{ number_format($health['errors']) }} in range</p>
                    <p class="mt-0.5 text-sm text-ink-3">{{ $health['unresolved'] }} unresolved {{ Str::plural('issue', $health['unresolved']) }}</p>
                </div>
                <i class="bx bx-chevron-right text-xl text-ink-3 transition group-hover:translate-x-0.5"></i>
            </a>
            @php
                $lcpRating = $health['lcp'] === null ? null : \App\Models\WebVital::rate('LCP', $health['lcp']);
            @endphp
            <a href="{{ route('sites.vitals', $site).'?range='.$range }}" class="card group flex items-center gap-4 p-5 transition hover:border-line-strong sm:col-span-2 lg:col-span-1">
                <span @class([
                    'flex h-11 w-11 shrink-0 items-center justify-center rounded-lg',
                    'bg-success-soft text-success' => $lcpRating === 'good',
                    'bg-warning-soft text-warning' => $lcpRating === 'needs-improvement',
                    'bg-danger-soft text-danger' => $lcpRating === 'poor',
                    'bg-subtle text-ink-3' => $lcpRating === null,
                ])><i class="bx bx-tachometer text-2xl"></i></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-ink">Page speed · {{ $lcpRating === null ? 'No data yet' : ['good' => 'Good', 'needs-improvement' => 'Needs improvement', 'poor' => 'Poor'][$lcpRating] }}</p>
                    <p class="mt-0.5 text-sm text-ink-3">{{ $health['lcp'] === null ? 'Measured from real visits' : 'LCP '.\App\Models\WebVital::format('LCP', $health['lcp']).' at p75' }}</p>
                </div>
                <i class="bx bx-chevron-right text-xl text-ink-3 transition group-hover:translate-x-0.5"></i>
            </a>
        </div>

        {{-- Breakdowns --}}
        <div class="grid gap-4 md:grid-cols-2 lg:gap-6">
            @if ($site->includesSubdomains())
                <x-breakdown title="Subdomains" icon="bx-sitemap" :rows="$topHostnames" :filter-url="$filterUrl" filter-key="hostname" />
            @endif
            @if (count($goalConversions) > 0)
                <section class="card flex flex-col p-5">
                    <header class="mb-3 flex items-center justify-between gap-3">
                        <h3 class="flex items-center gap-2 text-sm font-semibold text-ink">
                            <i class="bx bx-target-lock text-lg text-ink-3"></i>
                            Goals
                        </h3>
                        <span class="eyebrow">Visitors · conversion</span>
                    </header>
                    <ul class="-mx-1 space-y-1">
                        @foreach ($goalConversions as $row)
                            <li class="group relative">
                                <div class="absolute inset-y-0 start-0 rounded-md bg-success/10 transition-colors group-hover:bg-success/[0.16]" style="width: {{ max(2, min(100, $row->conversion_rate)) }}%"></div>
                                <div class="relative flex h-8 items-center justify-between gap-3 px-2.5 text-sm">
                                    <span class="truncate text-ink" title="{{ $row->goal->match }} · {{ number_format($row->completions) }} completions">{{ $row->goal->name }}</span>
                                    <span class="shrink-0 font-medium tabular-nums text-ink-2">{{ number_format($row->visitors) }} · {{ $row->conversion_rate }}%</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if (count($topEvents) > 0 || count($goalConversions) > 0)
                <x-breakdown title="Custom events" icon="bx-pointer" :rows="$topEvents" />
            @endif
            <x-breakdown title="Top pages" icon="bx-file" :rows="$topPages" :filter-url="$filterUrl" filter-key="path" />
            <x-breakdown title="Top referrers" icon="bx-link" :rows="$topReferrers" :filter-url="$filterUrl" filter-key="referrer" />
            <x-breakdown title="Countries" icon="bx-world" :rows="$topCountries" :filter-url="$filterUrl" filter-key="country" />
            <div class="grid gap-4 lg:gap-6">
                <x-breakdown title="Devices" icon="bx-devices" :rows="$topDevices" :filter-url="$filterUrl" filter-key="device" />
                <x-breakdown title="Browsers" icon="bx-window" :rows="$topBrowsers" :filter-url="$filterUrl" filter-key="browser" />
            </div>
        </div>
    </x-page>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
    <script>
        (() => {
            const rawLabels = @json(array_keys($timeseries));
            const labels = rawLabels.map((label) => /^\d{4}-\d{2}-\d{2}$/.test(label)
                ? new Date(label + 'T00:00:00').toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
                : label);
            const values = @json(array_values($timeseries));

            // Theme colours come from the CSS tokens so the chart follows light/dark mode.
            const token = (name, alpha = 1) => {
                const [r, g, b] = getComputedStyle(document.documentElement).getPropertyValue(name).trim().split(/\s+/);
                return `rgba(${r}, ${g}, ${b}, ${alpha})`;
            };

            const fill = (context) => {
                const { ctx, chartArea } = context.chart;
                if (!chartArea) return token('--accent', 0.1);
                const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                gradient.addColorStop(0, token('--accent', 0.24));
                gradient.addColorStop(1, token('--accent', 0));
                return gradient;
            };

            const chart = new Chart(document.getElementById('visitorsChart'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'Visitors',
                        data: values,
                        borderColor: token('--accent'),
                        backgroundColor: fill,
                        borderWidth: 2,
                        tension: 0.3,
                        cubicInterpolationMode: 'monotone',
                        fill: true,
                        pointRadius: values.length === 1 ? 3 : 0,
                        pointHoverRadius: 5,
                        pointBackgroundColor: token('--accent'),
                        pointHoverBackgroundColor: token('--accent'),
                        pointHoverBorderColor: token('--surface'),
                        pointHoverBorderWidth: 2,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: token('--ink'),
                            titleColor: token('--canvas', 0.65),
                            bodyColor: token('--canvas'),
                            titleFont: { family: 'Instrument Sans', weight: '500' },
                            bodyFont: { family: 'Instrument Sans', weight: '600' },
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: false,
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { color: token('--ink-3'), maxRotation: 0, autoSkipPadding: 20, font: { family: 'Instrument Sans' } },
                            border: { display: false },
                        },
                        y: {
                            beginAtZero: true,
                            ticks: { precision: 0, color: token('--ink-3'), padding: 8, font: { family: 'Instrument Sans' } },
                            grid: { color: token('--line') },
                            border: { display: false },
                        },
                    },
                },
            });

            window.addEventListener('theme-changed', () => {
                const ds = chart.data.datasets[0];
                ds.borderColor = ds.pointBackgroundColor = ds.pointHoverBackgroundColor = token('--accent');
                ds.pointHoverBorderColor = token('--surface');
                const { tooltip } = chart.options.plugins;
                tooltip.backgroundColor = token('--ink');
                tooltip.titleColor = token('--canvas', 0.65);
                tooltip.bodyColor = token('--canvas');
                chart.options.scales.x.ticks.color = token('--ink-3');
                chart.options.scales.y.ticks.color = token('--ink-3');
                chart.options.scales.y.grid.color = token('--line');
                chart.update('none');
            });
        })();
    </script>
</x-app-layout>
