<x-guest-layout>
    <x-auth-header :title="__('Reset your password')" icon="bx-lock-alt">
        {{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
    </x-auth-header>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="mt-1.5" type="email" name="email" :value="old('email')" placeholder="you@example.com" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-primary-button class="w-full">
            {{ __('Email Password Reset Link') }}
        </x-primary-button>
    </form>

    <p class="mt-8 text-center text-sm">
        <a href="{{ route('login') }}" class="inline-flex items-center gap-1 font-medium text-ink-2 hover:text-ink">
            <i class="bx bx-left-arrow-alt text-base"></i> {{ __('Back to log in') }}
        </a>
    </p>
</x-guest-layout>
