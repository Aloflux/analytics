@php
    $site ??= null;
    $knownSubdomains ??= collect();
    $mode = old('subdomain_mode', $site?->subdomain_mode ?? \App\Models\Site::SUBDOMAINS_NONE);
    $selected = collect(old('included_subdomains', $site?->included_subdomains ?? []));
    $domainLabel = $site?->domain ?? 'this domain';
    $choices = [
        'none' => ['Don’t include subdomains', 'Only '.$domainLabel.' itself. A subdomain you add as its own site is tracked separately.'],
        'all' => ['All subdomains', 'Every *.'.$domainLabel.' visit also counts here.'],
        'selected' => ['Only selected subdomains', 'Pick one or more subdomains to count here; the rest are ignored.'],
    ];
@endphp

<fieldset x-data="{ mode: @js($mode) }">
    <legend class="text-sm font-medium text-zinc-700">Subdomain traffic</legend>
    <p class="mt-0.5 text-xs text-zinc-400">Subdomains that are their own site keep their own dashboard either way; opting in here also adds their visits to this site.</p>

    <div class="mt-3 space-y-2">
        @foreach ($choices as $value => [$label, $help])
            <label class="flex items-start gap-3 rounded-lg px-3 py-2 ring-1 ring-zinc-200" :class="mode === '{{ $value }}' && 'ring-teal-600 bg-teal-50/40'">
                <input type="radio" name="subdomain_mode" value="{{ $value }}" x-model="mode" class="mt-0.5 border-zinc-300 text-teal-600 focus:ring-teal-600" />
                <span>
                    <span class="block text-sm font-medium text-zinc-700">{{ $label }}</span>
                    <span class="mt-0.5 block text-xs text-zinc-400">{{ $help }}</span>
                </span>
            </label>
        @endforeach
    </div>

    <div x-show="mode === 'selected'" x-cloak class="mt-3 space-y-3 rounded-lg bg-zinc-50 p-3">
        @if ($knownSubdomains->isNotEmpty())
            <div class="space-y-1.5">
                @foreach ($knownSubdomains as $host)
                    <label class="flex items-center gap-2 text-sm text-zinc-700">
                        <input type="checkbox" name="included_subdomains[]" value="{{ $host }}" @checked($selected->contains($host)) class="rounded border-zinc-300 text-teal-600 focus:ring-teal-600" />
                        {{ $host }}
                    </label>
                @endforeach
            </div>
        @endif
        <div>
            <x-input-label for="included_subdomains_extra" value="{{ $knownSubdomains->isNotEmpty() ? 'Other subdomains' : 'Subdomains' }}" />
            <x-text-input id="included_subdomains_extra" name="included_subdomains_extra" type="text" class="mt-1 block w-full" value="{{ old('included_subdomains_extra') }}" placeholder="blog, shop" />
            <p class="mt-1 text-xs text-zinc-400">Comma-separated. “blog” means blog.{{ $domainLabel }}.</p>
        </div>
    </div>
    <x-input-error :messages="$errors->get('included_subdomains')" class="mt-2" />
    <x-input-error :messages="$errors->get('subdomain_mode')" class="mt-2" />
</fieldset>
