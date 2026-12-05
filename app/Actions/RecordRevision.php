<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\RevisionEvent;
use App\Models\Revision;
use App\Support\Actor;
use Illuminate\Database\Eloquent\Model;

/**
 * Verzió-pillanatkép rögzítése (a többi Action hívja, kívülről nem kell).
 */
class RecordRevision
{
    /** @param  array<string, mixed>  $data */
    public static function for(Model&Publishable $content, RevisionEvent $event, array $data, Actor $actor): Revision
    {
        return $content->revisions()->create([
            'data' => $data,
            'event' => $event,
            'actor_type' => $actor->type,
            'actor_id' => $actor->user?->getKey(),
        ]);
    }
}
