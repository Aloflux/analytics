@php
    // Super admins don't work with sites, so their sidebar lists none.
    $navUser = Auth::user();
    $navSites = $navUser->isSuperAdmin()
        ? collect()
        : $navUser->accessibleSites()
            ->with(['members' => fn ($query) => $query->where('user_id', $navUser->id)])
            ->orderBy('name')
            ->get();

    // The selected site is the one in the URL; elsewhere (All sites, profile)
    // the sidebar keeps showing the last site opened so its pages stay one click away.
    $routeSite = request()->route('site');
    $routeSiteId = $routeSite instanceof \App\Models\Site ? $routeSite->id : null;

    if ($routeSiteId && $navSites->contains('id', $routeSiteId)) {
        session(['sidebar_site' => $routeSiteId]);
    }

    $currentSite = $navSites->firstWhere('id', $routeSiteId ?? session('sidebar_site'));
@endphp

{{-- Desktop sidebar --}}
<aside
    class="fixed inset-y-0 start-0 z-30 hidden flex-col border-e border-line bg-surface transition-[width] duration-200 lg:flex"
    :class="sidebarExpanded ? 'w-64' : 'w-[4.25rem]'"
>
    @include('layouts.partials.sidebar-nav', ['navSites' => $navSites, 'currentSite' => $currentSite])
</aside>

{{-- Mobile drawer --}}
<div
    x-show="sidebarOpen"
    x-cloak
    class="relative z-40 lg:hidden"
    role="dialog"
    aria-modal="true"
>
    <div
        x-show="sidebarOpen"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 bg-black/40 backdrop-blur-[2px]"
        @click="sidebarOpen = false"
    ></div>

    <aside
        x-show="sidebarOpen"
        x-transition:enter="transform ease-out duration-200"
        x-transition:enter-start="-translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transform ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="-translate-x-full"
        class="fixed inset-y-0 start-0 flex w-72 flex-col border-e border-line bg-surface shadow-pop"
    >
        @include('layouts.partials.sidebar-nav', ['navSites' => $navSites, 'currentSite' => $currentSite])
    </aside>
</div>
