@php
    use App\Models\WebVital;

    $ratingStyles = [
        'good' => ['Good', 'text-success', 'bg-success'],
        'needs-improvement' => ['Needs improvement', 'text-warning', 'bg-warning'],
        'poor' => ['Poor', 'text-danger', 'bg-danger'],
    ];
    $devices = ['' => 'All devices', 'desktop' => 'Desktop', 'mobile' => 'Mobile', 'tablet' => 'Tablet'];
    $hasData = collect($summary)->sum('samples') > 0;
    $meta = WebVital::METRICS[$metric];
    $cell = function (string $name, ?float $value) use ($ratingStyles) {
        if ($value === null) {
            return '<span class="text-ink-3">—</span>';
        }
        $class = $ratingStyles[WebVital::rate($name, $value)][1];

        return '<span class="font-medium '.$class.'">'.e(WebVital::format($name, $value)).'</span>';
    };
@endphp

<x-app-layout>
    <x-slot name="title">Page speed · {{ $site->name }}</x-slot>

    <x-page>
        <x-flash />

        <x-page-header title="Page speed" description="Core Web Vitals measured in your visitors’ browsers. Each figure is the 75th percentile: 75% of page loads were this fast or faster." />

        <x-traffic-filters
            :site="$site"
            :range="$range"
            :range-label="$rangeLabel"
            :from="$from"
            :to="$to"
            :earliest="$earliest"
            :filters="[]"
            :filter-url="$filterUrl"
            :filter-options="[]"
            :refresh="true"
        />

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex rounded-lg border border-line bg-surface p-0.5" role="group" aria-label="Device">
                @foreach ($devices as $value => $label)
                    <a
                        href="{{ $filterUrl(['device' => $value ?: null]) }}"
                        @class([
                            'rounded-md px-3 py-1.5 text-sm font-medium transition',
                            'bg-subtle text-ink' => ($filters['device'] ?? '') === $value,
                            'text-ink-3 hover:text-ink' => ($filters['device'] ?? '') !== $value,
                        ])
                    >{{ $label }}</a>
                @endforeach
            </div>
            @if ($filters['path'])
                <a href="{{ $filterUrl(['page' => null]) }}" class="chip hover:text-ink" title="Clear page filter"><i class="bx bx-file text-sm text-ink-3"></i><span class="max-w-[16rem] truncate font-mono">{{ $filters['path'] }}</span><i class="bx bx-x text-sm"></i></a>
            @endif
            @if ($filters['release'])
                <a href="{{ $filterUrl(['release' => null]) }}" class="chip hover:text-ink" title="Clear release filter"><i class="bx bx-purchase-tag text-sm text-ink-3"></i><span class="font-mono">{{ $filters['release'] }}</span><i class="bx bx-x text-sm"></i></a>
            @endif
        </div>

        @unless ($hasData)
            <div class="card px-6 py-14 text-center">
                <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-lg bg-accent-soft text-accent"><i class="bx bx-tachometer text-2xl"></i></div>
                <p class="mt-3 text-sm font-medium text-ink">No page speed data in this range</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink-3">The tracking snippet measures page speed automatically and sends it when a visitor leaves the page. Data appears after the first visits with the current snippet. Safari and Firefox report fewer metrics than Chrome.</p>
            </div>
        @else
            {{-- Core Web Vitals --}}
            <div class="grid gap-4 md:grid-cols-3 lg:gap-6">
                @foreach (['LCP', 'INP', 'CLS'] as $name)
                    @php
                        $row = $summary[$name];
                        $info = WebVital::METRICS[$name];
                        $style = $row['rating'] ? $ratingStyles[$row['rating']] : null;
                    @endphp
                    <a href="{{ $filterUrl(['metric' => $name]) }}" @class([
                        'card group flex flex-col p-5 transition hover:border-line-strong',
                        'ring-2 ring-accent/40 border-accent/40' => $metric === $name,
                    ])>
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-ink">{{ $name }}</p>
                                <p class="text-xs text-ink-3">{{ $info['label'] }}</p>
                            </div>
                            @if ($style)
                                <span class="chip !py-0 text-2xs {{ $style[1] }}">{{ $style[0] }}</span>
                            @endif
                        </div>
                        <p class="mt-3 text-3xl font-semibold tabular-nums tracking-tight {{ $style[1] ?? 'text-ink-3' }}">{{ WebVital::format($name, $row['p75']) }}</p>
                        <div class="mt-4 flex h-2 overflow-hidden rounded-full bg-subtle" role="img" aria-label="{{ $row['shares']['good'] }}% good, {{ $row['shares']['needs-improvement'] }}% needs improvement, {{ $row['shares']['poor'] }}% poor">
                            @foreach ($ratingStyles as $key => [$label, $text, $bg])
                                <span class="{{ $bg }}" style="width: {{ $row['shares'][$key] }}%" title="{{ $label }}: {{ $row['shares'][$key] }}%"></span>
                            @endforeach
                        </div>
                        <div class="mt-2 flex justify-between text-2xs tabular-nums text-ink-3">
                            <span>{{ $row['shares']['good'] }}% good</span>
                            <span>{{ $row['shares']['poor'] }}% poor</span>
                        </div>
                        <p class="mt-3 text-xs text-ink-3">{{ $info['help'] }} Good ≤ {{ WebVital::format($name, $info['good']) }} · {{ number_format($row['samples']) }} {{ Str::plural('sample', $row['samples']) }}</p>
                    </a>
                @endforeach
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:gap-6">
                @foreach (['FCP', 'TTFB'] as $name)
                    @php
                        $row = $summary[$name];
                        $style = $row['rating'] ? $ratingStyles[$row['rating']] : null;
                    @endphp
                    <a href="{{ $filterUrl(['metric' => $name]) }}" @class([
                        'card flex items-center justify-between gap-4 px-5 py-4 transition hover:border-line-strong',
                        'ring-2 ring-accent/40 border-accent/40' => $metric === $name,
                    ])>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-ink">{{ $name }} <span class="font-normal text-ink-3">· {{ WebVital::METRICS[$name]['label'] }}</span></p>
                            <p class="truncate text-xs text-ink-3">{{ WebVital::METRICS[$name]['help'] }}</p>
                        </div>
                        <p class="text-xl font-semibold tabular-nums {{ $style[1] ?? 'text-ink-3' }}">{{ WebVital::format($name, $row['p75']) }}</p>
                    </a>
                @endforeach
            </div>

            <section class="card p-5 sm:p-6">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-ink">
                        <span class="h-2 w-2 rounded-full bg-accent"></span>
                        {{ $metric }} per day (p75)
                    </h2>
                    <span class="text-xs text-ink-3">Good ≤ {{ WebVital::format($metric, $meta['good']) }} · poor &gt; {{ WebVital::format($metric, $meta['poor']) }}</span>
                </div>
                <x-chart
                    type="bar"
                    :labels="array_keys($daily)"
                    :series="[['label' => $metric, 'data' => array_values($daily), 'tone' => 'accent']]"
                    :unit="$meta['unit'] === 'ms' ? ' ms' : ''"
                    :precision="$metric === 'CLS' ? 2 : 0"
                    height="h-44 sm:h-52"
                />
            </section>

            @if (count($pages) > 0)
                <section class="card overflow-hidden">
                    <div class="px-5 py-4 sm:px-6">
                        <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-file text-lg text-ink-3"></i> Pages</h2>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="border-y border-line bg-subtle/60">
                                <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                                    <th class="px-5 py-2.5 sm:px-6">Page</th>
                                    <th class="px-5 py-2.5 text-end">Loads</th>
                                    <th class="px-5 py-2.5 text-end">LCP</th>
                                    <th class="px-5 py-2.5 text-end">INP</th>
                                    <th class="px-5 py-2.5 text-end sm:px-6">CLS</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($pages as $page)
                                    <tr class="text-ink-2 transition hover:bg-subtle/50">
                                        <td class="max-w-[20rem] truncate px-5 py-2.5 sm:px-6">
                                            <a href="{{ $filterUrl(['page' => $page['value']]) }}" class="font-mono text-[0.8125rem] text-ink hover:text-accent hover:underline" title="{{ $page['value'] }}">{{ $page['value'] }}</a>
                                        </td>
                                        <td class="px-5 py-2.5 text-end tabular-nums">{{ number_format($page['loads']) }}</td>
                                        <td class="px-5 py-2.5 text-end tabular-nums">{!! $cell('LCP', $page['LCP']) !!}</td>
                                        <td class="px-5 py-2.5 text-end tabular-nums">{!! $cell('INP', $page['INP']) !!}</td>
                                        <td class="px-5 py-2.5 text-end tabular-nums sm:px-6">{!! $cell('CLS', $page['CLS']) !!}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            @if (count($releases) > 0)
                <section class="card overflow-hidden">
                    <div class="px-5 py-4 sm:px-6">
                        <h2 class="flex items-center gap-2 text-sm font-semibold text-ink"><i class="bx bx-purchase-tag text-lg text-ink-3"></i> Releases</h2>
                        <p class="mt-1 text-sm text-ink-3">Compare page speed across your latest releases.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-left text-sm">
                            <thead class="border-y border-line bg-subtle/60">
                                <tr class="text-2xs font-semibold uppercase tracking-[0.08em] text-ink-3">
                                    <th class="px-5 py-2.5 sm:px-6">Release</th>
                                    <th class="px-5 py-2.5 text-end">Loads</th>
                                    <th class="px-5 py-2.5 text-end">LCP</th>
                                    <th class="px-5 py-2.5 text-end">INP</th>
                                    <th class="px-5 py-2.5 text-end sm:px-6">CLS</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($releases as $row)
                                    <tr class="text-ink-2 transition hover:bg-subtle/50">
                                        <td class="px-5 py-2.5 sm:px-6">
                                            <a href="{{ $filterUrl(['release' => $row['value']]) }}" class="font-mono text-[0.8125rem] text-ink hover:text-accent hover:underline">{{ $row['value'] }}</a>
                                        </td>
                                        <td class="px-5 py-2.5 text-end tabular-nums">{{ number_format($row['loads']) }}</td>
                                        <td class="px-5 py-2.5 text-end tabular-nums">{!! $cell('LCP', $row['LCP']) !!}</td>
                                        <td class="px-5 py-2.5 text-end tabular-nums">{!! $cell('INP', $row['INP']) !!}</td>
                                        <td class="px-5 py-2.5 text-end tabular-nums sm:px-6">{!! $cell('CLS', $row['CLS']) !!}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @endunless

        <details class="group card text-sm">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-2 px-5 py-3.5 font-medium text-ink-2 hover:text-ink">
                <span class="flex items-center gap-2"><i class="bx bx-info-circle text-base text-ink-3"></i> How page speed is measured</span>
                <i class="bx bx-chevron-down text-lg text-ink-3 transition group-open:rotate-180"></i>
            </summary>
            <div class="space-y-2.5 border-t border-line px-5 pb-5 pt-4 text-ink-2">
                <p>The tracking snippet uses the browser’s Performance APIs to measure each page as it is first loaded, and sends one small beacon when the visitor leaves the page. Nothing identifying the visitor is stored: only the page, device type and release.</p>
                <p>Thresholds follow Google’s Core Web Vitals: a page passes when LCP ≤ 2.5 s, INP ≤ 200 ms and CLS ≤ 0.1 at the 75th percentile. In single-page apps, client-side route changes aren’t measured separately.</p>
                <p>To turn it off on a page, add <code class="inline-code">data-vitals="false"</code> to the script tag.</p>
            </div>
        </details>
    </x-page>
</x-app-layout>
