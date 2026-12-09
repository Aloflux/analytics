<x-app-layout>
    <x-slot name="title">Sites</x-slot>

    <x-page>
        <x-page-header title="Sites" description="Sites you own, and sites others have shared with you.">
            @if ($sites->isNotEmpty())
                <x-slot name="actions">
                    <x-button :href="route('sites.create')" icon="bx-plus">Add site</x-button>
                </x-slot>
            @endif
        </x-page-header>

        <x-flash />

        @if ($sites->isEmpty())
            <div class="card relative overflow-hidden px-6 py-16 text-center sm:py-20">
                <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_top,rgb(var(--accent)/0.10),transparent_60%)]"></div>
                <div class="relative">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-lg bg-accent-soft text-accent">
                        <i class="bx bx-line-chart text-2xl"></i>
                    </div>
                    <h2 class="mt-5 text-lg font-semibold tracking-tight text-ink">No sites yet</h2>
                    <p class="mx-auto mt-1.5 max-w-sm text-sm text-ink-3">
                        Add a domain to get a tracking snippet and start seeing visitors, pages, and referrers.
                    </p>
                    <x-button :href="route('sites.create')" icon="bx-plus" class="mt-6">Add your first site</x-button>

                    <ol class="mx-auto mt-10 grid max-w-2xl gap-3 text-start sm:grid-cols-3">
                        @foreach (['Add your domain', 'Paste one script tag', 'Watch visitors arrive'] as $step)
                            <li class="flex items-center gap-3 rounded-lg border border-line bg-canvas/60 px-3 py-2.5 text-sm text-ink-2">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-surface text-xs font-semibold text-ink ring-1 ring-line">{{ $loop->iteration }}</span>
                                {{ $step }}
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($sites as $site)
                    <a href="{{ route('sites.show', $site) }}" class="card group flex flex-col p-5 transition hover:-translate-y-0.5 hover:border-line-strong hover:shadow-pop focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                        <div class="flex items-start gap-3">
                            <x-site-avatar :site="$site" size="lg" />
                            <div class="min-w-0 flex-1">
                                <h2 class="truncate text-[15px] font-semibold text-ink">{{ $site->name }}</h2>
                                <p class="mt-0.5 truncate text-sm text-ink-3">{{ $site->domain }}</p>
                            </div>
                            <i class="bx bx-right-arrow-alt text-xl text-ink-3/60 transition group-hover:translate-x-0.5 group-hover:text-accent"></i>
                        </div>

                        <div class="mt-6 flex items-center justify-between gap-3 border-t border-line pt-4">
                            <p class="flex items-center gap-2 text-sm font-medium tabular-nums text-ink-2">
                                <span class="h-1.5 w-1.5 rounded-full {{ $site->pageviews_today > 0 ? 'bg-success' : 'bg-line-strong' }}"></span>
                                {{ number_format($site->pageviews_today) }} views today
                            </p>
                            @php $role = $site->roleOf(auth()->user()); @endphp
                            @if ($role !== 'owner')
                                <span class="chip max-w-[50%]" title="Shared with you by {{ $site->user->name }}"><i class="bx bx-group text-sm text-ink-3"></i><span class="truncate">{{ ucfirst($role) }}</span></span>
                            @else
                                <span class="chip max-w-[50%]"><i class="bx bx-world text-sm text-ink-3"></i><span class="truncate">{{ $site->timezone }}</span></span>
                            @endif
                        </div>
                    </a>
                @endforeach

                <a href="{{ route('sites.create') }}" class="group flex min-h-[10.5rem] flex-col items-center justify-center rounded-lg border border-dashed border-line-strong text-sm font-medium text-ink-3 transition hover:border-accent hover:bg-accent-soft/40 hover:text-accent">
                    <i class="bx bx-plus text-2xl"></i>
                    <span class="mt-1">Add another site</span>
                </a>
            </div>
        @endif
    </x-page>
</x-app-layout>
