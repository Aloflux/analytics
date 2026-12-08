@if (session('status'))
    <div
        x-data="{ show: true }"
        x-show="show"
        x-transition.opacity
        role="status"
        class="flex items-start gap-3 rounded-lg border border-success/20 bg-success-soft px-4 py-3 text-sm text-ink"
    >
        <i class="bx bx-check-circle mt-px text-lg text-success"></i>
        <p class="flex-1">{{ session('status') }}</p>
        <button type="button" @click="show = false" class="text-ink-3 transition hover:text-ink" aria-label="Dismiss">
            <i class="bx bx-x text-lg"></i>
        </button>
    </div>
@endif

@if (session('error'))
    <div
        x-data="{ show: true }"
        x-show="show"
        x-transition.opacity
        role="alert"
        class="flex items-start gap-3 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-ink"
    >
        <i class="bx bx-error-circle mt-px text-lg text-danger"></i>
        <p class="flex-1">{{ session('error') }}</p>
        <button type="button" @click="show = false" class="text-ink-3 transition hover:text-ink" aria-label="Dismiss">
            <i class="bx bx-x text-lg"></i>
        </button>
    </div>
@endif
