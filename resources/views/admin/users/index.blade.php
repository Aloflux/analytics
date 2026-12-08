<x-app-layout>
    <x-slot name="title">Users</x-slot>

    <x-page width="max-w-7xl">
        <x-flash />

        <x-page-header title="Users" :description="number_format($counts['all']).' '.Str::plural('account', $counts['all']).' on this installation'">
            <x-slot name="actions">
                <x-button :href="route('admin.users.create')" icon="bx-user-plus">New user</x-button>
            </x-slot>
        </x-page-header>

        <section class="card overflow-hidden">
            <div class="flex flex-col gap-3 border-b border-line px-5 pt-4 sm:px-6 lg:flex-row lg:items-end lg:justify-between">
                <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="Filter users">
                    @foreach (\App\Http\Controllers\Admin\UserController::FILTERS as $value => $label)
                        <a href="{{ route('admin.users.index', array_filter(['filter' => $value === 'all' ? null : $value, 'q' => $search ?: null])) }}" @class([
                            'flex shrink-0 items-center gap-2 border-b-2 px-3 pb-2.5 text-sm font-medium',
                            'border-accent text-ink' => $filter === $value,
                            'border-transparent text-ink-3 hover:text-ink' => $filter !== $value,
                        ])>
                            {{ $label }} <span class="rounded-full bg-subtle px-1.5 text-2xs tabular-nums text-ink-2">{{ $counts[$value] }}</span>
                        </a>
                    @endforeach
                </nav>
                <form method="GET" action="{{ route('admin.users.index') }}" class="pb-3">
                    @if ($filter !== 'all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
                    <div class="relative">
                        <i class="bx bx-search pointer-events-none absolute inset-y-0 start-3 flex items-center text-ink-3"></i>
                        <input type="search" name="q" value="{{ $search }}" placeholder="Search name or email" class="input h-9 w-full ps-9 lg:w-72" aria-label="Search users">
                    </div>
                </form>
            </div>

            @if ($users->isEmpty())
                <div class="px-6 py-14 text-center">
                    <i class="bx bx-user-x text-2xl text-ink-3"></i>
                    <p class="mt-1.5 text-sm text-ink-3">No users match{{ $search ? ' “'.$search.'”' : '' }}.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-line bg-subtle/60">
                            <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                                <th class="px-5 py-2.5 sm:px-6">User</th>
                                <th class="px-5 py-2.5">Status</th>
                                <th class="px-5 py-2.5 text-end">Sites</th>
                                <th class="px-5 py-2.5">Last sign-in</th>
                                <th class="px-5 py-2.5 sm:px-6">Joined</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($users as $u)
                                <tr class="text-ink-2 transition hover:bg-subtle/50">
                                    <td class="px-5 py-3 sm:px-6">
                                        <a href="{{ route('admin.users.show', $u) }}" class="flex items-center gap-3">
                                            @include('admin.users.partials.avatar', ['user' => $u])
                                            <span class="min-w-0">
                                                <span class="block truncate font-medium text-ink">{{ $u->name }}@if ($u->is(auth()->user())) <span class="font-normal text-ink-3">(you)</span>@endif</span>
                                                <span class="block truncate text-xs text-ink-3">{{ $u->email }}</span>
                                            </span>
                                        </a>
                                    </td>
                                    <td class="px-5 py-3"><div class="flex flex-wrap gap-1.5">@include('admin.users.partials.status', ['user' => $u])</div></td>
                                    <td class="px-5 py-3 text-end tabular-nums">{{ $u->sites_count }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-ink-3">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-ink-3 sm:px-6">{{ $u->created_at?->format('M j, Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($users->hasPages())
                    <div class="border-t border-line px-5 py-3 sm:px-6">{{ $users->links() }}</div>
                @endif
            @endif
        </section>
    </x-page>
</x-app-layout>
