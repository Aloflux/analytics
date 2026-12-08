@props(['width' => 'max-w-6xl'])

<div {{ $attributes->merge(['class' => $width.' mx-auto px-4 py-6 sm:px-6 sm:py-8 lg:px-8 space-y-6']) }}>
    {{ $slot }}
</div>
