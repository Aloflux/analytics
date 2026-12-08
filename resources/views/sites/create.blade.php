<x-app-layout>
    <x-slot name="title">Add a site</x-slot>

    <x-page width="max-w-5xl">
        <x-page-header title="Add a site" description="You’ll get a snippet to paste on the site after saving." />

        <form method="POST" action="{{ route('sites.store') }}" class="space-y-8">
            @csrf

            <x-form-section title="Details" description="How the site appears here, and the domain the tracker reports from.">
                <div class="space-y-5">
                    <div>
                        <x-input-label for="name" value="Site name" />
                        <x-text-input id="name" name="name" type="text" class="mt-1.5" value="{{ old('name') }}" placeholder="Marketing site" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="domain" value="Domain" />
                        <div class="relative mt-1.5">
                            <span class="pointer-events-none absolute inset-y-0 start-0 flex items-center ps-3 text-sm text-ink-3">https://</span>
                            <x-text-input id="domain" name="domain" type="text" class="ps-[4.25rem]" value="{{ old('domain') }}" placeholder="example.com" required />
                        </div>
                        <p class="field-help">A domain or subdomain, e.g. example.com or blog.example.com. A pasted URL is fine.</p>
                        <x-input-error :messages="$errors->get('domain')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="timezone" value="Timezone" />
                        <x-timezone-select id="timezone" name="timezone" :selected="old('timezone', 'UTC')" class="mt-1.5" />
                        <p class="field-help">Days in reports start at midnight in this timezone.</p>
                        <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
                    </div>
                </div>
            </x-form-section>

            <x-form-section title="Subdomains" description="Decide whether visits to subdomains roll up into this site.">
                @include('sites.partials.subdomain-settings', [])
            </x-form-section>

            <div class="flex items-center justify-end gap-2 border-t border-line pt-6">
                <x-button variant="ghost" :href="route('sites.index')">Cancel</x-button>
                <x-primary-button>Add site</x-primary-button>
            </div>
        </form>
    </x-page>
</x-app-layout>
