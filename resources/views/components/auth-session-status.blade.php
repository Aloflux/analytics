@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'flex items-start gap-2 rounded-lg border border-success/20 bg-success-soft px-3 py-2.5 text-sm text-ink']) }}>
        <i class="bx bx-check-circle mt-px text-base text-success"></i>
        <span>{{ $status }}</span>
    </div>
@endif
