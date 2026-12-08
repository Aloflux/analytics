{{-- Brand --}}
<div class="flex h-14 shrink-0 items-center border-b border-line px-4" :class="sidebarExpanded ? '' : 'lg:justify-center lg:px-0'">
    <a href="{{ route('sites.index') }}" class="flex items-center gap-2.5 text-ink">
        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-accent text-accent-fg shadow-sm">
            <x-application-logo class="h-3.5 w-3.5 fill-current" />
        </span>
        <span class="text-[15px] font-semibold tracking-tight max-lg:inline" :class="sidebarExpanded ? 'lg:inline' : 'lg:hidden'">Analytics</span>
    </a>
</div>

<nav class="flex min-h-0 flex-1 flex-col gap-0.5 px-3 py-4" :class="sidebarExpanded ? '' : 'lg:px-2'" aria-label="Main">
    <div class="eyebrow px-2.5 pb-1.5 max-lg:block" :class="sidebarExpanded ? 'lg:block' : 'lg:hidden'">Workspace</div>

    <x-sidebar-link :href="route('sites.index')" icon="bx-grid-alt" :active="request()->routeIs('sites.index', 'dashboard')">
        All sites
    </x-sidebar-link>
    <x-sidebar-link :href="route('sites.create')" icon="bx-plus-circle" :active="request()->routeIs('sites.create')">
        Add site
    </x-sidebar-link>

    @if ($navSites->isNotEmpty())
        <div class="eyebrow mt-6 px-2.5 pb-1.5 max-lg:block" :class="sidebarExpanded ? 'lg:block' : 'lg:hidden'">Sites</div>
        <div class="mt-0 h-px bg-line lg:mx-1 lg:my-3 max-lg:hidden" :class="sidebarExpanded ? 'lg:hidden' : 'lg:block'"></div>

        <div class="-mx-1 min-h-0 flex-1 space-y-0.5 px-1" :class="sidebarExpanded ? 'overflow-y-auto' : 'lg:overflow-visible'">
            @foreach ($navSites as $navSite)
                @php $isCurrent = $currentSite && $currentSite->is($navSite); @endphp

                <x-sidebar-link :href="route('sites.show', $navSite)" :site="$navSite" :class="$isCurrent ? 'font-semibold !text-ink' : ''">
                    {{ $navSite->name }}
                </x-sidebar-link>

                @if ($isCurrent)
                    <div class="mb-1 ms-[1.3rem] space-y-0.5 border-s border-line ps-2.5 max-lg:block" :class="sidebarExpanded ? 'lg:block' : 'lg:hidden'">
                        <x-sidebar-link nested :href="route('sites.show', $navSite)" icon="bx-line-chart" :active="request()->routeIs('sites.show')" class="h-8 text-[13px]">
                            Dashboard
                        </x-sidebar-link>
                        <x-sidebar-link nested :href="route('sites.export', $navSite)" icon="bx-table" :active="request()->routeIs('sites.export')" class="h-8 text-[13px]">
                            Export
                        </x-sidebar-link>
                        <x-sidebar-link nested :href="route('sites.edit', $navSite)" icon="bx-cog" :active="request()->routeIs('sites.edit')" class="h-8 text-[13px]">
                            Settings
                        </x-sidebar-link>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <div class="mt-auto space-y-0.5 border-t border-line pt-3">
        <button
            type="button"
            @click="$store.theme.cycle()"
            class="flex h-9 w-full items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium text-ink-2 transition hover:bg-subtle/70 hover:text-ink"
            :class="sidebarExpanded ? 'lg:justify-start' : 'lg:justify-center lg:px-0'"
            :title="$store.theme.label"
        >
            <i class="bx shrink-0 text-lg text-ink-3" :class="$store.theme.icon"></i>
            <span class="truncate max-lg:inline" :class="sidebarExpanded ? 'lg:inline' : 'lg:hidden'" x-text="$store.theme.label">Theme</span>
        </button>

        <button
            type="button"
            @click="toggleExpanded()"
            class="hidden h-9 w-full items-center gap-2.5 rounded-lg px-2.5 text-sm font-medium text-ink-2 transition hover:bg-subtle/70 hover:text-ink lg:flex"
            :class="sidebarExpanded ? 'justify-start' : 'justify-center px-0'"
            :aria-label="sidebarExpanded ? 'Collapse sidebar' : 'Expand sidebar'"
            :aria-expanded="sidebarExpanded"
        >
            <i class="bx shrink-0 text-lg text-ink-3" :class="sidebarExpanded ? 'bx-collapse-horizontal' : 'bx-expand-horizontal'"></i>
            <span class="truncate" x-show="sidebarExpanded" x-cloak>Collapse</span>
        </button>
    </div>
</nav>
