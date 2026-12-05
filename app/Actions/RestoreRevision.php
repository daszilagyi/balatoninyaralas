<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\RevisionEvent;
use App\Models\Revision;
use App\Support\Actor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Egy korábbi verzió visszatöltése a munkapéldányba. Az élő oldal nem változik,
 * amíg nem publikálják.
 */
class RestoreRevision
{
    public function handle(Revision $revision, Actor $actor): Model
    {
        /** @var Model&Publishable $content */
        $content = $revision->revisionable;

        return DB::transaction(function () use ($content, $revision, $actor) {
            $data = $content::normalizeData(Arr::only($revision->data, [
                ...$content::translatableFields(),
                ...$content::plainFields(),
            ]));

            $content->draft = $data;
            $content->save();

            RecordRevision::for($content, RevisionEvent::Restored, $data + ['restored_from' => $revision->getKey()], $actor);

            return $content;
        });
    }
}
