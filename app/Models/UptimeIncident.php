<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A period of downtime: opened by the first failed check, closed by the
 * next successful one.
 */
class UptimeIncident extends Model
{
    public $timestamps = false;

    protected $fillable = ['site_id', 'cause', 'status_code', 'response_excerpt', 'started_at', 'resolved_at'];

    protected function casts(): array
    {
        return [
            'status_code' => 'integer',
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function durationSeconds(): int
    {
        return (int) $this->started_at->diffInSeconds($this->resolved_at ?? Carbon::now(), true);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
