@php
    $tabs = ['unresolved' => 'Unresolved', 'resolved' => 'Resolved', 'ignored' => 'Ignored', 'all' => 'All'];
@endphp

<x-app-layout>
    <x-slot name="title">Errors · {{ $site->name }}</x-slot>

    <x-page>
        <x-flash />

        <x-page-header title="Errors" description="JavaScript errors and crashes captured on {{ $site->domain }}, grouped into issues.">
            <x-slot name="actions">
                <x-button variant="secondary" :href="route('sites.uptime', $site)" icon="bx-pulse">Uptime</x-button>
            </x-slot>
        </x-page-header>

        @unless ($site->error_tracking_enabled)
            <div class="flex items-start gap-3 rounded-lg border border-warning/30 bg-warning-soft px-4 py-3 text-sm text-ink">
                <i class="bx bx-pause-circle mt-px text-lg text-warning"></i>
                <p class="flex-1">Error tracking is turned off for this site, so new errors aren’t being recorded.</p>
                @can('update', $site)
                    <a href="{{ route('sites.edit', $site) }}#monitoring" class="font-medium text-accent hover:underline">Turn on</a>
                @endcan
            </div>
        @endunless

        <x-traffic-filters
            :site="$site"
            :range="$range"
            :range-label="$rangeLabel"
            :from="$from"
            :to="$to"
            :earliest="$earliest"
            :filters="['status' => $status]"
            :filter-url="$filterUrl"
            :filter-options="[]"
            :refresh="true"
        />

        @if ($release)
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-ink-3">Showing release</span>
                <span class="chip font-mono"><i class="bx bx-purchase-tag text-sm text-ink-3"></i>{{ $release }}</span>
                <a href="{{ $filterUrl(['release' => null]) }}" class="inline-flex items-center gap-1 text-accent hover:underline"><i class="bx bx-x text-base"></i>All releases</a>
            </div>
        @endif

        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px border-b border-line bg-line md:grid-cols-4">
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Errors" :value="number_format($totals['errors'])" icon="bx-error" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Issues" :value="number_format($totals['issues'])" icon="bx-bug" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Affected visitors" :value="number_format($totals['affected'])" icon="bx-user-x" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Crash-free sessions" :value="$totals['crash_free'] === null ? '—' : $totals['crash_free'].'%'" icon="bx-shield-quarter" :hint="$release ? 'In release '.$release : 'Sessions without an error'" />
            </div>
            <div class="p-5 sm:p-6">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink">
                        <span class="h-2 w-2 rounded-full bg-danger"></span>
                        Errors per day
                    </h2>
                    <span class="text-xs text-ink-3">{{ $rangeLabel }}</span>
                </div>
                <x-chart type="bar" :labels="array_keys($timeseries)" :series="[['label' => 'Errors', 'data' => array_values($timeseries), 'tone' => 'danger']]" height="h-44 sm:h-52" />
            </div>
        </section>

        @if ($releases->isNotEmpty())
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 px-5 py-4 sm:px-6">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-purchase-tag text-lg text-ink-3"></i> Release health</h2>
                    <span class="text-xs text-ink-3">Latest {{ $releases->count() }} {{ Str::plural('release', $releases->count()) }} in range</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-y border-line bg-subtle/60">
                            <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                                <th class="px-5 py-2.5 sm:px-6">Release</th>
                                <th class="px-5 py-2.5 text-end">Sessions</th>
                                <th class="px-5 py-2.5 text-end">Crash-free</th>
                                <th class="px-5 py-2.5 text-end">Errors</th>
                                <th class="px-5 py-2.5 text-end">New issues</th>
                                <th class="px-5 py-2.5 text-end sm:px-6">Last seen</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($releases as $row)
                                <tr class="text-ink-2 transition hover:bg-subtle/50">
                                    <td class="max-w-[14rem] truncate px-5 py-2.5 sm:px-6">
                                        <a href="{{ $filterUrl(['release' => $row['release']]) }}" class="font-mono text-[0.8125rem] font-medium text-ink hover:text-accent hover:underline">{{ $row['release'] }}</a>
                                        @if ($loop->first)
                                            <span class="chip ms-1 !border-accent/30 !bg-accent-soft !py-0 text-2xs !text-accent-ink">Latest</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-2.5 text-end tabular-nums">{{ number_format($row['sessions']) }}</td>
                                    <td @class([
                                        'px-5 py-2.5 text-end font-medium tabular-nums',
                                        'text-success' => $row['crash_free'] !== null && $row['crash_free'] >= 99,
                                        'text-warning' => $row['crash_free'] !== null && $row['crash_free'] < 99 && $row['crash_free'] >= 95,
                                        'text-danger' => $row['crash_free'] !== null && $row['crash_free'] < 95,
                                    ])>{{ $row['crash_free'] === null ? '—' : $row['crash_free'].'%' }}</td>
                                    <td class="px-5 py-2.5 text-end tabular-nums">{{ number_format($row['errors']) }}</td>
                                    <td class="px-5 py-2.5 text-end tabular-nums {{ $row['new_issues'] > 0 ? 'font-medium text-ink' : '' }}">{{ number_format($row['new_issues']) }}</td>
                                    <td class="whitespace-nowrap px-5 py-2.5 text-end text-xs text-ink-3 sm:px-6">{{ $row['latest']->diffForHumans(short: true) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center gap-1 border-b border-line px-3 pt-3">
                @foreach ($tabs as $value => $label)
                    @php
                        $count = $value === 'all' ? $statusCounts->sum() : ($statusCounts[$value] ?? 0);
                    @endphp
                    <a
                        href="{{ $filterUrl(['status' => $value]) }}"
                        @class([
                            '-mb-px flex items-center gap-2 border-b-2 px-3 pb-2.5 pt-1 text-sm font-medium transition',
                            'border-accent text-ink' => $status === $value,
                            'border-transparent text-ink-3 hover:text-ink' => $status !== $value,
                        ])
                    >
                        {{ $label }}
                        <span class="rounded bg-subtle px-1.5 text-2xs tabular-nums text-ink-2">{{ $count }}</span>
                    </a>
                @endforeach
            </div>

            @if ($groups->isEmpty())
                <div class="px-6 py-16 text-center">
                    <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-lg bg-success-soft text-success">
                        <i class="bx bx-check-shield text-2xl"></i>
                    </div>
                    <p class="mt-3 text-sm font-medium text-ink">No {{ $status === 'all' ? '' : $status }} issues in this range</p>
                    <p class="mt-1 text-sm text-ink-3">Errors from the tracking snippet will show up here automatically.</p>
                </div>
            @else
                <div class="hidden grid-cols-[1fr_6rem_6rem_8rem] gap-4 border-b border-line bg-subtle/50 px-5 py-2 text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3 md:grid">
                    <span>Issue</span>
                    <span class="text-end">Events</span>
                    <span class="text-end">Visitors</span>
                    <span class="text-end">Last seen</span>
                </div>
                <ul class="divide-y divide-line">
                    @foreach ($groups as $group)
                        <li>
                            <a href="{{ route('sites.errors.show', [$site, $group] + ['range' => $range]) }}" class="grid gap-2 px-5 py-3.5 transition hover:bg-subtle/50 md:grid-cols-[1fr_6rem_6rem_8rem] md:items-center md:gap-4">
                                <div class="min-w-0">
                                    <p class="flex items-center gap-2 text-sm">
                                        <span class="font-semibold text-danger">{{ $group->type }}</span>
                                        @if ($group->isServer())
                                            <span class="chip !py-0 text-2xs" title="Reported by the site's backend"><i class="bx bx-server text-xs"></i>Server</span>
                                        @endif
                                        @if ($group->status !== 'unresolved')
                                            <span class="chip !py-0 text-2xs capitalize">{{ $group->status }}</span>
                                        @elseif ($group->regressed_at && $group->regressed_at->gt(now()->subDays(7)))
                                            <span class="chip !border-danger/30 !bg-danger-soft !py-0 text-2xs !text-danger" title="Came back after being resolved">Regressed{{ $group->regressed_release ? ' in '.$group->regressed_release : '' }}</span>
                                        @elseif ($group->first_seen_at->gt(now()->subDay()))
                                            <span class="chip !border-accent/30 !bg-accent-soft !py-0 text-2xs !text-accent-ink">New</span>
                                        @endif
                                        @if ($group->first_release)
                                            <span class="hidden font-mono text-2xs text-ink-3 sm:inline" title="First seen in this release">since {{ $group->first_release }}</span>
                                        @endif
                                    </p>
                                    <p class="mt-0.5 truncate text-sm text-ink" title="{{ $group->message }}">{{ $group->message }}</p>
                                    <p class="mt-0.5 truncate font-mono text-xs text-ink-3">{{ $group->source ? basename(parse_url($group->source, PHP_URL_PATH) ?: $group->source) : 'unknown source' }}</p>
                                </div>
                                <span class="text-sm tabular-nums text-ink md:text-end"><span class="text-ink-3 md:hidden">Events </span>{{ number_format($group->hits) }}</span>
                                <span class="text-sm tabular-nums text-ink-2 md:text-end"><span class="text-ink-3 md:hidden">Visitors </span>{{ number_format($group->affected) }}</span>
                                <span class="text-xs text-ink-3 md:text-end" title="{{ $group->last_seen_at->timezone($site->timezone)->toDayDateTimeString() }}">{{ $group->last_seen_at->diffForHumans(short: true) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <details class="group card text-sm">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-3.5 font-medium text-ink-2 hover:text-ink">
                <span class="flex items-center gap-2"><i class="bx bx-code-alt text-base text-ink-3"></i> How errors are captured</span>
                <i class="bx bx-chevron-down text-lg text-ink-3 transition group-open:rotate-180"></i>
            </summary>
            <div class="space-y-2.5 border-t border-line px-5 pb-5 pt-4 text-ink-2">
                <p>The tracking snippet reports uncaught errors and unhandled promise rejections automatically (up to 10 distinct errors per page load). Report errors you catch yourself with:</p>
                <pre class="code-block"><code>try { checkout() } catch (err) { analytics.captureError(err) }</code></pre>
                <p>Each error comes with breadcrumbs: the last clicks, page changes, network requests and console messages before it. Query strings are removed from URLs and text typed into form fields is never recorded.</p>
                <p>Add <code class="inline-code">data-release="1.4.2"</code> (or a commit SHA) to the script tag to see which release introduced each issue and crash-free sessions per release.</p>
                <p>Server errors (HTTP 5xx) from the page's own requests, or a page that loads with a 5xx, are reported as <code class="inline-code">HttpError</code>. Add <code class="inline-code">data-http-errors="false"</code> to skip them. Include the script on your 500 error page so full-page failures are caught too.</p>
                <p>To opt a page out, add <code class="inline-code">data-errors="false"</code> to the script tag. Errors from scripts on other domains only show as “Script error.” unless those scripts are served with <code class="inline-code">crossorigin</code> and CORS headers.</p>
            </div>
        </details>
    </x-page>
</x-app-layout>
