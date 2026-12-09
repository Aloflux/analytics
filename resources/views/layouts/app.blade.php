<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
        <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>
    </head>
    <body class="min-h-screen bg-canvas font-sans text-ink antialiased">
        <div
            x-data="shell"
            @keydown.escape.window="sidebarOpen = false"
            class="min-h-screen transition-[padding] duration-200"
            :class="sidebarExpanded ? 'lg:ps-64' : 'lg:ps-[4.25rem]'"
        >
            @include('layouts.sidebar')
            @include('layouts.partials.view-as-banner')
            @include('layouts.navbar')

            <main>
                {{ $slot }}
            </main>
        </div>

        @stack('scripts')
    </body>
</html>
