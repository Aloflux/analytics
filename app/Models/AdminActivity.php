<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in the super-admin audit trail. The subject's email is stored
 * as text so the entry still reads correctly after the account is deleted.
 */
class AdminActivity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['actor_id', 'subject_id', 'subject_email', 'action', 'description', 'ip'];

    public static function record(User $actor, User $subject, string $action, string $description): self
    {
        return static::create([
            'actor_id' => $actor->id,
            'subject_id' => $subject->id,
            'subject_email' => $subject->email,
            'action' => $action,
            'description' => $description,
            'ip' => request()?->ip(),
        ]);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_id');
    }
}
