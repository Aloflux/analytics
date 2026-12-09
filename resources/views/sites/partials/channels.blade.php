@php
    $channelTypes = \App\Models\NotificationChannel::TYPES;
    $channelEvents = \App\Models\NotificationChannel::EVENTS;
    $newSecret = session('newChannelSecret');
@endphp

<x-card title="Notification channels" icon="bx-broadcast" description="Post alerts, downtime and new errors to Slack, Discord, or your own webhook endpoint.">
    <div>
        @if ($channels->isEmpty())
            <p class="rounded-lg border border-dashed border-line px-4 py-6 text-center text-sm text-ink-3">
                No channels yet. Alerts are sent by email only.
            </p>
        @else
            <ul class="divide-y divide-line overflow-hidden rounded-lg border border-line">
                @foreach ($channels as $channel)
                    <li class="space-y-3 bg-canvas/40 px-4 py-3.5 {{ $channel->enabled ? '' : 'opacity-60' }}" x-data="{ editing: false }">
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-subtle text-ink-2">
                                <i class="bx {{ $channelTypes[$channel->type]['icon'] }} text-xl"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="flex items-center gap-2 truncate text-sm font-semibold text-ink">
                                    {{ $channel->name }}
                                    @unless ($channel->enabled)<span class="chip !py-0 text-2xs">Paused</span>@endunless
                                </p>
                                <p class="truncate font-mono text-xs text-ink-3">{{ $channel->maskedUrl() }}</p>
                            </div>
                            <div class="text-end text-xs">
                                @if ($channel->last_sent_at === null)
                                    <span class="text-ink-3">Nothing sent yet</span>
                                @elseif ($channel->last_ok)
                                    <span class="inline-flex items-center gap-1 text-success"><i class="bx bx-check-circle"></i> Delivered {{ $channel->last_sent_at->diffForHumans(short: true) }}</span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-danger" title="{{ $channel->last_error }}"><i class="bx bx-error-circle"></i> Failed {{ $channel->last_sent_at->diffForHumans(short: true) }}</span>
                                @endif
                            </div>
                            @if ($canEdit)
                                <div class="flex items-center gap-1">
                                    <form method="POST" action="{{ route('sites.channels.test', [$site, $channel]) }}">
                                        @csrf
                                        <x-button type="submit" variant="ghost" size="sm" icon="bx-send">Test</x-button>
                                    </form>
                                    <x-button type="button" variant="ghost" size="sm" icon="bx-slider-alt" icon-only title="Choose events" aria-label="Choose events" @click="editing = ! editing" />
                                    <form method="POST" action="{{ route('sites.channels.update', [$site, $channel]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="enabled" value="{{ $channel->enabled ? 0 : 1 }}">
                                        <x-button type="submit" variant="ghost" size="sm" :icon="$channel->enabled ? 'bx-pause' : 'bx-play'" icon-only :title="$channel->enabled ? 'Pause' : 'Resume'" :aria-label="$channel->enabled ? 'Pause channel' : 'Resume channel'" />
                                    </form>
                                    <form method="POST" action="{{ route('sites.channels.destroy', [$site, $channel]) }}" onsubmit="return confirm('Remove this channel?')">
                                        @csrf
                                        @method('DELETE')
                                        <x-button type="submit" variant="danger-ghost" size="sm" icon="bx-trash" icon-only title="Remove" aria-label="Remove channel" />
                                    </form>
                                </div>
                            @endif
                        </div>

                        @if ($channel->last_ok === false && $channel->last_error)
                            <p class="rounded-md bg-danger-soft px-3 py-1.5 font-mono text-xs text-danger">{{ $channel->last_error }}</p>
                        @endif

                        <div class="flex flex-wrap gap-1.5" x-show="! editing">
                            @foreach ($channel->events ?? [] as $event)
                                <span class="chip !py-0 text-2xs">{{ $channelEvents[$event] ?? $event }}</span>
                            @endforeach
                        </div>

                        @if ($canEdit)
                            <form method="POST" action="{{ route('sites.channels.update', [$site, $channel]) }}" x-show="editing" x-cloak class="space-y-3">
                                @csrf
                                @method('PATCH')
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach ($channelEvents as $value => $label)
                                        <label class="flex items-center gap-2 text-sm text-ink-2">
                                            <input type="checkbox" name="events[]" value="{{ $value }}" class="rounded" @checked(in_array($value, $channel->events ?? [], true))>
                                            {{ $label }}
                                        </label>
                                    @endforeach
                                </div>
                                <div class="flex justify-end gap-2">
                                    <x-button type="button" variant="ghost" size="sm" @click="editing = false">Cancel</x-button>
                                    <x-button type="submit" variant="secondary" size="sm">Save events</x-button>
                                </div>
                            </form>
                        @endif

                        @if ($channel->type === 'webhook' && $newSecret && $newSecret[0] === $channel->id)
                            <div class="rounded-lg border border-accent/25 bg-accent-soft/60 px-3.5 py-3 text-sm text-accent-ink">
                                <p class="font-medium">Signing secret. Copy it now, it won’t be shown again.</p>
                                <pre class="code-block mt-2"><code>{{ $newSecret[1] }}</code></pre>
                                <p class="mt-2 text-xs">Each request has <code class="inline-code">X-Webhook-Signature: sha256=HMAC(secret, timestamp + "." + body)</code> and <code class="inline-code">X-Webhook-Timestamp</code>.</p>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($canEdit)
            <form
                method="POST"
                action="{{ route('sites.channels.store', $site) }}"
                class="mt-5 space-y-4 rounded-lg border border-line p-4"
                x-data="{ type: @js(old('type', 'slack')), placeholders: @js(collect($channelTypes)->map(fn ($t) => $t['placeholder'])) }"
            >
                @csrf
                <p class="text-sm font-semibold text-ink">Add a channel</p>
                <div class="grid gap-4 sm:grid-cols-[10rem_1fr]">
                    <div>
                        <x-input-label for="channel_type" value="Type" />
                        <select id="channel_type" name="type" x-model="type" class="input mt-1.5">
                            @foreach ($channelTypes as $value => $meta)
                                <option value="{{ $value }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="channel_url" value="Webhook URL" />
                        <x-text-input id="channel_url" name="url" type="url" class="mt-1.5" value="{{ old('url') }}" x-bind:placeholder="placeholders[type]" required />
                        <p class="field-help" x-show="type === 'slack'">In Slack: Apps → Incoming Webhooks → Add to a channel, then copy the URL.</p>
                        <p class="field-help" x-show="type === 'discord'" x-cloak>In Discord: channel settings → Integrations → Webhooks → New Webhook → Copy URL.</p>
                        <p class="field-help" x-show="type === 'webhook'" x-cloak>We POST signed JSON to this URL. You’ll see the signing secret once after adding it.</p>
                    </div>
                </div>
                <div>
                    <x-input-label for="channel_name" value="Name (optional)" />
                    <x-text-input id="channel_name" name="name" type="text" class="mt-1.5" value="{{ old('name') }}" placeholder="#ops-alerts" />
                </div>
                <fieldset>
                    <legend class="text-sm font-medium text-ink">Send</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-2">
                        @foreach ($channelEvents as $value => $label)
                            <label class="flex items-center gap-2 text-sm text-ink-2">
                                <input type="checkbox" name="events[]" value="{{ $value }}" class="rounded" @checked(in_array($value, old('events', array_keys($channelEvents)), true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <x-input-error :messages="$errors->channel->all()" />
                <div class="flex justify-end">
                    <x-secondary-button type="submit"><i class="bx bx-plus text-lg"></i> Add channel</x-secondary-button>
                </div>
            </form>
        @endif
    </div>
</x-card>
