<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Enums\RevisionEvent;
use App\Models\Page;
use App\Support\Actor;
use App\Support\ContentRules;
use App\Support\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Munkapéldány élesítése: draft → élő oszlopok, url_slugs frissítése,
 * statikus HTML azonnali újragenerálása. Minden teljes nyelv egyszerre élesedik;
 * a nem teljes nyelveken az oldal 404 marad. Magyar változat nélkül nem publikálható.
 */
class PublishContent
{
    public function __construct(
        private ContentRules $rules,
        private BuildStaticPages $static,
    ) {}

    /**
     * @template T of Model&Publishable
     *
     * @param  T  $content
     * @return T
     */
    public function handle(Model&Publishable $content, Actor $actor): Model
    {
        $data = $this->rules->prepare($content, $content->workingCopy());
        $this->rules->validatePublish($content, $data);

        $affected = DB::transaction(function () use ($content, $data, $actor) {
            $affected = [];

            // Egyszerre egy főoldal lehet: a korábbi elveszíti a jelölést.
            if ($content instanceof Page && $data['is_home']) {
                $affected = Page::query()->whereKeyNot($content->getKey())->where('is_home', true)->get()->all();
                foreach ($affected as $previous) {
                    $previous->is_home = false;
                    $previous->save();
                }
            }

            $content->applyLiveData($data);
            $content->status = ContentStatus::Published;
            $content->published_at ??= now();
            $content->draft = null;
            $content->save();

            $this->syncSlugs($content, $data);

            $content->unsetRelation('slugs');
            RecordRevision::for($content, RevisionEvent::Published, $content->liveData(), $actor);

            return $affected;
        });

        // Az érintett tartalom saját oldalai azonnal (szinkron) újragenerálódnak.
        $this->static->content($content);
        foreach ($affected as $previous) {
            $this->static->content($previous->fresh());
        }

        return $content;
    }

    /**
     * Teljes nyelvekre az aktuális út beállítása; a régi utak megmaradnak
     * is_current = false-szal, és 301-gyel átirányítanak.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncSlugs(Model&Publishable $content, array $data): void
    {
        foreach (Site::locales() as $locale) {
            if (! $content::isComplete($data, $locale)) {
                continue;
            }

            $path = $content::urlPathFor($data, $locale);
            if ($path === null || $path === '') {
                continue; // főoldal: a nyelv gyökerén él, nincs slug-sor
            }

            $content->slugs()
                ->where('locale', $locale)
                ->where('path', '!=', $path)
                ->update(['is_current' => false]);

            $content->slugs()->updateOrCreate(
                ['locale' => $locale, 'path' => $path],
                ['is_current' => true],
            );
        }
    }
}
