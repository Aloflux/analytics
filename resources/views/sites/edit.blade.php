<x-app-layout>
    <x-slot name="title">Settings · {{ $site->name }}</x-slot>

    <x-page width="max-w-xl">
        <x-flash />

        <div>
            <a href="{{ route('sites.show', $site) }}" class="inline-flex items-center gap-1 text-sm text-zinc-500 hover:text-zinc-900">
                <i class="bx bx-left-arrow-alt text-base"></i>
                {{ $site->name }}
            </a>
            <h1 class="mt-3 text-2xl font-semibold tracking-tight text-zinc-900">Site settings</h1>
            <p class="mt-1 text-sm text-zinc-500">{{ $site->domain }}</p>
            @if ($parentSites->isNotEmpty())
                <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-2.5 py-1 text-xs font-medium text-teal-800">
                    <i class="bx bx-git-merge text-sm"></i>
                    Visits here also count in {{ $parentSites->pluck('domain')->join(', ', ' and ') }}
                </p>
            @endif
        </div>

        <x-card>
            <form method="POST" action="{{ route('sites.update', $site) }}" class="space-y-6">
                @csrf
                @method('PUT')

                <div>
                    <x-input-label for="name" value="Site name" />
                    <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" value="{{ old('name', $site->name) }}" required />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                @include('sites.partials.subdomain-settings', ['site' => $site, 'knownSubdomains' => $knownSubdomains])

                <div>
                    <x-input-label for="timezone" value="Timezone" />
                    <x-timezone-select id="timezone" name="timezone" :selected="old('timezone', $site->timezone)" class="mt-1" />
                    <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
                </div>

                <div class="flex justify-end">
                    <x-primary-button>Save</x-primary-button>
                </div>
            </form>
        </x-card>

        <x-card>
            <h2 class="text-sm font-semibold text-zinc-900">Goals</h2>
            <p class="mt-1 text-sm text-zinc-500">Conversions shown on the dashboard: a custom event, or reaching a page.</p>

            @if ($goals->isNotEmpty())
                <ul class="mt-4 divide-y divide-zinc-100 rounded-lg ring-1 ring-zinc-200">
                    @foreach ($goals as $goal)
                        <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                            <div class="min-w-0">
                                <p class="truncate font-medium text-zinc-800">{{ $goal->name }}</p>
                                <p class="truncate text-xs text-zinc-500">
                                    {{ $goal->type === 'page' ? 'Pageview' : 'Event' }} · <code>{{ $goal->match }}</code>
                                </p>
                            </div>
                            <form method="POST" action="{{ route('sites.goals.destroy', [$site, $goal]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-medium text-zinc-500 hover:text-red-700">Remove</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('sites.goals.store', $site) }}" class="mt-4 space-y-3" x-data="{ type: @js(old('type', 'event')) }">
                @csrf
                <div class="grid gap-3 sm:grid-cols-[8rem_1fr]">
                    <div>
                        <x-input-label for="goal_type" value="Type" />
                        <select id="goal_type" name="type" x-model="type" class="mt-1 block w-full rounded-lg border-zinc-300 text-sm shadow-sm focus:border-teal-600 focus:ring-teal-600">
                            <option value="event">Event</option>
                            <option value="page">Pageview</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="goal_match" x-text="type === 'page' ? 'Page path' : 'Event name'" value="Event name" />
                        <x-text-input id="goal_match" name="match" type="text" class="mt-1 block w-full" value="{{ old('match') }}" list="recent-event-names" x-bind:placeholder="type === 'page' ? '/thank-you or /docs/*' : 'Signup'" required />
                        <datalist id="recent-event-names">
                            @foreach ($recentEventNames as $eventName)
                                <option value="{{ $eventName }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </div>
                <div>
                    <x-input-label for="goal_name" value="Label (optional)" />
                    <x-text-input id="goal_name" name="name" type="text" class="mt-1 block w-full" value="{{ old('name') }}" />
                </div>
                <x-input-error :messages="$errors->goal->all()" class="mt-1" />
                <div class="flex justify-end">
                    <x-secondary-button type="submit">Add goal</x-secondary-button>
                </div>
            </form>

            <details class="mt-4 text-sm text-zinc-600">
                <summary class="cursor-pointer font-medium text-zinc-700">Sending custom events</summary>
                <div class="mt-2 space-y-2">
                    <p>From JavaScript, after the tracking snippet:</p>
                    <pre class="overflow-x-auto rounded-lg bg-zinc-950 px-3 py-2 text-xs text-zinc-100"><code>analytics.track('Signup', { plan: 'pro' })</code></pre>
                    <p>Or with no code, on any clickable element:</p>
                    <pre class="overflow-x-auto rounded-lg bg-zinc-950 px-3 py-2 text-xs text-zinc-100"><code>&lt;button data-analytics-event="Signup" data-analytics-prop-plan="pro"&gt;</code></pre>
                </div>
            </details>
        </x-card>

        <x-card class="ring-red-100">
            <h2 class="text-sm font-semibold text-red-700">Danger zone</h2>
            <p class="mt-1 text-sm text-zinc-500">Deletes this site and every event, rollup, and breakdown attached to it.</p>
            <form method="POST" action="{{ route('sites.destroy', $site) }}" class="mt-4" onsubmit="return confirm('Delete this site and all of its analytics data? This cannot be undone.')">
                @csrf
                @method('DELETE')
                <x-danger-button>Delete site</x-danger-button>
            </form>
        </x-card>
    </x-page>
</x-app-layout>
