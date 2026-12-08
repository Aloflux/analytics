@php
    $statusStyles = [
        'unresolved' => 'border-danger/30 bg-danger-soft text-danger',
        'resolved' => 'border-success/30 bg-success-soft text-success',
        'ignored' => 'border-line bg-subtle text-ink-2',
    ];
@endphp

<x-app-layout>
    <x-slot name="title">{{ $error->type }} · Errors · {{ $site->name }}</x-slot>

    <x-page>
        <x-flash />

        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <a href="{{ $backUrl }}" class="inline-flex items-center gap-1 text-sm text-ink-3 hover:text-ink">
                    <i class="bx bx-left-arrow-alt text-base"></i> All issues
                </a>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <h1 class="text-xl font-semibold tracking-tight text-danger sm:text-2xl">{{ $error->type }}</h1>
                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium capitalize {{ $statusStyles[$error->status] }}">{{ $error->status }}</span>
                </div>
                <p class="mt-1 break-words text-[15px] text-ink">{{ $error->message }}</p>
                @if ($error->source)
                    <p class="mt-1 break-all font-mono text-xs text-ink-3">{{ $error->source }}</p>
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-2">
                @foreach (['resolved' => ['Resolve', 'bx-check', 'primary'], 'ignored' => ['Ignore', 'bx-bell-off', 'secondary'], 'unresolved' => ['Reopen', 'bx-revision', 'secondary']] as $value => [$label, $icon, $variant])
                    @continue($error->status === $value)
                    <form method="POST" action="{{ route('sites.errors.update', [$site, $error]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $value }}">
                        <x-button type="submit" :variant="$variant" :icon="$icon">{{ $label }}</x-button>
                    </form>
                @endforeach
            </div>
        </div>

        <x-traffic-filters
            :site="$site"
            :range="$range"
            :range-label="$rangeLabel"
            :from="$from"
            :to="$to"
            :earliest="$earliest"
            :filters="[]"
            :filter-url="$filterUrl"
            :filter-options="[]"
            :refresh="true"
        />

        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px border-b border-line bg-line md:grid-cols-4">
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Events in range" :value="number_format($hits)" icon="bx-error" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Affected visitors" :value="number_format($affected)" icon="bx-user-x" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="First seen" :value="$error->first_seen_at->diffForHumans(short: true)" icon="bx-time-five" :hint="$error->first_seen_at->timezone($site->timezone)->toDayDateTimeString()" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6 sm:py-5" label="Last seen" :value="$error->last_seen_at->diffForHumans(short: true)" icon="bx-history" :hint="number_format($error->occurrences).' events all time'" />
            </div>
            <div class="p-5 sm:p-6">
                <x-chart type="bar" :labels="array_keys($timeseries)" :series="[['label' => 'Events', 'data' => array_values($timeseries), 'tone' => 'danger']]" height="h-40 sm:h-48" />
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-[1fr_20rem] lg:gap-6">
            <x-card title="Stack trace" icon="bx-code-block" description="From the most recent event{{ $latest ? ' · '.$latest->occurred_at->timezone($site->timezone)->format('M j, H:i') : '' }}">
                @if ($latest?->stack)
                    <pre class="code-block max-h-[28rem] whitespace-pre text-[12px] leading-5">{{ $latest->stack }}</pre>
                @elseif ($latest)
                    <p class="rounded-lg border border-dashed border-line px-4 py-6 text-center text-sm text-ink-3">
                        No stack trace was sent{{ $latest->line ? ' · line '.$latest->line.($latest->column ? ':'.$latest->column : '') : '' }}.
                        @if (str_starts_with($error->message, 'Script error'))
                            <br>Cross-origin scripts hide their details unless loaded with <code class="inline-code">crossorigin</code>.
                        @endif
                    </p>
                @endif

                @if ($latest)
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                        @foreach (['Page' => $latest->pathname, 'Browser' => $latest->browser, 'OS' => $latest->os, 'Device' => ucfirst((string) $latest->device_type)] as $term => $value)
                            <div class="min-w-0 rounded-lg bg-subtle/60 px-3 py-2">
                                <dt class="eyebrow">{{ $term }}</dt>
                                <dd class="mt-0.5 truncate text-ink" title="{{ $value }}">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </x-card>

            <div class="grid content-start gap-4 lg:gap-6">
                <x-breakdown title="Pages" icon="bx-file" :rows="$topPages" column="Events" />
                <x-breakdown title="Browsers" icon="bx-window" :rows="$topBrowsers" column="Events" />
                <x-breakdown title="Operating systems" icon="bx-chip" :rows="$topOs" column="Events" />
            </div>
        </div>

        <section class="card overflow-hidden">
            <div class="px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-list-ul text-lg text-ink-3"></i> Recent events</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-y border-line bg-subtle/60">
                        <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                            <th class="px-5 py-2.5 sm:px-6">Time</th>
                            <th class="px-5 py-2.5">Page</th>
                            <th class="px-5 py-2.5">Browser</th>
                            <th class="px-5 py-2.5">OS</th>
                            <th class="px-5 py-2.5">Device</th>
                            <th class="px-5 py-2.5 sm:px-6">Kind</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($recent as $event)
                            <tr class="text-ink-2">
                                <td class="whitespace-nowrap px-5 py-2.5 tabular-nums text-ink-3 sm:px-6">{{ $event->occurred_at->timezone($site->timezone)->format('M j, H:i:s') }}</td>
                                <td class="max-w-[16rem] truncate px-5 py-2.5 font-mono text-[0.8125rem] text-ink">{{ $event->pathname }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5">{{ $event->browser }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5">{{ $event->os }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5 capitalize">{{ $event->device_type }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5 sm:px-6">{{ $event->handled ? 'Captured' : 'Uncaught' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </x-page>
</x-app-layout>
