<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An exception thrown by this application, grouped by class + file + line.
 */
class SystemException extends Model
{
    protected $fillable = [
        'fingerprint', 'class', 'message', 'file', 'line', 'trace', 'last_url', 'last_method',
        'last_user_id', 'occurrences', 'status', 'first_seen_at', 'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'occurrences' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function lastUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_user_id');
    }
}
