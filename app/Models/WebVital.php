<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One real-user page speed measurement (LCP, INP, CLS, FCP or TTFB) for
 * one page load, sent by tracker.js.
 */
class WebVital extends Model
{
    public $timestamps = false;

    public const GOOD = 'good';
    public const NEEDS_IMPROVEMENT = 'needs-improvement';
    public const POOR = 'poor';

    /**
     * Google's thresholds: at or below "good" is good, above "poor" is poor.
     * "core" marks the three Core Web Vitals.
     */
    public const METRICS = [
        'LCP' => ['label' => 'Largest Contentful Paint', 'good' => 2500, 'poor' => 4000, 'unit' => 'ms', 'core' => true,
            'help' => 'How long until the main content is visible.'],
        'INP' => ['label' => 'Interaction to Next Paint', 'good' => 200, 'poor' => 500, 'unit' => 'ms', 'core' => true,
            'help' => 'How quickly the page responds to clicks, taps and keys.'],
        'CLS' => ['label' => 'Cumulative Layout Shift', 'good' => 0.1, 'poor' => 0.25, 'unit' => '', 'core' => true,
            'help' => 'How much the layout jumps around while loading.'],
        'FCP' => ['label' => 'First Contentful Paint', 'good' => 1800, 'poor' => 3000, 'unit' => 'ms', 'core' => false,
            'help' => 'How long until anything appears.'],
        'TTFB' => ['label' => 'Time to First Byte', 'good' => 800, 'poor' => 1800, 'unit' => 'ms', 'core' => false,
            'help' => 'How long the server takes to start responding.'],
    ];

    /** Values above these are measurement glitches, not real page loads. */
    public const MAX_VALUES = ['LCP' => 120_000, 'INP' => 60_000, 'CLS' => 100, 'FCP' => 120_000, 'TTFB' => 120_000];

    protected $fillable = ['site_id', 'pathname', 'metric', 'value', 'rating', 'device_type', 'release', 'occurred_at'];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'occurred_at' => 'datetime',
        ];
    }

    public static function rate(string $metric, float $value): string
    {
        $meta = self::METRICS[$metric];

        return match (true) {
            $value <= $meta['good'] => self::GOOD,
            $value <= $meta['poor'] => self::NEEDS_IMPROVEMENT,
            default => self::POOR,
        };
    }

    public static function format(string $metric, ?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        if ($metric === 'CLS') {
            return number_format($value, 2);
        }

        return $value >= 1000 ? number_format($value / 1000, 2).' s' : number_format($value).' ms';
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
