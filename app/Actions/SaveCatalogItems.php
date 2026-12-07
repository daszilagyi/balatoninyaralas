<?php

namespace App\Actions;

use App\Catalog\CatalogType;
use App\Enums\RevisionEvent;
use App\Landing\LandingSchema;
use App\Models\CatalogItem;
use App\Support\Actor;
use App\Support\Site;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Katalógustételek létrehozása / módosítása kulcs alapján, egyszerre többé is
 * (mind vagy egyik sem). Módosításnál csak a megadott részek változnak.
 * A $verified dönt arról, hogy a tétel jóváhagyott-e (a látogató elé kerülhet).
 */
class SaveCatalogItems
{
    public const MAX_ITEMS = 30;

    /**
     * @param  list<array<string, mixed>>  $items  {kulcs, tipus?, data?, text?, aktiv?, forras?, ellenorizve?}
     * @return list<CatalogItem>
     */
    public function handle(array $items, bool $verified, Actor $actor): array
    {
        if ($items === [] || ! array_is_list($items)) {
            throw ValidationException::withMessages(['tetelek' => 'Adj meg legalább egy tételt (lista).']);
        }
        if (count($items) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['tetelek' => 'Egyszerre legfeljebb '.self::MAX_ITEMS.' tétel menthető; a többit küldd a következő hívásban.']);
        }

        $errors = [];
        $prepared = [];
        $seen = [];

        foreach ($items as $index => $item) {
            $prefix = "tetelek.{$index}";
            if (! is_array($item)) {
                $errors[$prefix] = ($index + 1).'. tétel: név–érték párokat kell megadni.';

                continue;
            }

            [$model, $itemErrors] = $this->prepare($item, $prefix, $index);
            if ($model !== null && isset($seen[$model->key])) {
                $itemErrors["{$prefix}.kulcs"] = ($index + 1).". tétel: a(z) „{$model->key}” kulcs kétszer szerepel.";
            }
            $errors += $itemErrors;
            if ($model !== null) {
                $seen[$model->key] = true;
                $prepared[] = $model;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($prepared, $verified, $actor) {
            foreach ($prepared as $model) {
                $model->verified_at = $verified ? now() : null;
                $model->verified_by = $verified ? $actor->user?->getKey() : null;
                $model->save();

                $model->revisions()->create([
                    'data' => $model->snapshot(),
                    'event' => RevisionEvent::Saved,
                    'actor_type' => $actor->type,
                    'actor_id' => $actor->user?->getKey(),
                ]);
            }

            return $prepared;
        });
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{0: ?CatalogItem, 1: array<string, string>}
     */
    private function prepare(array $item, string $prefix, int $index): array
    {
        $errors = [];
        $known = ['kulcs', 'tipus', 'data', 'text', 'aktiv', 'forras', 'ellenorizve'];
        foreach (array_diff(array_keys($item), $known) as $unknown) {
            $errors["{$prefix}.{$unknown}"] = ($index + 1).". tétel: ismeretlen rész „{$unknown}” (lehetséges: ".implode(', ', $known).').';
        }

        $key = $item['kulcs'] ?? null;
        if (! is_string($key) || ! preg_match('/^[a-z][a-z0-9_]{1,59}$/', $key)) {
            $errors["{$prefix}.kulcs"] = ($index + 1).'. tétel: a kulcs rövid gépi azonosító legyen (kisbetű, szám, aláhúzás, pl. „beachview” vagy „tihanyi_apatsag”).';

            return [null, $errors];
        }

        $where = ($index + 1).". tétel („{$key}”)";
        $model = CatalogItem::query()->where('key', $key)->first() ?? new CatalogItem(['key' => $key, 'data' => [], 'text' => [], 'active' => true]);

        $type = $item['tipus'] ?? null;
        if ($type !== null) {
            $type = is_string($type) ? CatalogType::tryFrom($type) : null;
            if ($type === null) {
                $errors["{$prefix}.tipus"] = "{$where}: a típus ".implode(' vagy ', array_map(fn (CatalogType $t) => $t->value, CatalogType::cases())).' lehet.';

                return [null, $errors];
            }
            if ($model->exists && $model->type !== $type) {
                $errors["{$prefix}.tipus"] = "{$where}: ez a kulcs már egy másik típusú tételé ({$model->type->getLabel()}); válassz másik kulcsot.";

                return [null, $errors];
            }
            $model->type = $type;
        } elseif (! $model->exists) {
            $errors["{$prefix}.tipus"] = "{$where}: új tételnél meg kell adni a típust (szallas vagy program).";

            return [null, $errors];
        }

        $type = $model->type;

        if (array_key_exists('data', $item)) {
            if (! is_array($item['data']) || ($item['data'] !== [] && array_is_list($item['data']))) {
                $errors["{$prefix}.data"] = "{$where}: az adatokat név–érték párokként kell megadni.";
            } else {
                $data = array_filter(array_replace($model->data ?? [], $item['data']), fn ($value) => $value !== null);
                $errors += LandingSchema::validateFields($type->dataFields(), $data, "{$prefix}.data", "{$where}, adatok");
                $model->data = LandingSchema::cleanValues($type->dataFields(), $data);
            }
        }

        if (array_key_exists('text', $item)) {
            if (! is_array($item['text'])) {
                $errors["{$prefix}.text"] = "{$where}: a szövegeket nyelvenként kell megadni: {\"hu\": {...}}.";
            } else {
                $text = $model->text ?? [];
                foreach ($item['text'] as $locale => $values) {
                    if (! is_string($locale) || ! Site::isLocale($locale)) {
                        $errors["{$prefix}.text.{$locale}"] = "{$where}: ismeretlen nyelv „{$locale}” (lehetséges: ".implode(', ', Site::locales()).').';

                        continue;
                    }
                    if ($values === null) {
                        unset($text[$locale]);

                        continue;
                    }
                    $merged = is_array($values)
                        ? array_filter(array_replace($text[$locale] ?? [], $values), fn ($value) => $value !== null)
                        : $values;
                    $errors += LandingSchema::validateFields($type->textFields(), $merged, "{$prefix}.text.{$locale}", "{$where}, ".Site::localeName($locale).' szöveg');
                    if (is_array($merged)) {
                        $text[$locale] = LandingSchema::cleanValues($type->textFields(), $merged);
                    }
                }
                $model->text = $text;
            }
        }

        if (array_key_exists('aktiv', $item)) {
            is_bool($item['aktiv'])
                ? $model->active = $item['aktiv']
                : $errors["{$prefix}.aktiv"] = "{$where}: az „aktiv” igen (true) vagy nem (false) lehet.";
        }

        if (array_key_exists('forras', $item)) {
            $source = $item['forras'];
            if ($source !== null && (! is_string($source) || mb_strlen($source) > 500 || $source !== strip_tags($source))) {
                $errors["{$prefix}.forras"] = "{$where}: a forrás legfeljebb 500 karakteres sima szöveg vagy link lehet.";
            } else {
                $model->source = $source === null ? null : trim($source);
            }
        }

        if (array_key_exists('ellenorizve', $item)) {
            $date = $item['ellenorizve'];
            $parsed = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? Carbon::createFromFormat('!Y-m-d', $date) : false;
            if ($date !== null && ($parsed === false || $parsed->isFuture())) {
                $errors["{$prefix}.ellenorizve"] = "{$where}: az ellenőrzés dátuma ÉÉÉÉ-HH-NN alakú, nem jövőbeli dátum legyen.";
            } else {
                $model->checked_at = $date === null ? null : $parsed;
            }
        }

        if (! $model->exists && ! array_key_exists('text', $item)) {
            $errors["{$prefix}.text"] = "{$where}: új tételnél legalább a magyar szöveg (név, leírás) kell.";
        }

        return [$model, $errors];
    }
}
