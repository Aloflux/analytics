<x-app-layout>
    <x-slot name="title">{{ __('Profile') }}</x-slot>

    <x-page width="max-w-5xl">
        <x-page-header :title="__('Profile')" description="Account details for your dashboard login." />

        <div class="space-y-8">
            <x-form-section :title="__('Profile Information')" :description="__('Update your account\'s profile information and email address.')">
                @include('profile.partials.update-profile-information-form')
            </x-form-section>

            <x-form-section :title="__('Update Password')" :description="__('Ensure your account is using a long, random password to stay secure.')">
                @include('profile.partials.update-password-form')
            </x-form-section>

            <x-form-section :title="__('Delete Account')" description="Permanently remove your account and every site it owns." tone="danger">
                @include('profile.partials.delete-user-form')
            </x-form-section>
        </div>
    </x-page>
</x-app-layout>
