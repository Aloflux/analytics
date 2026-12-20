@php

    $status = $site->uptime_status;
    $human = fn (int $seconds) => $seconds < 60 ? $seconds.'s' : \Carbon\CarbonInterval::seconds($seconds)->cascade()->forHumans(['short' => true, 'parts' => 2]);
    $barTone = fn (?float $p) => match (true) {
        $p === null => 'bg-line',
        $p >= 99.9 => 'bg-success',
        $p >= 98 => 'bg-warning',
        default => 'bg-danger',
    };
    $pctTone = fn (?float $p) => match (true) {
        $p === null => 'text-ink-3',
        $p >= 99.9 => 'text-success',
        $p >= 98 => 'text-warning',
        default => 'text-danger',
    };

    // Shade downtime on the response-time chart (Grafana-style annotations).
    $labels = array_column($responseSeries, 't');
    $annotations = [];
    $openAt = null;
    foreach ($responseSeries as $i => $point) {
        if (! $point['up'] && $openAt === null) {
            $openAt = $i;
        }
        if ($point['up'] && $openAt !== null) {
            $annotations[] = ['from' => $openAt, 'to' => $i - 1];
            $openAt = null;
        }
    }
    if ($openAt !== null) {
        $annotations[] = ['from' => $openAt, 'to' => count($responseSeries) - 1];
    }
@endphp

<x-app-layout>
    <x-slot name="title">Uptime · {{ $site->name }}</x-slot>

    <x-page>
        <x-flash />

        <x-page-header title="Uptime">
            <x-slot name="badge">
                @if (! $site->uptime_enabled)
                    <span class="chip"><i class="bx bx-pause text-sm"></i> Paused</span>
                @elseif ($status === 'up')
                    <span class="chip !border-success/30 !bg-success-soft !text-success"><span class="live-dot h-1.5 w-1.5 rounded-full bg-success"></span> Operational</span>
                @elseif ($status === 'down')
                    <span class="chip !border-danger/30 !bg-danger-soft !text-danger"><span class="h-1.5 w-1.5 rounded-full bg-danger"></span> Down</span>
                @else
                    <span class="chip"><span class="h-1.5 w-1.5 rounded-full bg-line-strong"></span> Waiting for first check</span>
                @endif
            </x-slot>
            <x-slot name="meta">
                {{ $site->uptimeTarget() }} · checked every {{ $intervalMinutes }} {{ Str::plural('minute', $intervalMinutes) }}
                @if ($site->uptime_checked_at)
                    · last {{ $site->uptime_checked_at->diffForHumans() }}
                @endif
            </x-slot>
            <x-slot name="actions">
                <x-refresh-picker />
                @can('update', $site)
                    @if ($site->uptime_enabled)
                        <form method="POST" action="{{ route('sites.uptime.check', $site) }}">
                            @csrf
                            <x-button type="submit" variant="secondary" icon="bx-play-circle">Check now</x-button>
                        </form>
                    @endif
                    <x-button variant="secondary" :href="route('sites.edit', $site).'#monitoring'" icon="bx-cog" icon-only title="Monitoring settings" aria-label="Monitoring settings" />
                @endcan
            </x-slot>
        </x-page-header>

        @if ($openIncident)
            <div class="flex items-start gap-3 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-ink">
                <i class="bx bx-error-circle mt-px text-lg text-danger"></i>
                <p class="flex-1">
                    <span class="font-semibold">Down for {{ $human($openIncident->durationSeconds()) }}.</span>
                    {{ $openIncident->cause }} — since {{ $openIncident->started_at->timezone($site->timezone)->format('M j, H:i') }}.
                </p>
            </div>
        @endif

        @unless ($site->uptime_enabled)
            <div class="card px-6 py-14 text-center">
                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-lg bg-subtle text-ink-3"><i class="bx bx-pulse text-2xl"></i></div>
                <p class="mt-3 text-sm font-medium text-ink">Uptime monitoring is paused for this site</p>
                <p class="mt-1 text-sm text-ink-3">Turn it on to check {{ $site->domain }} every {{ $intervalMinutes }} minutes and get an email when it goes down.</p>
                @can('update', $site)
                    <x-button :href="route('sites.edit', $site).'#monitoring'" class="mt-5">Monitoring settings</x-button>
                @endcan
            </div>
        @endunless

        {{-- Availability --}}
        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px border-b border-line bg-line md:grid-cols-5">
                @foreach ($percentages as $label => $pct)
                    <div class="bg-surface px-5 py-4 sm:px-6 sm:py-5">
                        <div class="text-xs font-medium text-ink-3">Uptime · {{ $label }}</div>
                        <p class="mt-1.5 text-2xl font-semibold tabular-nums tracking-tight sm:text-[1.75rem] {{ $pctTone($pct) }}">{{ $pct === null ? '—' : rtrim(rtrim(number_format($pct, 2), '0'), '.').'%' }}</p>
                    </div>
                @endforeach
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Avg. response · 24h" :value="$avgResponse === null ? '—' : number_format($avgResponse).' ms'" icon="bx-tachometer" />
            </div>

            <div class="p-5 sm:p-6">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-ink">Last 90 days</h2>
                    <div class="flex items-center gap-3 text-2xs text-ink-3">
                        <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-success"></span> ≥ 99.9%</span>
                        <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-warning"></span> ≥ 98%</span>
                        <span class="flex items-center gap-1"><span class="h-2 w-2 rounded-sm bg-danger"></span> lower</span>
                    </div>
                </div>
                <div class="flex h-9 items-stretch gap-[2px]">
                    @foreach ($dailyBars as $bar)
                        <div class="group relative flex-1">
                            <div class="h-full rounded-[2px] transition-opacity group-hover:opacity-70 {{ $barTone($bar['percent']) }}"></div>
                            <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-2 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-ink px-2 py-1 text-xs text-canvas shadow-pop group-hover:block">
                                {{ \Illuminate\Support\Carbon::parse($bar['date'])->format('M j') }} ·
                                {{ $bar['percent'] === null ? 'No data' : $bar['percent'].'%' }}
                                @if ($bar['failed'] > 0) · {{ $bar['failed'] }} failed @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1.5 flex justify-between text-2xs text-ink-3">
                    <span>90 days ago</span><span>Today</span>
                </div>
            </div>
        </section>

        {{-- Response time --}}
        <x-card title="Response time · last 24 hours" icon="bx-tachometer" :description="'Downtime is shaded red. Slower than '.number_format($slowThreshold).' ms counts as slow.'">
            @if ($responseSeries === [])
                <p class="rounded-lg border border-dashed border-line px-4 py-10 text-center text-sm text-ink-3">No checks in the last 24 hours yet.</p>
            @else
                <x-chart
                    :labels="$labels"
                    :series="[['label' => 'Response', 'data' => array_column($responseSeries, 'ms'), 'tone' => 'accent']]"
                    :annotations="$annotations"
                    unit=" ms"
                />
            @endif
        </x-card>

        {{-- Incidents --}}
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-error-alt text-lg text-ink-3"></i> Incidents</h2>
                @if ($lastCheck)
                    <span class="text-xs text-ink-3">
                        Last check: {{ $lastCheck->is_up ? 'HTTP '.$lastCheck->status_code.' · '.$lastCheck->response_ms.' ms' : $lastCheck->error }}
                    </span>
                @endif
            </div>
            @if ($incidents->isEmpty())
                <div class="border-t border-line px-6 py-12 text-center">
                    <i class="bx bx-check-shield text-2xl text-success"></i>
                    <p class="mt-1.5 text-sm text-ink-3">No downtime recorded.</p>
                </div>
            @else
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($incidents as $incident)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 sm:px-6">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg {{ $incident->resolved_at ? 'bg-subtle text-ink-3' : 'bg-danger-soft text-danger' }}">
                                <i class="bx {{ $incident->resolved_at ? 'bx-check' : 'bx-error' }} text-lg"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium text-ink" title="{{ $incident->cause }}">{{ $incident->cause }}</p>
                                @if ($incident->response_excerpt)
                                    <details class="mt-1">
                                        <summary class="cursor-pointer select-none text-xs text-ink-3 hover:text-ink">What the page said</summary>
                                        <pre class="code-block mt-1.5 max-h-48 whitespace-pre-wrap break-words text-[12px] leading-5">{{ $incident->response_excerpt }}</pre>
                                    </details>
                                @endif
                                <p class="text-xs text-ink-3">
                                    {{ $incident->started_at->timezone($site->timezone)->format('M j, Y H:i') }}
                                    @if ($incident->resolved_at)
                                        → {{ $incident->resolved_at->timezone($site->timezone)->format('H:i') }}
                                    @else
                                        → ongoing
                                    @endif
                                </p>
                            </div>
                            <span class="chip tabular-nums {{ $incident->resolved_at ? '' : '!border-danger/30 !text-danger' }}">{{ $human($incident->durationSeconds()) }}</span>
                            <x-copy-button size="sm" :icon-only="true" label="Copy incident" :text="implode(PHP_EOL, array_filter([
                                $site->domain.' down: '.$incident->cause,
                                'Started: '.$incident->started_at->timezone($site->timezone)->format('Y-m-d H:i:s T'),
                                'Ended: '.($incident->resolved_at?->timezone($site->timezone)->format('Y-m-d H:i:s T') ?? 'ongoing'),
                                $incident->status_code ? 'Status code: '.$incident->status_code : null,
                                $incident->response_excerpt ? PHP_EOL.'What the page said:'.PHP_EOL.$incident->response_excerpt : null,
                            ]))" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </x-page>
</x-app-layout>
