@php
    $site ??= null;
    $knownSubdomains ??= collect();
    $mode = old('subdomain_mode', $site?->subdomain_mode ?? \App\Models\Site::SUBDOMAINS_NONE);
    $selected = collect(old('included_subdomains', $site?->included_subdomains ?? []));
    $domainLabel = $site?->domain ?? 'this domain';
    $choices = [
        'none' => ['Don’t include subdomains', 'Only '.$domainLabel.' itself. A subdomain you add as its own site is tracked separately.', 'bx-target-lock'],
        'all' => ['All subdomains', 'Every *.'.$domainLabel.' visit also counts here.', 'bx-sitemap'],
        'selected' => ['Only selected subdomains', 'Pick one or more subdomains to count here; the rest are ignored.', 'bx-list-check'],
    ];
@endphp

<fieldset x-data="{ mode: @js($mode) }">
    <legend class="field-label">Subdomain traffic</legend>
    <p class="field-help !mt-1">Subdomains that are their own site keep their own dashboard either way; opting in here also adds their visits to this site.</p>

    <div class="mt-4 grid gap-2">
        @foreach ($choices as $value => [$label, $help, $icon])
            <label
                class="relative flex cursor-pointer items-start gap-3 rounded-lg border px-3.5 py-3 transition"
                :class="mode === '{{ $value }}' ? 'border-accent bg-accent-soft/50 ring-1 ring-accent' : 'border-line hover:border-line-strong hover:bg-subtle/50'"
            >
                <input type="radio" name="subdomain_mode" value="{{ $value }}" x-model="mode" class="mt-0.5" />
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-ink">{{ $label }}</span>
                    <span class="mt-0.5 block text-xs text-ink-3">{{ $help }}</span>
                </span>
                <i class="bx {{ $icon }} text-lg" :class="mode === '{{ $value }}' ? 'text-accent' : 'text-ink-3/60'"></i>
            </label>
        @endforeach
    </div>

    <div x-show="mode === 'selected'" x-cloak x-transition.opacity class="mt-3 space-y-4 rounded-lg border border-line bg-canvas/60 p-4">
        @if ($knownSubdomains->isNotEmpty())
            <div>
                <p class="eyebrow mb-2">Seen recently</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($knownSubdomains as $host)
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-line bg-surface px-2.5 py-1.5 text-sm text-ink has-[:checked]:border-accent has-[:checked]:bg-accent-soft/60">
                            <input type="checkbox" name="included_subdomains[]" value="{{ $host }}" @checked($selected->contains($host)) class="rounded" />
                            {{ $host }}
                        </label>
                    @endforeach
                </div>
            </div>
        @endif
        <div>
            <x-input-label for="included_subdomains_extra" value="{{ $knownSubdomains->isNotEmpty() ? 'Other subdomains' : 'Subdomains' }}" />
            <x-text-input id="included_subdomains_extra" name="included_subdomains_extra" type="text" class="mt-1.5" value="{{ old('included_subdomains_extra') }}" placeholder="blog, shop" />
            <p class="field-help">Comma-separated. “blog” means blog.{{ $domainLabel }}.</p>
        </div>
    </div>
    <x-input-error :messages="$errors->get('included_subdomains')" class="mt-2" />
    <x-input-error :messages="$errors->get('subdomain_mode')" class="mt-2" />
</fieldset>
