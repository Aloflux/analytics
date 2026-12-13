<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UptimeCheck extends Model
{
    public $timestamps = false;

    protected $fillable = ['site_id', 'is_up', 'status_code', 'response_ms', 'error', 'url', 'response_excerpt', 'checked_at'];

    protected function casts(): array
    {
        return [
            'is_up' => 'boolean',
            'status_code' => 'integer',
            'response_ms' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
