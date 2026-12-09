@php
    $states = [
        'firing' => ['Firing', 'border-danger/30 bg-danger-soft text-danger', 'bx-bell'],
        'ok' => ['Normal', 'border-success/30 bg-success-soft text-success', 'bx-check'],
        'no_data' => ['No data', 'border-line bg-subtle text-ink-3', 'bx-minus'],
    ];
    $presets = [
        ['Traffic drop', 'visitors', 'below', 1, 60],
        ['Error spike', 'errors', 'above', 20, 15],
        ['Slow responses', 'response_time', 'above', 2000, 15],
        ['Site unreachable', 'failed_checks', 'above', 1, 15],
    ];
@endphp

<x-app-layout>
    <x-slot name="title">Alerts · {{ $site->name }}</x-slot>

    <x-page>
        <x-flash />

        <x-page-header title="Alerts" description="Threshold rules checked every minute. Emailed to {{ $recipients->pluck('name')->join(', ', ' and ') }} when one starts firing and when it resolves, and posted to the channels below.">
            <x-slot name="actions">
                <x-refresh-picker />
            </x-slot>
        </x-page-header>

        <section class="card overflow-hidden">
            @if ($rules->isEmpty())
                <div class="px-6 py-14 text-center">
                    <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-lg bg-accent-soft text-accent"><i class="bx bx-bell text-2xl"></i></div>
                    <p class="mt-3 text-sm font-medium text-ink">No alert rules yet</p>
                    <p class="mt-1 text-sm text-ink-3">Start from a preset below, or build your own condition.</p>
                </div>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($rules as $rule)
                        @php [$stateLabel, $stateClass, $stateIcon] = $states[$rule->enabled ? $rule->state : 'no_data']; @endphp
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4 sm:px-6 {{ $rule->enabled ? '' : 'opacity-60' }}">
                            <span class="inline-flex w-24 shrink-0 items-center justify-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium {{ $stateClass }}">
                                <i class="bx {{ $stateIcon }} text-sm"></i> {{ $rule->enabled ? $stateLabel : 'Paused' }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-ink">{{ $rule->name }}</p>
                                <p class="truncate text-xs text-ink-3">{{ $rule->condition() }}</p>
                            </div>
                            <div class="text-end">
                                <p class="text-sm font-semibold tabular-nums text-ink">{{ $rule->format($rule->last_value) }}</p>
                                <p class="text-2xs text-ink-3">{{ $rule->last_evaluated_at ? 'checked '.$rule->last_evaluated_at->diffForHumans(short: true) : 'not checked yet' }}</p>
                            </div>
                            @if ($canEdit)
                            <div class="flex items-center gap-1">
                                <form method="POST" action="{{ route('sites.alerts.update', [$site, $rule]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="enabled" value="{{ $rule->enabled ? 0 : 1 }}">
                                    <x-button type="submit" variant="ghost" size="sm" :icon="$rule->enabled ? 'bx-pause' : 'bx-play'" icon-only :title="$rule->enabled ? 'Pause' : 'Resume'" :aria-label="$rule->enabled ? 'Pause rule' : 'Resume rule'" />
                                </form>
                                <form method="POST" action="{{ route('sites.alerts.destroy', [$site, $rule]) }}" onsubmit="return confirm('Delete this alert rule?')">
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" variant="danger-ghost" size="sm" icon="bx-trash" icon-only title="Delete" aria-label="Delete rule" />
                                </form>
                            </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @include('sites.partials.channels')

        @if ($canEdit)
        <x-card title="New alert rule" icon="bx-bell-plus">
            <form
                method="POST"
                action="{{ route('sites.alerts.store', $site) }}"
                x-data="{
                    name: @js(old('name', '')), metric: @js(old('metric', 'errors')), operator: @js(old('operator', 'above')),
                    threshold: @js(old('threshold', 10)), window: @js((int) old('window_minutes', 15)),
                    preset(p) { [this.name, this.metric, this.operator, this.threshold, this.window] = p },
                }"
                class="space-y-5"
            >
                @csrf
                <div class="flex flex-wrap gap-2">
                    <span class="eyebrow me-1 self-center">Presets</span>
                    @foreach ($presets as $preset)
                        <button type="button" class="chip transition hover:border-accent/40 hover:text-ink" @click="preset(@js($preset))">{{ $preset[0] }}</button>
                    @endforeach
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1.3fr_1fr_0.8fr_1fr]">
                    <div>
                        <x-input-label for="metric" value="When" />
                        <select id="metric" name="metric" x-model="metric" class="input mt-1.5">
                            @foreach (\App\Models\AlertRule::METRICS as $key => $meta)
                                <option value="{{ $key }}">{{ $meta['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="operator" value="Is" />
                        <select id="operator" name="operator" x-model="operator" class="input mt-1.5">
                            <option value="above">Above</option>
                            <option value="below">Below</option>
                        </select>
                    </div>
                    <div>
                        <x-input-label for="threshold" value="Threshold" />
                        <x-text-input id="threshold" name="threshold" type="number" step="any" min="0" x-model="threshold" class="mt-1.5" required />
                    </div>
                    <div>
                        <x-input-label for="window_minutes" value="Over the last" />
                        <select id="window_minutes" name="window_minutes" x-model.number="window" class="input mt-1.5">
                            @foreach (\App\Models\AlertRule::WINDOWS as $minutes => $label)
                                <option value="{{ $minutes }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <x-input-label for="alert_name" value="Name (optional)" />
                    <x-text-input id="alert_name" name="name" type="text" x-model="name" class="mt-1.5" placeholder="Error spike" />
                </div>
                <x-input-error :messages="$errors->alert->all()" />
                <div class="flex justify-end">
                    <x-primary-button><i class="bx bx-plus text-lg"></i> Add rule</x-primary-button>
                </div>
            </form>
        </x-card>
        @endif
    </x-page>
</x-app-layout>
