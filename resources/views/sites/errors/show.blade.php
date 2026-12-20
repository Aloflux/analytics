@php
    $statusStyles = [
        'unresolved' => 'border-danger/30 bg-danger-soft text-danger',
        'resolved' => 'border-success/30 bg-success-soft text-success',
        'ignored' => 'border-line bg-subtle text-ink-2',
    ];
    $crumbIcons = [
        'click' => 'bx-pointer', 'navigation' => 'bx-navigation', 'fetch' => 'bx-transfer-alt',
        'xhr' => 'bx-transfer-alt', 'console' => 'bx-terminal', 'error' => 'bx-error',
    ];
    $crumbs = $latestWithCrumbs?->breadcrumbs ?? [];
    $errorTime = collect($crumbs)->max('t') ?: 0;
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
                    @if ($error->isServer())
                        <span class="chip" title="Reported by the site's backend"><i class="bx bx-server text-sm text-ink-3"></i>Server</span>
                    @endif
                    <span class="inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-medium capitalize {{ $statusStyles[$error->status] }}">{{ $error->status }}</span>
                </div>
                <p class="mt-1 break-words text-[15px] text-ink">{{ $error->message }}</p>
                @if ($error->type === 'HttpError' && ! $error->isServer() && ! $site->server_key)
                    <p class="mt-2 text-sm text-ink-3"><i class="bx bx-info-circle align-[-2px]"></i> The browser only sees the status code. To see the exception behind it, <a href="{{ route('sites.edit', $site) }}#server-errors" class="font-medium text-accent hover:underline">report server errors</a> from the site’s backend.</p>
                @endif
                @if ($error->source)
                    <p class="mt-1 break-all font-mono text-xs text-ink-3">{{ $error->source }}{{ $error->isServer() && $latest?->line ? ':'.$latest->line : '' }}</p>
                @endif
                @if ($error->first_release || $error->last_release || $error->regressed_at)
                    <div class="mt-2.5 flex flex-wrap gap-2 text-xs">
                        @if ($error->first_release)
                            <a href="{{ route('sites.errors', [$site, 'release' => $error->first_release, 'status' => 'all', 'range' => $range]) }}" class="chip hover:text-ink" title="The first event of this issue came from this release"><i class="bx bx-purchase-tag text-sm text-ink-3"></i>First seen in <span class="font-mono text-ink">{{ $error->first_release }}</span></a>
                        @endif
                        @if ($error->last_release && $error->last_release !== $error->first_release)
                            <span class="chip"><i class="bx bx-purchase-tag text-sm text-ink-3"></i>Latest in <span class="font-mono text-ink">{{ $error->last_release }}</span></span>
                        @endif
                        @if ($error->regressed_at)
                            <span class="chip !border-danger/30 !bg-danger-soft !text-danger" title="{{ $error->regressed_at->timezone($site->timezone)->toDayDateTimeString() }}"><i class="bx bx-revision text-sm"></i>Regressed{{ $error->regressed_release ? ' in '.$error->regressed_release : '' }} · {{ $error->regressed_at->diffForHumans(short: true) }}</span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <x-copy-button :text="$copyText" label="Copy error" title="Copy the error, where it happened and the stack trace as text" />
                @can('update', $site)
                @foreach (['resolved' => ['Resolve', 'bx-check', 'primary'], 'ignored' => ['Ignore', 'bx-bell-off', 'secondary'], 'unresolved' => ['Reopen', 'bx-revision', 'secondary']] as $value => [$label, $icon, $variant])
                    @continue($error->status === $value)
                    <form method="POST" action="{{ route('sites.errors.update', [$site, $error]) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="{{ $value }}">
                        <x-button type="submit" :variant="$variant" :icon="$icon">{{ $label }}</x-button>
                    </form>
                @endforeach
                @endcan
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
                    <x-slot:actions>
                        <x-copy-button :text="$error->type.': '.$error->message.PHP_EOL.$latest->stack" size="sm" />
                    </x-slot:actions>
                @endif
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
                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                        @foreach ($error->isServer()
                            ? ['Request' => trim($latest->request_method.' '.$latest->pathname), 'Host' => $latest->hostname, 'Environment' => $latest->environment, 'Browser' => $latest->browser, 'Release' => $latest->release]
                            : ['Page' => $latest->pathname, 'Browser' => $latest->browser, 'OS' => $latest->os, 'Device' => ucfirst((string) $latest->device_type), 'Release' => $latest->release] as $term => $value)
                            <div class="min-w-0 rounded-lg bg-subtle/60 px-3 py-2">
                                <dt class="eyebrow">{{ $term }}</dt>
                                <dd class="mt-0.5 truncate text-ink" title="{{ $value }}">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </x-card>

            <div class="grid content-start gap-4 lg:gap-6">
                @if (count($topReleases) > 0)
                    <x-breakdown title="Releases" icon="bx-purchase-tag" :rows="$topReleases" column="Events" />
                @endif
                <x-breakdown :title="$error->isServer() ? 'Endpoints' : 'Pages'" icon="bx-file" :rows="$topPages" column="Events" />
                @if ($error->isServer())
                    @if (count($topEnvironments) > 0)
                        <x-breakdown title="Environments" icon="bx-server" :rows="$topEnvironments" column="Events" />
                    @endif
                @else
                    <x-breakdown title="Browsers" icon="bx-window" :rows="$topBrowsers" column="Events" />
                    <x-breakdown title="Operating systems" icon="bx-chip" :rows="$topOs" column="Events" />
                @endif
            </div>
        </div>

@unless ($error->isServer())
                <x-card title="Breadcrumbs" icon="bx-git-commit" :description="$crumbs ? 'What happened before the error · '.$latestWithCrumbs->occurred_at->timezone($site->timezone)->format('M j, H:i') : null">
            @if ($crumbs === [])
                <p class="rounded-lg border border-dashed border-line px-4 py-6 text-center text-sm text-ink-3">
                    No breadcrumbs yet. They’re recorded by the current tracking snippet; events sent by older cached copies of it don’t include them.
                </p>
            @else
                <ol class="relative space-y-0.5 border-s border-line ps-0">
                    @foreach ($crumbs as $crumb)
                        @php
                            $offset = $errorTime && $crumb['t'] ? ($crumb['t'] - $errorTime) / 1000 : null;
                            $isError = ($crumb['l'] ?? 'info') === 'error';
                            $isWarning = ($crumb['l'] ?? 'info') === 'warning';
                        @endphp
                        <li @class([
                            'grid grid-cols-[1.75rem_5.5rem_minmax(0,1fr)_auto] items-start gap-2 rounded-md py-1.5 pe-2 text-sm',
                            'bg-danger-soft/60' => $loop->last && $crumb['c'] === 'error',
                        ])>
                            <span @class([
                                '-ms-[0.8rem] flex h-6 w-6 items-center justify-center rounded-full border bg-surface',
                                'border-danger/40 text-danger' => $isError,
                                'border-warning/40 text-warning' => $isWarning,
                                'border-line text-ink-3' => ! $isError && ! $isWarning,
                            ])><i class="bx {{ $crumbIcons[$crumb['c']] ?? 'bx-circle' }} text-[13px]"></i></span>
                            <span class="pt-0.5 text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">{{ $crumb['c'] }}</span>
                            <span @class(['break-words pt-px font-mono text-[12px] leading-5', 'text-danger' => $isError, 'text-ink' => ! $isError])>{{ $crumb['m'] }}@isset($crumb['ms'])<span class="text-ink-3"> · {{ number_format($crumb['ms']) }} ms</span>@endisset</span>
                            <span class="whitespace-nowrap pt-0.5 text-end text-2xs tabular-nums text-ink-3">{{ $offset === null ? '' : ($offset == 0 ? 'error' : number_format($offset, 1).'s') }}</span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-card>
        @endunless

        <section class="card overflow-hidden">
            <div class="px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-list-ul text-lg text-ink-3"></i> Recent events</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-y border-line bg-subtle/60">
                        <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                            <th class="px-5 py-2.5 sm:px-6">Time</th>
                            <th class="px-5 py-2.5">{{ $error->isServer() ? 'Request' : 'Page' }}</th>
                            @if ($error->isServer())
                                <th class="px-5 py-2.5">Environment</th>
                            @else
                                <th class="px-5 py-2.5">Browser</th>
                                <th class="px-5 py-2.5">OS</th>
                                <th class="px-5 py-2.5">Device</th>
                            @endif
                            <th class="px-5 py-2.5">Release</th>
                            <th class="px-5 py-2.5 sm:px-6">Kind</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($recent as $event)
                            <tr class="text-ink-2">
                                <td class="whitespace-nowrap px-5 py-2.5 tabular-nums text-ink-3 sm:px-6">{{ $event->occurred_at->timezone($site->timezone)->format('M j, H:i:s') }}</td>
                                <td class="max-w-[16rem] truncate px-5 py-2.5 font-mono text-[0.8125rem] text-ink">{{ $error->isServer() ? trim($event->request_method.' '.$event->pathname) : $event->pathname }}</td>
                                @if ($error->isServer())
                                    <td class="whitespace-nowrap px-5 py-2.5">{{ $event->environment ?? '—' }}</td>
                                @else
                                    <td class="whitespace-nowrap px-5 py-2.5">{{ $event->browser }}</td>
                                    <td class="whitespace-nowrap px-5 py-2.5">{{ $event->os }}</td>
                                    <td class="whitespace-nowrap px-5 py-2.5 capitalize">{{ $event->device_type }}</td>
                                @endif
                                <td class="whitespace-nowrap px-5 py-2.5 font-mono text-[0.8125rem]">{{ $event->release ?? '—' }}</td>
                                <td class="whitespace-nowrap px-5 py-2.5 sm:px-6">{{ $error->isServer() ? 'Server' : ($event->handled ? 'Captured' : 'Uncaught') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </x-page>
</x-app-layout>
