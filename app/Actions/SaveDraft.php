<?php

namespace App\Actions;

use App\Contracts\Publishable;
use App\Enums\RevisionEvent;
use App\Support\Actor;
use App\Support\ContentRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Tartalom mentése a munkapéldányba (draft). Az élő oldal nem változik.
 * Ezt hívja az admin „Mentés” gombja és az MCP tartalom_mentes / forditas_mentes eszköze.
 */
class SaveDraft
{
    public function __construct(private ContentRules $rules) {}

    /**
     * @template T of Model&Publishable
     *
     * @param  T  $content  Új (még nem mentett) vagy meglévő tartalom.
     * @param  array<string, mixed>  $input  Teljes vagy részleges munkapéldány; a megadott nyelvek/mezők felülírják a meglévőt.
     * @return T
     */
    public function handle(Model&Publishable $content, array $input, Actor $actor): Model
    {
        $data = $this->rules->prepare($content, $this->merge($content, $input));

        $this->rules->validateDraft($content, $data);

        return DB::transaction(function () use ($content, $data, $actor) {
            $content->draft = $data;
            $content->save();

            RecordRevision::for($content, RevisionEvent::Saved, $data, $actor);

            return $content;
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function merge(Model&Publishable $content, array $input): array
    {
        $data = $content->exists ? $content->workingCopy() : $content::normalizeData([]);

        foreach ($content::translatableFields() as $field) {
            if (! is_array($input[$field] ?? null)) {
                continue;
            }
            foreach ($input[$field] as $locale => $value) {
                if (array_key_exists($locale, $data[$field])) {
                    $data[$field][$locale] = $value;
                }
            }
        }

        foreach ($content::plainFields() as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = $input[$field];
            }
        }

        return $data;
    }
}
