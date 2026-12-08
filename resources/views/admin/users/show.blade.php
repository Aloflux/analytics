@php
    $totals = [
        'pageviews' => $sites->sum('events_count'),
        'errors' => $sites->sum('error_events_count'),
        'checks' => $sites->sum('uptime_checks_count'),
    ];
@endphp

<x-app-layout>
    <x-slot name="title">{{ $user->name }} · Users</x-slot>

    <x-page width="max-w-6xl">
        <x-flash />

        <x-page-header :title="$user->name">
            <x-slot name="leading">@include('admin.users.partials.avatar', ['user' => $user, 'size' => 'lg'])</x-slot>
            <x-slot name="badge"><div class="flex flex-wrap gap-1.5">@include('admin.users.partials.status', ['user' => $user])</div></x-slot>
            <x-slot name="meta">
                {{ $user->email }} · joined {{ $user->created_at?->format('M j, Y') }} · last sign-in {{ $user->last_login_at?->diffForHumans() ?? 'never' }}
            </x-slot>
            <x-slot name="actions">
                <form method="POST" action="{{ route('admin.users.password-reset', $user) }}">
                    @csrf
                    <x-button type="submit" variant="secondary" icon="bx-key">Send password reset</x-button>
                </form>
                <x-button variant="secondary" :href="route('admin.users.export', $user)" icon="bx-download">Export data</x-button>
            </x-slot>
        </x-page-header>

        @if ($user->isSuspended())
            <div class="flex items-start gap-3 rounded-xl border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-ink">
                <i class="bx bx-block mt-px text-lg text-danger"></i>
                <p class="flex-1">
                    <span class="font-semibold">Suspended {{ $user->suspended_at->diffForHumans() }}.</span>
                    {{ $user->suspension_reason ? rtrim($user->suspension_reason, '.').'.' : 'No reason given.' }} They can’t sign in; their sites keep collecting data.
                </p>
            </div>
        @endif

        {{-- Data owned --}}
        <section class="card overflow-hidden">
            <div class="grid grid-cols-2 gap-px border-b border-line bg-line md:grid-cols-4">
                <x-stat class="bg-surface px-5 py-4 sm:px-6" label="Sites" :value="number_format($sites->count())" icon="bx-globe" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6" label="Pageviews stored" :value="number_format($totals['pageviews'])" icon="bx-show" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6" label="JS errors stored" :value="number_format($totals['errors'])" icon="bx-bug" />
                <x-stat class="bg-surface px-5 py-4 sm:px-6" label="Uptime checks stored" :value="number_format($totals['checks'])" icon="bx-pulse" />
            </div>

            <div class="flex items-center justify-between px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-data text-lg text-ink-3"></i> Sites and data</h2>
                <p class="text-xs text-ink-3">Read-only. Sites and their dashboards are managed by the owner.</p>
            </div>

            @if ($sites->isEmpty())
                <p class="border-t border-line px-6 py-10 text-center text-sm text-ink-3">This user has no sites.</p>
            @elseif ($user->isSuperAdmin())
                <p class="border-t border-line px-6 py-10 text-center text-sm text-ink-3">{{ $sites->count() }} {{ Str::plural('site', $sites->count()) }} owned before this account became a super admin. They are hidden while it is an admin and come back if admin rights are revoked.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-y border-line bg-subtle/60">
                            <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                                <th class="px-5 py-2.5 sm:px-6">Site</th>
                                <th class="px-5 py-2.5 text-end">Pageviews</th>
                                <th class="px-5 py-2.5 text-end">JS errors</th>
                                <th class="px-5 py-2.5 text-end">Checks</th>
                                <th class="px-5 py-2.5 sm:px-6">Last pageview</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($sites as $site)
                                <tr class="text-ink-2">
                                    <td class="px-5 py-3 sm:px-6">
                                        <div class="flex items-center gap-2.5">
                                            <x-site-avatar :site="$site" size="sm" />
                                            <div class="min-w-0">
                                                <p class="truncate font-medium text-ink">{{ $site->domain }}</p>
                                                <p class="text-xs text-ink-3">Added {{ $site->created_at?->format('M j, Y') }} · {{ $site->goals_count }} {{ Str::plural('goal', $site->goals_count) }} · {{ $site->alert_rules_count }} {{ Str::plural('alert', $site->alert_rules_count) }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-end tabular-nums">{{ number_format($site->events_count) }}</td>
                                    <td class="px-5 py-3 text-end tabular-nums">{{ number_format($site->error_events_count) }}</td>
                                    <td class="px-5 py-3 text-end tabular-nums">{{ number_format($site->uptime_checks_count) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-ink-3 sm:px-6">{{ $site->events_max_occurred_at ? \Illuminate\Support\Carbon::parse($site->events_max_occurred_at)->diffForHumans() : 'Never' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="space-y-8 pt-2">
            <x-form-section title="Account details" description="Changes take effect immediately. Unticking verification makes them verify their email again.">
                <form method="POST" action="{{ route('admin.users.update', $user) }}" class="space-y-5">
                    <div>
                        <x-input-label for="name" value="Name" />
                        <x-text-input id="name" name="name" type="text" class="mt-1.5" value="{{ old('name', $user->name) }}" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Email" />
                        <x-text-input id="email" name="email" type="email" class="mt-1.5" value="{{ old('email', $user->email) }}" required />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                    <x-toggle name="verified" :checked="$user->email_verified_at !== null" label="Email verified" />
                    <div class="flex justify-end"><x-button type="submit">Save changes</x-button></div>
                    @csrf
                    @method('PATCH')
                </form>
            </x-form-section>

            <x-form-section title="Access" description="Suspended users are signed out and can’t sign in. Nothing is deleted.">
                @if ($user->isSuspended())
                    <form method="POST" action="{{ route('admin.users.unsuspend', $user) }}" class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        @csrf
                        <p class="text-sm text-ink-2">This account is suspended.</p>
                        <x-button type="submit" icon="bx-check-circle">Reactivate account</x-button>
                    </form>
                @elseif ($protected)
                    <p class="text-sm text-ink-3"><i class="bx bx-lock-alt me-1 align-middle"></i>{{ $protected }}</p>
                @else
                    <form method="POST" action="{{ route('admin.users.suspend', $user) }}" class="space-y-4">
                        <div>
                            <x-input-label for="reason" value="Reason (optional)" />
                            <x-text-input id="reason" name="reason" type="text" class="mt-1.5" maxlength="255" placeholder="Shown to admins only" />
                        </div>
                        <div class="flex justify-end"><x-button type="submit" variant="danger" icon="bx-block">Suspend account</x-button></div>
                        @csrf
                    </form>
                @endif
            </x-form-section>

            <x-form-section title="Delete collected data" tone="danger" description="Wipes tracked data but keeps the account and its site settings.">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-ink-2">{{ number_format($totals['pageviews']) }} pageviews, {{ number_format($totals['errors']) }} JS errors and {{ number_format($totals['checks']) }} uptime checks across {{ $sites->count() }} {{ Str::plural('site', $sites->count()) }}.</p>
                    <x-button variant="danger-ghost" icon="bx-eraser" x-data="" x-on:click.prevent="$dispatch('open-modal', 'confirm-admin-data-deletion')" :disabled="$sites->isEmpty()">Delete data</x-button>
                </div>

                <x-modal name="confirm-admin-data-deletion" :show="$errors->dataDeletion->isNotEmpty()" maxWidth="md" focusable>
                    <form method="POST" action="{{ route('admin.users.purge', $user) }}" class="p-6">
                        @csrf
                        @method('DELETE')
                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-danger-soft text-danger"><i class="bx bx-eraser text-xl"></i></div>
                        <h2 class="mt-4 text-base font-semibold text-ink">Delete all collected data for {{ $user->name }}?</h2>
                        <p class="mt-1.5 text-sm text-ink-3">Traffic, custom events, JS errors and uptime history for every site on this account are permanently deleted. Type <span class="font-medium text-ink">{{ $user->email }}</span> to confirm.</p>
                        <div class="mt-5">
                            <x-text-input name="confirm_email" type="text" autocomplete="off" aria-label="Account email" />
                            <x-input-error :messages="$errors->dataDeletion->get('confirm_email')" class="mt-2" />
                        </div>
                        <div class="mt-6 flex justify-end gap-2">
                            <x-button variant="secondary" x-on:click="$dispatch('close')">Cancel</x-button>
                            <x-button type="submit" variant="danger">Delete data</x-button>
                        </div>
                    </form>
                </x-modal>
            </x-form-section>

            <x-form-section title="Delete account" tone="danger" description="Deletes the account, its sites and every piece of data collected for them.">
                @if ($protected)
                    <p class="text-sm text-ink-3"><i class="bx bx-lock-alt me-1 align-middle"></i>{{ $protected }}</p>
                @else
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-ink-2">{{ $sites->count() }} {{ Str::plural('site', $sites->count()) }} and {{ number_format($totals['pageviews']) }} pageviews will be removed. Export the data first if it’s needed.</p>
                        <x-button variant="danger" icon="bx-trash" x-data="" x-on:click.prevent="$dispatch('open-modal', 'confirm-admin-user-deletion')">Delete account</x-button>
                    </div>

                    <x-modal name="confirm-admin-user-deletion" :show="$errors->userDeletion->isNotEmpty()" maxWidth="md" focusable>
                        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="p-6">
                            @csrf
                            @method('DELETE')
                            <div class="flex h-10 w-10 items-center justify-center rounded-full bg-danger-soft text-danger"><i class="bx bx-error text-xl"></i></div>
                            <h2 class="mt-4 text-base font-semibold text-ink">Delete {{ $user->name }}?</h2>
                            <p class="mt-1.5 text-sm text-ink-3">This permanently deletes the account, {{ $sites->count() }} {{ Str::plural('site', $sites->count()) }} and all their data. Type <span class="font-medium text-ink">{{ $user->email }}</span> to confirm.</p>
                            <div class="mt-5">
                                <x-text-input name="confirm_email" type="text" autocomplete="off" aria-label="Account email" />
                                <x-input-error :messages="$errors->userDeletion->get('confirm_email')" class="mt-2" />
                            </div>
                            <div class="mt-6 flex justify-end gap-2">
                                <x-button variant="secondary" x-on:click="$dispatch('close')">Cancel</x-button>
                                <x-button type="submit" variant="danger">Delete account</x-button>
                            </div>
                        </form>
                    </x-modal>
                @endif
            </x-form-section>
        </div>

        {{-- Audit trail --}}
        <section class="card overflow-hidden">
            <div class="px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-history text-lg text-ink-3"></i> Admin activity</h2>
                <p class="mt-0.5 text-sm text-ink-3">Every change a super admin made to this account.</p>
            </div>
            @if ($activity->isEmpty())
                <p class="border-t border-line px-6 py-8 text-center text-sm text-ink-3">No admin actions yet.</p>
            @else
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($activity as $entry)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-0.5 px-5 py-3 text-sm sm:px-6">
                            <p class="text-ink">{{ $entry->description }} <span class="text-ink-3">· by {{ $entry->actor?->name ?? 'a deleted admin' }}</span></p>
                            <p class="text-xs tabular-nums text-ink-3" title="{{ $entry->created_at }}">{{ $entry->created_at->diffForHumans() }}@if ($entry->ip) · {{ $entry->ip }}@endif</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </x-page>
</x-app-layout>
