<?php

namespace App\Actions;

use App\Enums\RevisionEvent;
use App\Models\CatalogItem;
use App\Models\Revision;
use App\Support\Actor;
use Illuminate\Support\Facades\DB;

/**
 * Egy katalógustétel korábbi változatának visszaállítása (azonnal érvényes,
 * mert a katalógusnak nincs munkapéldánya). A jóváhagyás állapota is a régi lesz.
 */
class RestoreCatalogItem
{
    public function handle(Revision $revision, Actor $actor): CatalogItem
    {
        /** @var CatalogItem $item */
        $item = $revision->revisionable;
        $snapshot = $revision->data;

        return DB::transaction(function () use ($item, $snapshot, $revision, $actor) {
            $item->data = $snapshot['data'] ?? [];
            $item->text = $snapshot['text'] ?? [];
            $item->active = (bool) ($snapshot['active'] ?? true);
            $item->source = $snapshot['source'] ?? null;
            $item->checked_at = $snapshot['checked_at'] ?? null;
            if (! ($snapshot['verified'] ?? false)) {
                $item->verified_at = null;
                $item->verified_by = null;
            } elseif ($item->verified_at === null) {
                $item->verified_at = now();
                $item->verified_by = $actor->user?->getKey();
            }
            $item->save();

            $item->revisions()->create([
                'data' => $item->snapshot() + ['restored_from' => $revision->getKey()],
                'event' => RevisionEvent::Restored,
                'actor_type' => $actor->type,
                'actor_id' => $actor->user?->getKey(),
            ]);

            return $item;
        });
    }
}
