<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One occurrence of an issue: a JavaScript error on a tracked page, or a
 * server-side exception reported by the site's backend.
 */
class ErrorEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'error_group_id', 'site_id', 'hostname', 'pathname', 'stack', 'line', 'column',
        'handled', 'browser', 'os', 'device_type', 'visitor_hash', 'session_id', 'occurred_at',
        'release', 'breadcrumbs', 'request_method', 'environment',
    ];

    protected function casts(): array
    {
        return [
            'handled' => 'boolean',
            'line' => 'integer',
            'column' => 'integer',
            'occurred_at' => 'datetime',
            'breadcrumbs' => 'array',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ErrorGroup::class, 'error_group_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
