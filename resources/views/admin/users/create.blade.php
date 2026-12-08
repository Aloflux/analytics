<x-app-layout>
    <x-slot name="title">New user</x-slot>

    <x-page width="max-w-5xl">
        <x-page-header title="New user" description="They’ll get an email with a link to set their own password." />

        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-8">
            @csrf

            <x-form-section title="Account" description="The name and email they’ll sign in with.">
                <div class="space-y-5">
                    <div>
                        <x-input-label for="name" value="Name" />
                        <x-text-input id="name" name="name" type="text" class="mt-1.5" value="{{ old('name') }}" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Email" />
                        <x-text-input id="email" name="email" type="email" class="mt-1.5" value="{{ old('email') }}" required />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                    <x-toggle name="verified" :checked="(bool) old('verified', true)" label="Mark email as verified" description="Skip the verification email. Leave on if you know the address is theirs." />
                </div>
            </x-form-section>

            <div class="flex justify-end gap-2">
                <x-button variant="ghost" :href="route('admin.users.index')">Cancel</x-button>
                <x-button type="submit" icon="bx-send">Create and send invite</x-button>
            </div>
        </form>
    </x-page>
</x-app-layout>
