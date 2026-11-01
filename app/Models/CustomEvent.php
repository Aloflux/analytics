<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named action sent from the page with analytics.track('Signup'), or by
 * clicking an element carrying data-analytics-event="Signup".
 */
class CustomEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'site_id', 'hostname', 'name', 'pathname', 'props',
        'visitor_hash', 'session_id', 'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'props' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
