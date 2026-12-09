@php
    $features = [
        ['bx-cookie', 'No cookies, no consent banner', 'Visitors are recognized only within a single day, using a salted hash that rotates at midnight. Nothing links one day to the next.'],
        ['bx-code-alt', 'One script tag', 'Paste a small snippet before </body> on any site you own and pageviews start showing up on your dashboard immediately.'],
        ['bx-bolt-circle', 'Built to stay fast', 'History is pre-aggregated nightly, so your dashboard stays quick to load no matter how much traffic you track.'],
        ['bx-target-lock', 'Goals & custom events', 'Track signups and clicks with one line of JavaScript or a data attribute, then watch conversion rates.'],
        ['bx-sitemap', 'Subdomains, your way', 'Roll blog and shop subdomains into one view, or keep each on its own dashboard.'],
        ['bx-spreadsheet', 'Your data, exportable', 'Download pageviews, daily totals, and every breakdown as CSV for any period and filter.'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
        <title>{{ config('app.name') }} &mdash; traffic, errors and uptime for every site you run</title>
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <div class="relative isolate flex min-h-screen flex-col overflow-hidden">
            <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[38rem] bg-[radial-gradient(55%_60%_at_50%_0%,rgb(var(--accent)/0.16),transparent)]"></div>
            <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[38rem] opacity-50 [background-image:linear-gradient(rgb(var(--line))_1px,transparent_1px),linear-gradient(90deg,rgb(var(--line))_1px,transparent_1px)] [background-size:56px_56px] [mask-image:radial-gradient(ellipse_at_top,black,transparent_70%)]"></div>

            <header class="w-full">
                <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
                    <a href="/" class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-accent text-accent-fg shadow-sm">
                            <x-application-logo class="h-4 w-4 fill-current" />
                        </span>
                        <span class="text-[15px] font-semibold tracking-tight">{{ config('app.name') }}</span>
                    </a>

                    <nav class="flex items-center gap-2">
                        @auth
                            <x-button :href="route('dashboard')" icon="bx-right-arrow-alt" class="flex-row-reverse">Go to dashboard</x-button>
                        @else
                            <x-button variant="ghost" :href="route('login')">Log in</x-button>
                            <x-button :href="route('register')">Sign up free</x-button>
                        @endauth
                    </nav>
                </div>
            </header>

            <main class="flex-1">
                {{-- Hero --}}
                <section class="mx-auto max-w-6xl px-6 pb-16 pt-14 text-center sm:pt-20">
                    <span class="chip mx-auto shadow-card">
                        <i class="bx bx-shield-quarter text-sm text-accent"></i>
                        Privacy-first · Self-hosted
                    </span>
                    <h1 class="mx-auto mt-6 max-w-3xl text-4xl font-semibold tracking-tight text-ink sm:text-6xl sm:leading-[1.05]">
                        Website analytics without the cookie banner
                    </h1>
                    <p class="mx-auto mt-5 max-w-2xl text-lg leading-relaxed text-ink-2">
                        Add a site, paste one script tag, and watch pageviews, sessions, and referrers roll in.
                        No cookies, no third-party trackers, no consent popup required.
                    </p>

                    <div class="mt-9 flex flex-wrap items-center justify-center gap-3">
                        @auth
                            <x-button :href="route('dashboard')" class="h-11 px-5 text-[15px]">Go to your dashboard</x-button>
                        @else
                            <x-button :href="route('register')" class="h-11 px-5 text-[15px]">Create a free account</x-button>
                            <x-button variant="secondary" :href="route('login')" class="h-11 px-5 text-[15px]">Log in</x-button>
                        @endauth
                    </div>

                    {{-- Product preview (illustrative) --}}
                    <div class="relative mx-auto mt-16 max-w-4xl" aria-hidden="true">
                        <div class="absolute -inset-x-8 -bottom-8 top-10 -z-10 rounded-[2rem] bg-accent/10 blur-3xl"></div>
                        <div class="card overflow-hidden text-start shadow-pop">
                            <div class="flex items-center gap-1.5 border-b border-line bg-subtle/60 px-4 py-2.5">
                                <span class="h-2.5 w-2.5 rounded-full bg-line-strong"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-line-strong"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-line-strong"></span>
                                <span class="ms-3 rounded-md bg-surface px-3 py-0.5 text-xs text-ink-3 ring-1 ring-line">example.com · Last 30 days</span>
                            </div>
                            <div class="grid grid-cols-2 gap-px bg-line sm:grid-cols-4">
                                @foreach ([['Visitors', '24,318'], ['Pageviews', '71,902'], ['Bounce rate', '38%'], ['Avg. duration', '02:41']] as [$label, $value])
                                    <div class="bg-surface px-5 py-4">
                                        <p class="text-xs font-medium text-ink-3">{{ $label }}</p>
                                        <p class="mt-1 text-2xl font-semibold tabular-nums tracking-tight">{{ $value }}</p>
                                    </div>
                                @endforeach
                            </div>
                            <div class="grid gap-6 border-t border-line p-5 md:grid-cols-[1.6fr_1fr]">
                                <svg viewBox="0 0 400 140" class="h-40 w-full" preserveAspectRatio="none">
                                    <defs>
                                        <linearGradient id="hero-fill" x1="0" x2="0" y1="0" y2="1">
                                            <stop offset="0" stop-color="rgb(var(--accent))" stop-opacity=".28" />
                                            <stop offset="1" stop-color="rgb(var(--accent))" stop-opacity="0" />
                                        </linearGradient>
                                    </defs>
                                    @foreach ([35, 70, 105] as $y)
                                        <line x1="0" x2="400" y1="{{ $y }}" y2="{{ $y }}" stroke="rgb(var(--line))" vector-effect="non-scaling-stroke" />
                                    @endforeach
                                    <path d="M0 110 C 25 104, 45 88, 70 92 S 115 70, 140 76 S 185 96, 210 80 S 255 40, 280 50 S 330 58, 350 36 S 385 22, 400 18 L 400 140 L 0 140 Z" fill="url(#hero-fill)" />
                                    <path d="M0 110 C 25 104, 45 88, 70 92 S 115 70, 140 76 S 185 96, 210 80 S 255 40, 280 50 S 330 58, 350 36 S 385 22, 400 18" fill="none" stroke="rgb(var(--accent))" stroke-width="2.5" vector-effect="non-scaling-stroke" />
                                </svg>
                                <div class="space-y-1.5">
                                    <p class="eyebrow mb-2">Top pages</p>
                                    @foreach ([['/', 100], ['/pricing', 64], ['/blog/launch', 47], ['/docs', 31]] as [$path, $w])
                                        <div class="relative h-7">
                                            <div class="absolute inset-y-0 start-0 rounded-md bg-accent/10" style="width: {{ $w }}%"></div>
                                            <div class="relative flex h-full items-center justify-between px-2.5 text-xs">
                                                <span class="font-mono text-ink">{{ $path }}</span>
                                                <span class="tabular-nums text-ink-2">{{ number_format($w * 91) }}</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- Features --}}
                <section class="mx-auto max-w-6xl px-6 py-16">
                    <div class="mx-auto max-w-2xl text-center">
                        <p class="eyebrow !text-accent">Why it’s different</p>
                        <h2 class="mt-3 text-3xl font-semibold tracking-tight">Everything you need, nothing that follows people around</h2>
                    </div>
                    <div class="mt-12 grid gap-px overflow-hidden rounded-lg border border-line bg-line sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($features as [$icon, $title, $body])
                            <div class="bg-surface p-6">
                                <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-accent-soft text-accent">
                                    <i class="bx {{ $icon }} text-xl"></i>
                                </div>
                                <h3 class="mt-4 font-semibold text-ink">{{ $title }}</h3>
                                <p class="mt-1.5 text-sm leading-relaxed text-ink-3">{{ $body }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- Install --}}
                <section class="mx-auto max-w-6xl px-6 py-16">
                    <div class="grid items-center gap-10 overflow-hidden rounded-lg border border-line bg-surface p-8 shadow-card sm:p-12 lg:grid-cols-2">
                        <div>
                            <h2 class="text-3xl font-semibold tracking-tight">Live in under a minute</h2>
                            <p class="mt-3 text-ink-2">Register your domain, copy the snippet, and paste it into your site’s layout. That’s the whole install.</p>
                            <ol class="mt-6 space-y-3 text-sm text-ink-2">
                                @foreach (['Create an account and add your site', 'Paste the script before </body>', 'Open your dashboard and watch visitors arrive'] as $step)
                                    <li class="flex items-center gap-3">
                                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-accent text-xs font-semibold text-accent-fg">{{ $loop->iteration }}</span>
                                        {{ $step }}
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        <pre class="code-block !p-5 !text-[13px]"><code><span class="text-zinc-500">&lt;!-- before &lt;/body&gt; --&gt;</span>
<span class="text-[#b9b4ff]">&lt;script</span> defer
  <span class="text-emerald-300">src</span>=<span class="text-amber-200">"{{ url('/tracker.js') }}"</span>
  <span class="text-emerald-300">data-site</span>=<span class="text-amber-200">"example.com"</span><span class="text-[#b9b4ff]">&gt;&lt;/script&gt;</span></code></pre>
                    </div>
                </section>

                @guest
                    <section class="mx-auto max-w-6xl px-6 pb-20 pt-4 text-center">
                        <h2 class="text-2xl font-semibold tracking-tight">Ready to see your traffic clearly?</h2>
                        <x-button :href="route('register')" class="mt-6 h-11 px-5 text-[15px]">Create a free account</x-button>
                    </section>
                @endguest
            </main>

            <footer class="w-full border-t border-line">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-6 py-6 text-sm text-ink-3">
                    <span class="flex items-center gap-2">
                        <x-application-logo class="h-3.5 w-3.5 fill-current text-accent" />
                        {{ config('app.name') }}
                    </span>
                    <span>A product of {{ config('app.company') }} · © {{ date('Y') }}</span>
                </div>
            </footer>
        </div>
    </body>
</html>
