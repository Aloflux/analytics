@props(['messages'])

@if ($messages)
    <ul {{ $attributes->merge(['class' => 'space-y-1 text-sm text-danger']) }}>
        @foreach ((array) $messages as $message)
            <li class="flex items-start gap-1.5">
                <i class="bx bx-error-circle mt-0.5 shrink-0"></i>
                <span>{{ $message }}</span>
            </li>
        @endforeach
    </ul>
@endif
