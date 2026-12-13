<x-app-layout>
    <x-slot name="title">Settings · {{ $site->name }}</x-slot>

    <x-page width="max-w-5xl">
        <x-flash />

        <x-page-header title="Site settings" :description="$site->domain">
            <x-slot name="leading">
                <x-site-avatar :site="$site" size="lg" class="max-sm:hidden" />
            </x-slot>
            <x-slot name="actions">
                <x-button variant="secondary" :href="route('sites.show', $site)" icon="bx-line-chart">Dashboard</x-button>
            </x-slot>
        </x-page-header>

        @if ($parentSites->isNotEmpty())
            <div class="flex items-start gap-3 rounded-lg border border-accent/25 bg-accent-soft/60 px-4 py-3 text-sm text-accent-ink">
                <i class="bx bx-git-merge mt-px text-lg"></i>
                <p>Visits here also count in {{ $parentSites->pluck('domain')->join(', ', ' and ') }}</p>
            </div>
        @endif

        <div class="space-y-8">
            <form method="POST" action="{{ route('sites.update', $site) }}" class="space-y-8">
                @csrf
                @method('PUT')

                <x-form-section title="General" description="The display name and the timezone reports are grouped by.">
                    <div class="space-y-5">
                        <div>
                            <x-input-label for="name" value="Site name" />
                            <x-text-input id="name" name="name" type="text" class="mt-1.5" value="{{ old('name', $site->name) }}" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="domain_display" value="Domain" />
                            <x-text-input id="domain_display" type="text" class="mt-1.5" value="{{ $site->domain }}" disabled />
                            <p class="field-help">The domain can’t be changed after the site is created.</p>
                        </div>

                        <div>
                            <x-input-label for="timezone" value="Timezone" />
                            <x-timezone-select id="timezone" name="timezone" :selected="old('timezone', $site->timezone)" class="mt-1.5" />
                            <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
                        </div>
                    </div>
                </x-form-section>

                <x-form-section title="Subdomains" description="Decide whether visits to subdomains roll up into this site.">
                    @include('sites.partials.subdomain-settings', ['site' => $site, 'knownSubdomains' => $knownSubdomains])
                </x-form-section>

                <x-form-section id="monitoring" title="Monitoring" description="Catch JavaScript errors on your pages, and check the site is reachable around the clock." class="scroll-mt-20">
                    <input type="hidden" name="monitoring" value="1">
                    <div class="space-y-5" x-data="{ uptime: @js((bool) old('uptime_enabled', $site->uptime_enabled)) }">
                        <x-toggle name="error_tracking_enabled" :checked="(bool) old('error_tracking_enabled', $site->error_tracking_enabled)" label="Error tracking" description="Record uncaught JavaScript errors and promise rejections sent by the tracking snippet." />

                        <div class="h-px bg-line"></div>

                        <x-toggle name="uptime_enabled" :checked="(bool) old('uptime_enabled', $site->uptime_enabled)" x-model="uptime" label="Uptime monitoring" description="Request the site every {{ config('analytics.uptime.interval_minutes') }} minutes and record response time and downtime." />

                        <div x-show="uptime" x-transition.opacity class="space-y-5 rounded-lg border border-line bg-canvas/50 p-4">
                            <div>
                                <x-input-label for="uptime_url" value="URL to check" />
                                <x-text-input id="uptime_url" name="uptime_url" type="url" class="mt-1.5" value="{{ old('uptime_url', $site->uptime_url) }}" placeholder="https://{{ $site->domain }}" />
                                <p class="field-help">Defaults to the homepage. Use a health-check path like /status if you have one. Must be on {{ $site->domain }}.</p>
                                <x-input-error :messages="$errors->get('uptime_url')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="uptime_paths" value="Also check these pages" />
                                <textarea id="uptime_paths" name="uptime_paths" rows="3" class="input mt-1.5 font-mono text-sm" placeholder="/checkout&#10;/api/health">{{ old('uptime_paths', implode("\n", $site->uptime_paths ?? [])) }}</textarea>
                                <p class="field-help">One path or URL per line, up to 10. The site is marked down when any of them returns an error (4xx/5xx) or can’t be reached.</p>
                                <x-input-error :messages="$errors->get('uptime_paths')" class="mt-2" />
                            </div>
                            <x-toggle name="uptime_alerts_enabled" :checked="(bool) old('uptime_alerts_enabled', $site->uptime_alerts_enabled)" label="Email on downtime" description="Sent to the owner and editors when the site goes down and when it recovers. Slack, Discord and webhooks are set up on the Alerts page." />
                        </div>
                    </div>
                </x-form-section>

                <div class="flex justify-end lg:ps-[calc(16rem+2.5rem)]">
                    <x-primary-button>Save changes</x-primary-button>
                </div>
            </form>

            @include('sites.partials.server-errors')

            <x-form-section title="Goals" description="Conversions shown on the dashboard: a custom event, or reaching a page.">
                @if ($goals->isNotEmpty())
                    <ul class="mb-5 divide-y divide-line overflow-hidden rounded-lg border border-line">
                        @foreach ($goals as $goal)
                            <li class="flex items-center justify-between gap-3 bg-canvas/40 px-3.5 py-2.5 text-sm">
                                <div class="flex min-w-0 items-center gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-success-soft text-success">
                                        <i class="bx {{ $goal->type === 'page' ? 'bx-file' : 'bx-pointer' }} text-base"></i>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-ink">{{ $goal->name }}</p>
                                        <p class="truncate text-xs text-ink-3">
                                            {{ $goal->type === 'page' ? 'Pageview' : 'Event' }} · <code class="text-ink-2">{{ $goal->match }}</code>
                                        </p>
                                    </div>
                                </div>
                                <form method="POST" action="{{ route('sites.goals.destroy', [$site, $goal]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger-ghost btn-sm">Remove</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <form method="POST" action="{{ route('sites.goals.store', $site) }}" class="space-y-4" x-data="{ type: @js(old('type', 'event')) }">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-[9rem_1fr]">
                        <div>
                            <x-input-label for="goal_type" value="Type" />
                            <select id="goal_type" name="type" x-model="type" class="input mt-1.5">
                                <option value="event">Event</option>
                                <option value="page">Pageview</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label for="goal_match" x-text="type === 'page' ? 'Page path' : 'Event name'" value="Event name" />
                            <x-text-input id="goal_match" name="match" type="text" class="mt-1.5" value="{{ old('match') }}" list="recent-event-names" x-bind:placeholder="type === 'page' ? '/thank-you or /docs/*' : 'Signup'" required />
                            <datalist id="recent-event-names">
                                @foreach ($recentEventNames as $eventName)
                                    <option value="{{ $eventName }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>
                    <div>
                        <x-input-label for="goal_name" value="Label (optional)" />
                        <x-text-input id="goal_name" name="name" type="text" class="mt-1.5" value="{{ old('name') }}" />
                    </div>
                    <x-input-error :messages="$errors->goal->all()" />
                    <div class="flex justify-end">
                        <x-secondary-button type="submit"><i class="bx bx-plus text-lg"></i> Add goal</x-secondary-button>
                    </div>
                </form>

                <details class="group mt-5 rounded-lg border border-line bg-canvas/40 text-sm">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-3.5 py-2.5 font-medium text-ink-2 hover:text-ink">
                        <span class="flex items-center gap-2"><i class="bx bx-code-alt text-base text-ink-3"></i> Sending custom events</span>
                        <i class="bx bx-chevron-down text-lg text-ink-3 transition group-open:rotate-180"></i>
                    </summary>
                    <div class="space-y-2.5 border-t border-line px-3.5 pb-3.5 pt-3 text-ink-2">
                        <p>From JavaScript, after the tracking snippet:</p>
                        <pre class="code-block"><code>analytics.track('Signup', { plan: 'pro' })</code></pre>
                        <p>Or with no code, on any clickable element:</p>
                        <pre class="code-block"><code>&lt;button data-analytics-event="Signup" data-analytics-prop-plan="pro"&gt;</code></pre>
                    </div>
                </details>
            </x-form-section>

            @can('delete', $site)
            <x-form-section title="Danger zone" description="Irreversible actions for this site." tone="danger">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm font-medium text-ink">Delete this site</p>
                        <p class="mt-0.5 text-sm text-ink-3">Deletes this site and every event, rollup, and breakdown attached to it.</p>
                    </div>
                    <form method="POST" action="{{ route('sites.destroy', $site) }}" onsubmit="return confirm('Delete this site and all of its analytics data? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <x-danger-button><i class="bx bx-trash text-lg"></i> Delete site</x-danger-button>
                    </form>
                </div>
            </x-form-section>
            @endcan
        </div>
    </x-page>
</x-app-layout>
