<?php

namespace App\Models;

use App\Enums\ActorType;
use App\Enums\RevisionEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property array<string, mixed> $data
 * @property RevisionEvent $event
 * @property ActorType $actor_type
 */
class Revision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['data', 'event', 'actor_type', 'actor_id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'event' => RevisionEvent::class,
            'actor_type' => ActorType::class,
            'created_at' => 'datetime',
        ];
    }

    public function revisionable(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
