@php
    $tone = [
        'ok' => ['text-success', 'bx-check-circle', 'All systems normal', '!border-success/30 !bg-success-soft !text-success'],
        'warn' => ['text-warning', 'bx-error', 'Needs attention', '!border-warning/30 !bg-warning-soft !text-warning'],
        'fail' => ['text-danger', 'bx-x-circle', 'Degraded', '!border-danger/30 !bg-danger-soft !text-danger'],
    ];
    $bytes = $platform['database_bytes'];
    $size = $bytes === null ? '—' : \Illuminate\Support\Number::fileSize($bytes, precision: 1);
@endphp

<x-app-layout>
    <x-slot name="title">Overview</x-slot>

    <x-page width="max-w-7xl">
        <x-flash />

        <x-page-header title="Overview" description="Accounts and platform health across this installation.">
            <x-slot name="actions">
                <x-refresh-picker />
                <x-button :href="route('admin.users.create')" icon="bx-user-plus">New user</x-button>
            </x-slot>
        </x-page-header>

        {{-- Accounts --}}
        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px bg-line md:grid-cols-3 xl:grid-cols-6">
                @foreach ([
                    ['Users', $users['total'], 'bx-group', null, route('admin.users.index')],
                    ['New · 7 days', $users['new_7d'], 'bx-user-plus', null, null],
                    ['New · 30 days', $users['new_30d'], 'bx-calendar', null, null],
                    ['Active · 30 days', $users['active_30d'], 'bx-log-in-circle', 'signed in', null],
                    ['Suspended', $users['suspended'], 'bx-block', null, route('admin.users.index', ['filter' => 'suspended'])],
                    ['Unverified', $users['unverified'], 'bx-envelope', null, route('admin.users.index', ['filter' => 'unverified'])],
                ] as [$label, $value, $icon, $hint, $href])
                    @if ($href)
                        <a href="{{ $href }}" class="bg-surface transition hover:bg-subtle/50"><x-stat class="px-5 py-4" :label="$label" :value="number_format($value)" :icon="$icon" :hint="$hint" /></a>
                    @else
                        <x-stat class="bg-surface px-5 py-4" :label="$label" :value="number_format($value)" :icon="$icon" :hint="$hint" />
                    @endif
                @endforeach
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:gap-6">
            <x-card title="Sign-ups · last 30 days" icon="bx-bar-chart-alt-2">
                <x-chart type="bar" :labels="$signupLabels" :series="[['label' => 'Sign-ups', 'data' => $signupSeries, 'tone' => 'accent']]" height="h-56" />
            </x-card>

            <section class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-user-plus text-lg text-ink-3"></i> Newest accounts</h2>
                    <a href="{{ route('admin.users.index') }}" class="text-xs font-medium text-accent hover:underline">All users</a>
                </div>
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($recentUsers as $u)
                        <li>
                            <a href="{{ route('admin.users.show', $u) }}" class="flex items-center gap-3 px-5 py-2.5 transition hover:bg-subtle/50">
                                @include('admin.users.partials.avatar', ['user' => $u])
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium text-ink">{{ $u->name }}</span>
                                    <span class="block truncate text-xs text-ink-3">{{ $u->email }}</span>
                                </span>
                                <span class="shrink-0 text-xs text-ink-3">{{ $u->created_at?->diffForHumans(short: true) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        {{-- Platform --}}
        <section class="card overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-server text-lg text-ink-3"></i> Platform</h2>
                <span class="chip whitespace-nowrap {{ $tone[$overall][3] }}"><i class="bx {{ $tone[$overall][1] }} text-sm"></i> {{ $tone[$overall][2] }}</span>
            </div>
            <div class="grid grid-cols-2 gap-px border-y border-line bg-line md:grid-cols-5">
                <x-stat class="bg-surface px-5 py-4" label="Sites tracked" :value="number_format($platform['sites'])" icon="bx-globe" />
                <x-stat class="bg-surface px-5 py-4" label="Sites down now" :value="number_format($platform['sites_down'])" icon="bx-pulse" />
                <x-stat class="bg-surface px-5 py-4" label="Pageviews today" :value="number_format($platform['pageviews_today'])" icon="bx-show" />
                <x-stat class="bg-surface px-5 py-4" label="JS errors today" :value="number_format($platform['errors_today'])" icon="bx-bug" />
                <x-stat class="col-span-2 bg-surface px-5 py-4 md:col-span-1" label="Database size" :value="$size" icon="bx-data" />
            </div>
            <div class="grid gap-px bg-line sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($checks as $name => $check)
                    <a href="{{ route('system') }}" class="flex items-center gap-2.5 bg-surface px-5 py-3 transition hover:bg-subtle/50">
                        <i class="bx {{ $tone[$check['status']][1] }} text-lg {{ $tone[$check['status']][0] }}"></i>
                        <span class="flex-1 text-sm font-medium text-ink">{{ $name }}</span>
                        <span class="truncate text-sm tabular-nums text-ink-3">{{ $check['value'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-2 lg:gap-6">
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-error-alt text-lg text-ink-3"></i> App exceptions <span class="rounded-full bg-subtle px-1.5 text-2xs tabular-nums text-ink-2">{{ $unresolvedExceptions }}</span></h2>
                    <a href="{{ route('system') }}" class="text-xs font-medium text-accent hover:underline">System</a>
                </div>
                @if ($exceptions->isEmpty())
                    <p class="border-t border-line px-5 py-8 text-center text-sm text-ink-3"><i class="bx bx-check-shield me-1 align-middle text-lg text-success"></i>No unresolved exceptions.</p>
                @else
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($exceptions as $exception)
                            <li>
                                <a href="{{ route('system.exceptions.show', $exception) }}" class="flex items-center gap-3 px-5 py-2.5 transition hover:bg-subtle/50">
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold text-danger">{{ class_basename($exception->class) }}</span>
                                        <span class="block truncate text-xs text-ink-3">{{ $exception->message }}</span>
                                    </span>
                                    <span class="shrink-0 text-xs tabular-nums text-ink-3">{{ number_format($exception->occurrences) }}× · {{ $exception->last_seen_at->diffForHumans(short: true) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-history text-lg text-ink-3"></i> Recent admin activity</h2>
                    <a href="{{ route('admin.activity') }}" class="text-xs font-medium text-accent hover:underline">Activity log</a>
                </div>
                @if ($activity->isEmpty())
                    <p class="border-t border-line px-5 py-8 text-center text-sm text-ink-3">No admin actions yet.</p>
                @else
                    <ul class="divide-y divide-line border-t border-line">
                        @foreach ($activity as $entry)
                            <li class="flex items-baseline gap-3 px-5 py-2.5 text-sm">
                                <p class="min-w-0 flex-1 truncate text-ink">
                                    <span class="text-ink-3">{{ $entry->actor?->name ?? 'Deleted admin' }}:</span>
                                    {{ $entry->description }} <span class="text-ink-3">· {{ $entry->subject_email }}</span>
                                </p>
                                <span class="shrink-0 text-xs text-ink-3">{{ $entry->created_at->diffForHumans(short: true) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </x-page>
</x-app-layout>
