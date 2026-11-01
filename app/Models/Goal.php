<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A conversion the owner cares about: either a custom event by name
 * (type "event") or reaching a page (type "page", path may use * as a
 * wildcard, e.g. /thank-you or /docs/*).
 */
class Goal extends Model
{
    public const TYPE_EVENT = 'event';
    public const TYPE_PAGE = 'page';

    protected $fillable = ['name', 'type', 'match'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * SQL LIKE pattern for a page goal: "*" becomes "%", and literal
     * "%", "_" and "\" are escaped (used with ESCAPE '\').
     */
    public function likePattern(): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->match);

        return str_replace('*', '%', $escaped);
    }
}
