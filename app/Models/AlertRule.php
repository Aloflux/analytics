<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "Alert me when <metric> over the last <window> is above/below <threshold>."
 */
class AlertRule extends Model
{
    public const OK = 'ok';
    public const FIRING = 'firing';
    public const NO_DATA = 'no_data';

    public const METRICS = [
        'visitors' => ['label' => 'Visitors', 'unit' => ''],
        'pageviews' => ['label' => 'Pageviews', 'unit' => ''],
        'errors' => ['label' => 'JavaScript errors', 'unit' => ''],
        'response_time' => ['label' => 'Avg. response time', 'unit' => ' ms'],
        'failed_checks' => ['label' => 'Failed uptime checks', 'unit' => ''],
    ];

    public const WINDOWS = [5 => '5 minutes', 15 => '15 minutes', 60 => '1 hour', 360 => '6 hours', 1440 => '24 hours'];

    protected $fillable = ['name', 'metric', 'operator', 'threshold', 'window_minutes', 'enabled'];

    protected function casts(): array
    {
        return [
            'threshold' => 'float',
            'last_value' => 'float',
            'enabled' => 'boolean',
            'window_minutes' => 'integer',
            'last_evaluated_at' => 'datetime',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function breached(float $value): bool
    {
        return $this->operator === 'below' ? $value < $this->threshold : $value > $this->threshold;
    }

    public function format(?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        $number = fmod($value, 1.0) === 0.0 ? number_format($value) : number_format($value, 1);

        return $number.self::METRICS[$this->metric]['unit'];
    }

    public function condition(): string
    {
        return sprintf(
            '%s %s %s over %s',
            self::METRICS[$this->metric]['label'],
            $this->operator === 'below' ? 'below' : 'above',
            $this->format($this->threshold),
            self::WINDOWS[$this->window_minutes] ?? $this->window_minutes.' minutes',
        );
    }
}
