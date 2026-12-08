@php
    $tone = [
        'ok' => ['bg-success', 'text-success', 'bx-check-circle'],
        'warn' => ['bg-warning', 'text-warning', 'bx-error'],
        'fail' => ['bg-danger', 'text-danger', 'bx-x-circle'],
    ];
    $overall = collect($checks)->contains(fn ($c) => $c['status'] === 'fail') ? 'fail'
        : (collect($checks)->contains(fn ($c) => $c['status'] === 'warn') ? 'warn' : 'ok');
@endphp

<x-app-layout>
    <x-slot name="title">System</x-slot>

    <x-page width="max-w-7xl">
        <x-flash />

        <x-page-header title="System">
            <x-slot name="badge">
                <span class="chip {{ ['ok' => '!border-success/30 !bg-success-soft !text-success', 'warn' => '!border-warning/30 !bg-warning-soft !text-warning', 'fail' => '!border-danger/30 !bg-danger-soft !text-danger'][$overall] }}">
                    <i class="bx {{ $tone[$overall][2] }} text-sm"></i>
                    {{ ['ok' => 'All systems normal', 'warn' => 'Needs attention', 'fail' => 'Degraded'][$overall] }}
                </span>
            </x-slot>
            <x-slot name="meta">
                Super admin view · @foreach ($versions as $k => $v){{ $k }} {{ $v }}@if (! $loop->last) · @endif @endforeach
            </x-slot>
            <x-slot name="actions">
                <x-refresh-picker />
            </x-slot>
        </x-page-header>

        {{-- Totals --}}
        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px bg-line md:grid-cols-5">
                <a href="{{ route('admin.users.index') }}" class="bg-surface transition hover:bg-subtle/50"><x-stat class="px-5 py-4" label="Users" :value="number_format($totals['users'])" icon="bx-group" /></a>
                <x-stat class="bg-surface px-5 py-4" label="Sites" :value="number_format($totals['sites'])" icon="bx-globe" />
                <x-stat class="bg-surface px-5 py-4" label="Sites down" :value="number_format($totals['down'])" icon="bx-pulse" />
                <x-stat class="bg-surface px-5 py-4" label="Pageviews today" :value="number_format($totals['pageviews_today'])" icon="bx-show" />
                <x-stat class="bg-surface px-5 py-4" label="Exceptions · 24h" :value="number_format($totals['exceptions_24h'])" icon="bx-error" hint="distinct, seen in last 24h" />
            </div>
        </section>

        {{-- Health checks --}}
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($checks as $name => $check)
                <div class="card flex items-start gap-3 p-4">
                    <i class="bx {{ $tone[$check['status']][2] }} mt-0.5 text-xl {{ $tone[$check['status']][1] }}"></i>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-2">
                            <p class="text-sm font-semibold text-ink">{{ $name }}</p>
                            <p class="truncate text-sm tabular-nums text-ink-2">{{ $check['value'] }}</p>
                        </div>
                        <p class="mt-0.5 truncate text-xs text-ink-3" title="{{ $check['detail'] }}">{{ $check['detail'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Traffic vs errors, all sites --}}
        <x-card title="All sites · last 24 hours" icon="bx-line-chart" description="Pageviews and JavaScript errors per hour across every site.">
            <x-chart
                type="bar"
                :labels="$chartLabels"
                :date-labels="false"
                :series="[
                    ['label' => 'Pageviews', 'data' => $trafficSeries, 'tone' => 'accent'],
                    ['label' => 'JS errors', 'data' => $errorSeries, 'tone' => 'danger'],
                ]"
            />
        </x-card>

        {{-- Application exceptions --}}
        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 pt-4 sm:px-6">
                <div class="pb-3">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-error-alt text-lg text-ink-3"></i> Application exceptions</h2>
                    <p class="mt-0.5 text-sm text-ink-3">Server-side errors thrown by this app, grouped by class and location.</p>
                </div>
                <div class="flex items-end gap-1">
                    @foreach (['unresolved' => 'Unresolved', 'resolved' => 'Resolved'] as $value => $label)
                        <a href="{{ route('system', ['status' => $value]) }}" @class([
                            '-mb-px flex items-center gap-2 border-b-2 px-3 pb-2.5 text-sm font-medium',
                            'border-accent text-ink' => $status === $value,
                            'border-transparent text-ink-3 hover:text-ink' => $status !== $value,
                        ])>
                            {{ $label }} <span class="rounded-full bg-subtle px-1.5 text-2xs tabular-nums text-ink-2">{{ $exceptionCounts[$value] ?? 0 }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            @if ($exceptions->isEmpty())
                <div class="px-6 py-12 text-center">
                    <i class="bx bx-check-shield text-2xl text-success"></i>
                    <p class="mt-1.5 text-sm text-ink-3">No {{ $status }} exceptions.</p>
                </div>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($exceptions as $exception)
                        <li>
                            <a href="{{ route('system.exceptions.show', $exception) }}" class="grid gap-1 px-5 py-3.5 transition hover:bg-subtle/50 sm:grid-cols-[1fr_6rem_8rem] sm:items-center sm:gap-4 sm:px-6">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-danger">{{ class_basename($exception->class) }}</p>
                                    <p class="truncate text-sm text-ink">{{ $exception->message }}</p>
                                    <p class="truncate font-mono text-xs text-ink-3">{{ $exception->file }}:{{ $exception->line }}</p>
                                </div>
                                <span class="text-sm tabular-nums text-ink sm:text-end">{{ number_format($exception->occurrences) }}×</span>
                                <span class="text-xs text-ink-3 sm:text-end">{{ $exception->last_seen_at->diffForHumans(short: true) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if ($status === 'resolved')
                    <form method="POST" action="{{ route('system.exceptions.clear') }}" class="border-t border-line px-5 py-3 text-end sm:px-6" onsubmit="return confirm('Delete all resolved exceptions?')">
                        @csrf
                        @method('DELETE')
                        <x-button type="submit" variant="danger-ghost" size="sm" icon="bx-trash">Clear resolved</x-button>
                    </form>
                @endif
            @endif
        </section>

        {{-- Sites --}}
        <section class="card overflow-hidden">
            <div class="px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-globe text-lg text-ink-3"></i> All sites</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-y border-line bg-subtle/60">
                        <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                            <th class="px-5 py-2.5 sm:px-6">Site</th>
                            <th class="px-5 py-2.5">Owner</th>
                            <th class="px-5 py-2.5">Uptime</th>
                            <th class="px-5 py-2.5 text-end">Pageviews today</th>
                            <th class="px-5 py-2.5 text-end sm:px-6">Open issues</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($sites as $s)
                            <tr class="text-ink-2 hover:bg-subtle/50">
                                <td class="px-5 py-2.5 sm:px-6">
                                    <span class="flex items-center gap-2.5 font-medium text-ink">
                                        <x-site-avatar :site="$s" size="sm" /> {{ $s->domain }}
                                    </span>
                                </td>
                                <td class="px-5 py-2.5">
                                    @if ($s->user)
                                        <a href="{{ route('admin.users.show', $s->user) }}" class="hover:text-accent hover:underline">{{ $s->user->email }}</a>
                                    @endif
                                </td>
                                <td class="px-5 py-2.5">
                                    @if (! $s->uptime_enabled)
                                        <span class="text-ink-3">Paused</span>
                                    @elseif ($s->uptime_status === 'down')
                                        <span class="inline-flex items-center gap-1.5 font-medium text-danger"><span class="h-1.5 w-1.5 rounded-full bg-danger"></span>Down</span>
                                    @elseif ($s->uptime_status === 'up')
                                        <span class="inline-flex items-center gap-1.5 text-success"><span class="h-1.5 w-1.5 rounded-full bg-success"></span>Up</span>
                                    @else
                                        <span class="text-ink-3">—</span>
                                    @endif
                                </td>
                                <td class="px-5 py-2.5 text-end tabular-nums">{{ number_format($s->pageviews_today) }}</td>
                                <td class="px-5 py-2.5 text-end tabular-nums sm:px-6">
                                    <span class="{{ $s->unresolved_issues ? 'font-medium text-danger' : '' }}">{{ $s->unresolved_issues }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </x-page>
</x-app-layout>
