@props(['disabled' => false])

@if ($attributes->get('type') === 'password')
    <div x-data="{ show: false }" class="relative">
        <input
            :type="show ? 'text' : 'password'"
            @disabled($disabled)
            {{ $attributes->merge(['class' => 'input pe-10']) }}
        >

        <button
            type="button"
            tabindex="-1"
            @click="show = !show"
            class="absolute inset-y-0 end-0 flex items-center px-3 text-ink-3 transition hover:text-ink focus:outline-none"
            :aria-label="show ? '{{ __('Hide password') }}' : '{{ __('Show password') }}'"
        >
            <i class="bx bx-show text-lg" x-show="!show"></i>
            <i class="bx bx-hide text-lg" x-show="show" x-cloak></i>
        </button>
    </div>
@else
    <input @disabled($disabled) {{ $attributes->merge(['class' => 'input']) }}>
@endif
