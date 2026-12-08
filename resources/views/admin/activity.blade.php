<x-app-layout>
    <x-slot name="title">Activity log</x-slot>

    <x-page width="max-w-7xl">
        <x-page-header title="Activity log" description="Every change a super admin made to a user account." />

        <section class="space-y-3">
            <form method="GET" action="{{ route('admin.activity') }}" class="card flex flex-col gap-2 p-3 sm:flex-row sm:items-center">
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
                <div class="card px-6 py-14 text-center">
                    <i class="bx bx-history text-2xl text-ink-3"></i>
                    <p class="mt-1.5 text-sm text-ink-3">No matching activity.</p>
                </div>
            @else
                <ul class="space-y-2">
                    @foreach ($entries as $entry)
                        <li class="card flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:gap-4">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-ink">{{ $entry->description }}</p>
                                <p class="mt-0.5 truncate text-xs text-ink-3">
                                    @if ($entry->subject)
                                        <a href="{{ route('admin.users.show', $entry->subject_id) }}" class="text-ink-2 hover:text-accent hover:underline">{{ $entry->subject_email }}</a>
                                    @else
                                        <span class="line-through decoration-ink-3/50" title="Account deleted">{{ $entry->subject_email }}</span>
                                    @endif
                                    · by {{ $entry->actor?->name ?? 'a deleted admin' }}
                                </p>
                            </div>
                            <div class="shrink-0 text-xs text-ink-3 sm:text-end">
                                <p class="tabular-nums" title="{{ $entry->created_at }}">{{ $entry->created_at->format('M j, Y H:i') }}</p>
                                @if ($entry->ip)<p class="font-mono">{{ $entry->ip }}</p>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($entries->hasPages())
                    <div>{{ $entries->links() }}</div>
                @endif
            @endif
        </section>
    </x-page>
</x-app-layout>
