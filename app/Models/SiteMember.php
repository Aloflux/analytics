<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone other than the owner with access to a site.
 *
 * Viewers see every report. Editors can also resolve issues, manage
 * goals, alert rules and notification channels, change settings, and get
 * alert emails. Only the owner can add or remove people and delete the site.
 */
class SiteMember extends Model
{
    public const VIEWER = 'viewer';
    public const EDITOR = 'editor';

    public const ROLES = [
        self::VIEWER => 'Viewer',
        self::EDITOR => 'Editor',
    ];

    protected $fillable = ['user_id', 'role', 'added_by'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
