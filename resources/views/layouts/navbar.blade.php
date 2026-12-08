@php
    $user = Auth::user();
    $initials = collect(preg_split('/\s+/', trim($user->name)))
        ->filter()
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->take(2)
        ->implode('');

    $routeSite = request()->route('site');
    $crumbs = [];

    if ($routeSite instanceof \App\Models\Site) {
        $crumbs[] = ['label' => 'Sites', 'href' => route('sites.index')];
        $crumbs[] = ['label' => $routeSite->name, 'href' => route('sites.show', $routeSite), 'site' => $routeSite];

        if (request()->routeIs('sites.edit')) {
            $crumbs[] = ['label' => 'Settings'];
        } elseif (request()->routeIs('sites.export')) {
            $crumbs[] = ['label' => 'Export'];
        } elseif (request()->routeIs('sites.errors')) {
            $crumbs[] = ['label' => 'Errors'];
        } elseif (request()->routeIs('sites.errors.show')) {
            $crumbs[] = ['label' => 'Errors', 'href' => route('sites.errors', $routeSite)];
            $crumbs[] = ['label' => 'Issue #'.request()->route('error')?->id];
        } elseif (request()->routeIs('sites.uptime')) {
            $crumbs[] = ['label' => 'Uptime'];
        } elseif (request()->routeIs('sites.alerts*')) {
            $crumbs[] = ['label' => 'Alerts'];
        }
    } elseif (request()->routeIs('sites.create')) {
        $crumbs = [['label' => 'Sites', 'href' => route('sites.index')], ['label' => 'New site']];
    } elseif (request()->routeIs('admin.home')) {
        $crumbs = [['label' => 'Overview']];
    } elseif (request()->routeIs('admin.activity')) {
        $crumbs = [['label' => 'Activity log']];
    } elseif (request()->routeIs('admin.users.index')) {
        $crumbs = [['label' => 'Users']];
    } elseif (request()->routeIs('admin.users.create')) {
        $crumbs = [['label' => 'Users', 'href' => route('admin.users.index')], ['label' => 'New user']];
    } elseif (request()->routeIs('admin.users.*')) {
        $crumbs = [['label' => 'Users', 'href' => route('admin.users.index')], ['label' => request()->route('user')?->name]];
    } elseif (request()->routeIs('system.exceptions.*')) {
        $crumbs = [['label' => 'System', 'href' => route('system')], ['label' => 'Exception']];
    } elseif (request()->routeIs('system')) {
        $crumbs = [['label' => 'System']];
    } elseif (request()->routeIs('profile.*')) {
        $crumbs = [['label' => 'Account']];
    } else {
        $crumbs = [['label' => 'Sites']];
    }
@endphp

<header class="sticky top-0 z-20 flex h-14 items-center justify-between gap-3 border-b border-line bg-canvas/80 px-3 backdrop-blur-xl sm:px-5 lg:px-8">
    <div class="flex min-w-0 items-center gap-2">
        <button
            type="button"
            @click="toggleSidebar()"
            class="btn btn-ghost btn-sm btn-icon -ms-1"
            :aria-label="sidebarIsOpen() ? 'Close sidebar' : 'Open sidebar'"
            :aria-expanded="sidebarIsOpen()"
        >
            <i class="bx bx-sidebar text-lg"></i>
        </button>

        <span class="h-5 w-px bg-line"></span>

        <nav aria-label="Breadcrumb" class="min-w-0">
            <ol class="flex min-w-0 items-center gap-1.5 text-sm">
                @foreach ($crumbs as $crumb)
                    @if (! $loop->first)
                        <li aria-hidden="true" class="text-ink-3/60 max-sm:hidden">/</li>
                    @endif
                    <li class="flex min-w-0 items-center {{ $loop->last ? '' : 'max-sm:hidden' }}">
                        @if (isset($crumb['href']) && ! $loop->last)
                            <a href="{{ $crumb['href'] }}" class="flex min-w-0 items-center gap-1.5 rounded-md px-1.5 py-1 text-ink-2 transition hover:bg-subtle hover:text-ink">
                                @isset($crumb['site'])
                                    <x-site-avatar :site="$crumb['site']" size="xs" />
                                @endisset
                                <span class="truncate">{{ $crumb['label'] }}</span>
                            </a>
                        @else
                            <span class="flex min-w-0 items-center gap-1.5 px-1.5 py-1 font-medium text-ink" aria-current="page">
                                @isset($crumb['site'])
                                    <x-site-avatar :site="$crumb['site']" size="xs" />
                                @endisset
                                <span class="truncate">{{ $crumb['label'] }}</span>
                            </span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>
    </div>

    <x-dropdown align="right" width="64">
        <x-slot name="trigger">
            <button type="button" class="flex items-center gap-2 rounded-full p-0.5 pe-2 transition hover:bg-subtle" aria-label="Account menu">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-ink text-[11px] font-semibold text-canvas">
                    {{ $initials }}
                </span>
                <span class="hidden max-w-[10rem] truncate text-sm font-medium text-ink sm:block">{{ $user->name }}</span>
                <i class="bx bx-chevron-down text-base text-ink-3"></i>
            </button>
        </x-slot>

        <x-slot name="content">
            <div class="px-2.5 pb-2 pt-1.5">
                <div class="flex items-center gap-2 truncate text-sm font-medium text-ink">
                    {{ $user->name }}
                    @if ($user->isSuperAdmin())
                        <span class="rounded bg-accent-soft px-1.5 py-px text-2xs font-semibold text-accent-ink">Super admin</span>
                    @endif
                </div>
                <div class="truncate text-xs text-ink-3">{{ $user->email }}</div>
            </div>
            <div class="-mx-1 my-1 h-px bg-line"></div>
            <x-dropdown-link :href="route('profile.edit')" icon="bx-user-circle">
                Profile
            </x-dropdown-link>
            <button type="button" class="menu-item" @click.stop="$store.theme.cycle()">
                <i class="bx text-lg text-ink-3" :class="$store.theme.icon"></i>
                <span class="flex-1" x-text="$store.theme.label">Theme</span>
                <span class="text-2xs text-ink-3">Switch</span>
            </button>
            <div class="-mx-1 my-1 h-px bg-line"></div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-dropdown-link :href="route('logout')" icon="bx-log-out" onclick="event.preventDefault(); this.closest('form').submit();">
                    Log out
                </x-dropdown-link>
            </form>
        </x-slot>
    </x-dropdown>
</header>
