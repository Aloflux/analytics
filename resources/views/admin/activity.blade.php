<x-app-layout>
    <x-slot name="title">Activity log</x-slot>

    <x-page width="max-w-7xl">
        <x-page-header title="Activity log" description="Every change a super admin made to a user account." />

        <section class="card overflow-hidden">
            <form method="GET" action="{{ route('admin.activity') }}" class="flex flex-col gap-2 border-b border-line p-4 sm:flex-row sm:items-center sm:px-6">
                <div class="relative flex-1">
                    <i class="bx bx-search pointer-events-none absolute inset-y-0 start-3 flex items-center text-ink-3"></i>
                    <input type="search" name="q" value="{{ $search }}" placeholder="Account email" class="input h-9 w-full ps-9" aria-label="Account email">
                </div>
                <select name="action" class="input h-9 py-0 sm:w-56" aria-label="Action" onchange="this.form.submit()">
                    <option value="">All actions</option>
                    @foreach (\App\Http\Controllers\Admin\ActivityController::ACTIONS as $value => $label)
                        <option value="{{ $value }}" @selected($action === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="admin" class="input h-9 py-0 sm:w-48" aria-label="Admin" onchange="this.form.submit()">
                    <option value="">All admins</option>
                    @foreach ($admins as $admin)
                        <option value="{{ $admin->id }}" @selected($actor === $admin->id)>{{ $admin->name }}</option>
                    @endforeach
                </select>
                @if ($search || $action || $actor)
                    <x-button variant="ghost" size="sm" :href="route('admin.activity')">Clear</x-button>
                @endif
            </form>

            @if ($entries->isEmpty())
                <div class="px-6 py-14 text-center">
                    <i class="bx bx-history text-2xl text-ink-3"></i>
                    <p class="mt-1.5 text-sm text-ink-3">No matching activity.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-line bg-subtle/60">
                            <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                                <th class="px-5 py-2.5 sm:px-6">When</th>
                                <th class="px-5 py-2.5">Admin</th>
                                <th class="px-5 py-2.5">Account</th>
                                <th class="px-5 py-2.5">Action</th>
                                <th class="px-5 py-2.5 sm:px-6">IP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($entries as $entry)
                                <tr class="text-ink-2">
                                    <td class="whitespace-nowrap px-5 py-2.5 tabular-nums text-ink-3 sm:px-6" title="{{ $entry->created_at }}">{{ $entry->created_at->format('M j, Y H:i') }}</td>
                                    <td class="whitespace-nowrap px-5 py-2.5">{{ $entry->actor?->name ?? 'Deleted admin' }}</td>
                                    <td class="whitespace-nowrap px-5 py-2.5">
                                        @if ($entry->subject)
                                            <a href="{{ route('admin.users.show', $entry->subject_id) }}" class="text-ink hover:text-accent hover:underline">{{ $entry->subject_email }}</a>
                                        @else
                                            <span class="text-ink-3 line-through decoration-ink-3/50" title="Account deleted">{{ $entry->subject_email }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-2.5 text-ink">{{ $entry->description }}</td>
                                    <td class="whitespace-nowrap px-5 py-2.5 font-mono text-xs text-ink-3 sm:px-6">{{ $entry->ip ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($entries->hasPages())
                    <div class="border-t border-line px-5 py-3 sm:px-6">{{ $entries->links() }}</div>
                @endif
            @endif
        </section>
    </x-page>
</x-app-layout>
