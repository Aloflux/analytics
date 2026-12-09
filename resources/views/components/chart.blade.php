{{--
    Themed Chart.js chart that follows light/dark mode.

    series:      [['label' => 'Errors', 'data' => [...], 'tone' => 'danger'|'accent'|'success'|'warning']]
    annotations: [['from' => labelIndex, 'to' => labelIndex, 'label' => 'Down']] shaded spans
                 (Grafana-style region annotations, e.g. downtime incidents)
    unit:        suffix for tooltip/axis values, e.g. ' ms'
    precision:   decimal places on the y axis (0 for counts, 2 for e.g. layout shift)
--}}
@props(['type' => 'line', 'labels' => [], 'series' => [], 'annotations' => [], 'unit' => '', 'height' => 'h-56 sm:h-64', 'dateLabels' => true, 'precision' => 0])

@php
    $config = [
        'type' => $type,
        'labels' => array_values($labels),
        'series' => $series,
        'annotations' => $annotations,
        'unit' => $unit,
        'dateLabels' => $dateLabels,
        'precision' => $precision,
    ];
@endphp

<div {{ $attributes->merge(['class' => 'relative '.$height]) }}>
    <canvas data-theme-chart='@json($config)' role="img" aria-label="{{ collect($series)->pluck('label')->join(', ') }} chart"></canvas>
</div>

@once
    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
        <script>
            (() => {
                const token = (name, alpha = 1) => {
                    const [r, g, b] = getComputedStyle(document.documentElement).getPropertyValue(name).trim().split(/\s+/);
                    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
                };
                const toneVar = { accent: '--accent', danger: '--danger', success: '--success', warning: '--warning' };
                const formatLabel = (label) => {
                    if (/^\d{4}-\d{2}-\d{2}$/.test(label)) {
                        return new Date(label + 'T00:00:00').toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
                    }
                    if (/^\d{4}-\d{2}-\d{2}T/.test(label)) {
                        return new Date(label).toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' });
                    }
                    return label;
                };

                // Shaded vertical spans behind the data (incidents, deploys...).
                const annotationPlugin = {
                    id: 'regions',
                    beforeDatasetsDraw(chart, args, options) {
                        const spans = options.spans || [];
                        if (!spans.length) return;
                        const { ctx, chartArea, scales: { x } } = chart;
                        const step = x.getPixelForValue(1) - x.getPixelForValue(0) || 8;
                        ctx.save();
                        for (const span of spans) {
                            const left = Math.max(chartArea.left, x.getPixelForValue(span.from) - step / 2);
                            const right = Math.min(chartArea.right, x.getPixelForValue(span.to) + step / 2);
                            ctx.fillStyle = token('--danger', 0.12);
                            ctx.fillRect(left, chartArea.top, Math.max(2, right - left), chartArea.bottom - chartArea.top);
                            ctx.fillStyle = token('--danger', 0.8);
                            ctx.fillRect(left, chartArea.top, Math.max(2, right - left), 2);
                        }
                        ctx.restore();
                    },
                };

                const build = (canvas) => {
                    const cfg = JSON.parse(canvas.dataset.themeChart);
                    const isBar = cfg.type === 'bar';
                    const datasets = cfg.series.map((s) => {
                        const color = toneVar[s.tone || 'accent'] || '--accent';
                        return {
                            label: s.label,
                            data: s.data,
                            _tone: color,
                            borderColor: token(color),
                            backgroundColor: isBar ? token(color, 0.75) : (ctx) => {
                                const { ctx: c, chartArea } = ctx.chart;
                                if (!chartArea) return token(color, 0.1);
                                const g = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                                g.addColorStop(0, token(color, 0.22));
                                g.addColorStop(1, token(color, 0));
                                return g;
                            },
                            hoverBackgroundColor: token(color),
                            borderWidth: isBar ? 0 : 2,
                            borderRadius: isBar ? 3 : 0,
                            maxBarThickness: 28,
                            fill: !isBar,
                            spanGaps: false,
                            cubicInterpolationMode: 'monotone',
                            pointRadius: s.data.length === 1 ? 3 : 0,
                            pointHoverRadius: 4,
                            pointBackgroundColor: token(color),
                        };
                    });

                    const chart = new Chart(canvas, {
                        type: cfg.type,
                        data: { labels: cfg.labels.map(cfg.dateLabels ? formatLabel : (l) => l), datasets },
                        plugins: [annotationPlugin],
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
                            plugins: {
                                regions: { spans: cfg.annotations },
                                legend: { display: datasets.length > 1, align: 'end', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, color: token('--ink-2') } },
                                tooltip: {
                                    backgroundColor: token('--ink'), titleColor: token('--canvas', 0.65), bodyColor: token('--canvas'),
                                    padding: 10, cornerRadius: 8, displayColors: datasets.length > 1,
                                    callbacks: { label: (item) => `${item.dataset.label}: ${item.formattedValue}${cfg.unit}` },
                                },
                            },
                            scales: {
                                x: { grid: { display: false }, border: { display: false }, ticks: { color: token('--ink-3'), maxRotation: 0, autoSkipPadding: 20 } },
                                y: { beginAtZero: true, border: { display: false }, grid: { color: token('--line') }, ticks: { precision: cfg.precision ?? 0, color: token('--ink-3'), padding: 8, callback: (v) => v + cfg.unit } },
                            },
                        },
                    });

                    window.addEventListener('theme-changed', () => {
                        chart.data.datasets.forEach((d) => {
                            d.borderColor = d.pointBackgroundColor = d.hoverBackgroundColor = token(d._tone);
                            if (isBar) d.backgroundColor = token(d._tone, 0.75);
                        });
                        const { tooltip, legend } = chart.options.plugins;
                        tooltip.backgroundColor = token('--ink'); tooltip.titleColor = token('--canvas', 0.65); tooltip.bodyColor = token('--canvas');
                        legend.labels.color = token('--ink-2');
                        chart.options.scales.x.ticks.color = chart.options.scales.y.ticks.color = token('--ink-3');
                        chart.options.scales.y.grid.color = token('--line');
                        chart.update('none');
                    });
                };

                document.querySelectorAll('canvas[data-theme-chart]').forEach(build);
            })();
        </script>
    @endpush
@endonce
