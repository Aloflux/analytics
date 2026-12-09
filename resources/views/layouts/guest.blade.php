<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
        <title>{{ config('app.name', 'Laravel') }}</title>
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            {{-- Form column --}}
            <div class="flex flex-col px-6 py-8 sm:px-10">
                <a href="/" class="flex items-center gap-2.5 self-start">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-accent text-accent-fg shadow-sm">
                        <x-application-logo class="h-4 w-4 fill-current" />
                    </span>
                    <span class="text-[15px] font-semibold tracking-tight">{{ config('app.name') }}</span>
                </a>

                <div class="flex flex-1 items-center justify-center py-12">
                    <div class="w-full max-w-sm">
                        {{ $slot }}
                    </div>
                </div>

                <p class="text-xs text-ink-3">{{ config('app.name') }} is a product of {{ config('app.company') }}</p>
            </div>

            {{-- Brand column --}}
            <div class="relative hidden overflow-hidden border-s border-line bg-[#0e0d1a] lg:block">
                <div class="absolute inset-0 bg-[radial-gradient(60%_50%_at_70%_20%,rgba(124,116,255,0.35),transparent),radial-gradient(50%_40%_at_10%_90%,rgba(52,211,153,0.15),transparent)]"></div>
                <div class="absolute inset-0 opacity-[0.07] [background-image:linear-gradient(rgba(255,255,255,.6)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.6)_1px,transparent_1px)] [background-size:44px_44px] [mask-image:radial-gradient(ellipse_at_center,black,transparent_75%)]"></div>

                <div class="relative flex h-full flex-col justify-center px-14 xl:px-20">
                    <p class="text-sm font-medium text-[#b9b4ff]">Privacy-first analytics</p>
                    <h2 class="mt-3 max-w-md text-3xl font-semibold leading-tight tracking-tight text-white xl:text-4xl">
                        Understand your traffic without tracking your visitors.
                    </h2>

                    {{-- Illustrative preview --}}
                    <div class="mt-10 max-w-lg rounded-lg border border-white/10 bg-white/[0.04] p-5 shadow-2xl backdrop-blur" aria-hidden="true">
                        <div class="grid grid-cols-3 gap-4 border-b border-white/10 pb-4">
                            @foreach ([['Visitors', '12.4k'], ['Pageviews', '38.1k'], ['Bounce', '41%']] as [$k, $v])
                                <div>
                                    <p class="text-[11px] text-white/50">{{ $k }}</p>
                                    <p class="mt-1 text-xl font-semibold tabular-nums text-white">{{ $v }}</p>
                                </div>
                            @endforeach
                        </div>
                        <svg viewBox="0 0 400 110" class="mt-4 h-28 w-full" preserveAspectRatio="none">
                            <defs>
                                <linearGradient id="guest-fill" x1="0" x2="0" y1="0" y2="1">
                                    <stop offset="0" stop-color="#8b84ff" stop-opacity=".45" />
                                    <stop offset="1" stop-color="#8b84ff" stop-opacity="0" />
                                </linearGradient>
                            </defs>
                            <path d="M0 85 C 30 80, 50 60, 80 66 S 130 40, 160 48 S 210 70, 240 52 S 290 18, 320 28 S 370 22, 400 10 L 400 110 L 0 110 Z" fill="url(#guest-fill)" />
                            <path d="M0 85 C 30 80, 50 60, 80 66 S 130 40, 160 48 S 210 70, 240 52 S 290 18, 320 28 S 370 22, 400 10" fill="none" stroke="#8b84ff" stroke-width="2.5" vector-effect="non-scaling-stroke" />
                        </svg>
                        <div class="mt-4 space-y-1.5">
                            @foreach ([['/pricing', 86], ['/blog/launch', 62], ['/docs', 41]] as [$path, $w])
                                <div class="relative h-7 overflow-hidden rounded-md">
                                    <div class="absolute inset-y-0 start-0 rounded-md bg-[#8b84ff]/20" style="width: {{ $w }}%"></div>
                                    <div class="relative flex h-full items-center justify-between px-2.5 font-mono text-[11px] text-white/80">
                                        <span>{{ $path }}</span><span class="text-white/50">{{ $w * 13 }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <ul class="mt-10 grid max-w-lg grid-cols-3 gap-4 text-sm text-white/70">
                        <li class="flex items-center gap-2"><i class="bx bx-cookie text-lg text-[#b9b4ff]"></i> No cookies</li>
                        <li class="flex items-center gap-2"><i class="bx bx-code-alt text-lg text-[#b9b4ff]"></i> One script</li>
                        <li class="flex items-center gap-2"><i class="bx bx-bolt-circle text-lg text-[#b9b4ff]"></i> Fast reports</li>
                    </ul>
                </div>
            </div>
        </div>
    </body>
</html>
