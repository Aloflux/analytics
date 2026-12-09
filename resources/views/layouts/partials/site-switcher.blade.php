{{--
    Site switcher: one button showing the selected site, opening a searchable
    list of every site the user can open. Switching keeps the current section
    (Errors on one site opens Errors on the next).
--}}
@php
    $sectionRoute = match (true) {
        request()->routeIs('sites.errors*') => 'sites.errors',
        request()->routeIs('sites.vitals') => 'sites.vitals',
        request()->routeIs('sites.uptime') => 'sites.uptime',
        request()->routeIs('sites.alerts') => 'sites.alerts',
        request()->routeIs('sites.export*') => 'sites.export',
        request()->routeIs('sites.members') => 'sites.members',
        request()->routeIs('sites.edit') => 'sites.edit',
        default => 'sites.show',
    };
    $searchable = $navSites->count() > 5;
@endphp

<div
    x-data="{
        open: false,
        q: '',
        haystack: @js($navSites->map(fn ($s) => mb_strtolower($s->name.' '.$s->domain))->values()),
        noMatches() {
            const q = this.q.trim().toLowerCase();
            return q !== '' && ! this.haystack.some((h) => h.includes(q));
        },
        toggle() {
            this.open = ! this.open;
            if (this.open) {
                this.q = '';
                this.$nextTick(() => (this.$refs.search ?? this.$refs.list.querySelector('a'))?.focus());
            }
        },
        visible() {
            return [...this.$refs.list.querySelectorAll('a[data-site]')].filter((a) => a.offsetParent !== null);
        },
        move(step) {
            const items = this.visible();
            if (! items.length) return;
            const at = items.indexOf(document.activeElement);
            const next = at === -1 ? (step > 0 ? 0 : items.length - 1) : (at + step + items.length) % items.length;
            items[next].focus();
        },
        first() {
            const a = this.visible()[0];
            if (a) window.location = a.href;
        },
    }"
    @keydown.escape.stop="open = false; $refs.trigger.focus()"
    @click.outside="open = false"
    @keydown.down.prevent="open && move(1)"
    @keydown.up.prevent="open && move(-1)"
    class="relative px-3 pt-3"
    :class="sidebarExpanded ? '' : 'lg:px-2'"
>
    <button
        type="button"
        x-ref="trigger"
        @click="toggle()"
        :aria-expanded="open"
        aria-haspopup="listbox"
        class="group relative flex h-11 w-full items-center gap-2.5 rounded-lg border border-line bg-canvas/40 px-2.5 text-start transition hover:border-ink-3/40 hover:bg-subtle/60"
        :class="sidebarExpanded ? '' : 'lg:justify-center lg:border-transparent lg:bg-transparent lg:px-0'"
        @if ($currentSite) title="{{ $currentSite->name }}" @endif
    >
        @if ($currentSite)
            <x-site-avatar :site="$currentSite" size="sm" />
            <span class="min-w-0 flex-1 max-lg:block" :class="sidebarExpanded ? 'lg:block' : 'lg:hidden'">
                <span class="flex items-center gap-1.5 truncate text-sm font-semibold text-ink">
                    <span class="truncate">{{ $currentSite->name }}</span>
                    @if ($currentSite->uptime_status === 'down')
                        <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-danger" title="Down"></span>
                    @endif
                </span>
                <span class="block truncate text-[11px] text-ink-3">{{ $currentSite->domain }}</span>
            </span>
        @else
            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md border border-dashed border-line text-ink-3">
                <i class="bx bx-globe text-sm"></i>
            </span>
            <span class="min-w-0 flex-1 truncate text-sm font-medium text-ink-2 max-lg:block" :class="sidebarExpanded ? 'lg:block' : 'lg:hidden'">
                {{ $navSites->isEmpty() ? 'No sites yet' : 'Select a site' }}
            </span>
        @endif
        <i class="bx bx-chevron-down shrink-0 text-lg text-ink-3 transition max-lg:inline" :class="[sidebarExpanded ? 'lg:inline' : 'lg:hidden', open ? 'rotate-180' : '']"></i>
    </button>

    <div
        x-show="open"
        x-cloak
        x-transition:enter="ease-out duration-100"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        class="absolute inset-x-3 top-full z-50 mt-1.5 overflow-hidden rounded-xl border border-line bg-surface shadow-pop"
        :class="sidebarExpanded ? '' : 'lg:inset-x-auto lg:start-full lg:top-3 lg:mt-0 lg:ms-1 lg:w-72'"
    >
        @if ($searchable)
            <div class="border-b border-line p-2">
                <label class="flex h-8 items-center gap-2 rounded-md bg-subtle/70 px-2 text-ink-3 focus-within:ring-1 focus-within:ring-accent">
                    <i class="bx bx-search text-base"></i>
                    <input
                        x-ref="search"
                        x-model="q"
                        @keydown.enter.prevent="first()"
                        type="text"
                        placeholder="Find a site…"
                        aria-label="Find a site"
                        autocomplete="off"
                        class="w-full border-0 bg-transparent p-0 text-sm text-ink placeholder:text-ink-3 focus:ring-0"
                    >
                </label>
            </div>
        @endif

        <div x-ref="list" class="max-h-80 overflow-y-auto p-1.5" role="listbox" aria-label="Sites">
            @forelse ($navSites as $navSite)
                @php
                    $role = $navSite->roleOf(Auth::user());
                    $target = $sectionRoute === 'sites.edit' && ! in_array($role, ['owner', 'editor'], true)
                        ? 'sites.show'
                        : $sectionRoute;
                    $selected = $currentSite && $currentSite->is($navSite);
                @endphp
                <a
                    href="{{ route($target, $navSite) }}"
                    data-site
                    data-search="{{ mb_strtolower($navSite->name.' '.$navSite->domain) }}"
                    x-show="! q || $el.dataset.search.includes(q.trim().toLowerCase())"
                    role="option"
                    aria-selected="{{ $selected ? 'true' : 'false' }}"
                    class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 outline-none transition hover:bg-subtle focus:bg-subtle {{ $selected ? 'bg-subtle/60' : '' }}"
                >
                    <x-site-avatar :site="$navSite" size="sm" />
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-1.5 text-sm font-medium text-ink">
                            <span class="truncate">{{ $navSite->name }}</span>
                            @if ($navSite->uptime_status === 'down')
                                <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-danger" title="Down"></span>
                            @endif
                        </span>
                        <span class="block truncate text-[11px] text-ink-3">{{ $navSite->domain }}</span>
                    </span>
                    @if ($role && $role !== 'owner')
                        <span class="shrink-0 rounded-md bg-subtle px-1.5 py-0.5 text-[10px] font-medium capitalize text-ink-3">{{ $role }}</span>
                    @endif
                    @if ($selected)
                        <i class="bx bx-check shrink-0 text-lg text-accent"></i>
                    @endif
                </a>
            @empty
                <p class="px-2 py-3 text-sm text-ink-3">You don't have any sites yet.</p>
            @endforelse

            @if ($searchable)
                <p x-show="noMatches()" x-cloak class="px-2 py-3 text-sm text-ink-3">No sites match “<span x-text="q"></span>”.</p>
            @endif
        </div>

        <div class="space-y-0.5 border-t border-line p-1.5">
            <a href="{{ route('sites.index') }}" class="flex h-8 items-center gap-2.5 rounded-lg px-2 text-sm font-medium text-ink-2 outline-none transition hover:bg-subtle hover:text-ink focus:bg-subtle">
                <i class="bx bx-grid-alt text-lg text-ink-3"></i>
                All sites
                <span class="ms-auto text-xs text-ink-3">{{ $navSites->count() }}</span>
            </a>
            <a href="{{ route('sites.create') }}" class="flex h-8 items-center gap-2.5 rounded-lg px-2 text-sm font-medium text-ink-2 outline-none transition hover:bg-subtle hover:text-ink focus:bg-subtle">
                <i class="bx bx-plus-circle text-lg text-ink-3"></i>
                Add site
            </a>
        </div>
    </div>
</div>
