<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Enums\RevisionEvent;
use App\Support\Actor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Archiválás: az oldal minden nyelven 404 lesz, a statikus fájlok törlődnek.
 * A slugok és a munkapéldány megmaradnak, újrapublikálással visszahozható.
 * (Az MCP-n keresztül ez az egyetlen „törlés”.)
 */
class ArchiveContent
{
    public function __construct(private BuildStaticPages $static) {}

    /**
     * @template T of Model&Publishable
     *
     * @param  T  $content
     * @return T
     */
    public function handle(Model&Publishable $content, Actor $actor): Model
    {
        DB::transaction(function () use ($content, $actor) {
            $content->status = ContentStatus::Archived;
            $content->save();

            RecordRevision::for($content, RevisionEvent::Archived, $content->liveData(), $actor);
        });

        $this->static->content($content);

        return $content;
    }
}
