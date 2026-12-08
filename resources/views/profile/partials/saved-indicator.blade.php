<p
    x-data="{ show: true }"
    x-show="show"
    x-transition
    x-init="setTimeout(() => show = false, 2000)"
    class="flex items-center gap-1.5 text-sm text-success"
><i class="bx bx-check-circle text-base"></i>{{ __('Saved.') }}</p>
