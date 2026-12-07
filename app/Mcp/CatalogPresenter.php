<?php

namespace App\Mcp;

use App\Models\CatalogItem;
use App\Support\Site;

/**
 * Katalógustételek leírása Claude-nak (röviden vagy teljes adattal).
 */
class CatalogPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(CatalogItem $item): array
    {
        $missing = [];
        foreach (Site::locales() as $locale) {
            if (($messages = $item->missing($locale)) !== []) {
                $missing[$locale] = array_values($messages);
            }
        }

        return [
            'kulcs' => $item->key,
            'tipus' => $item->type->value,
            'nev' => $item->name(),
            'aktiv' => $item->active,
            'jovahagyva' => $item->verified_at !== null,
            'teljes_nyelvek' => $item->completeLocales(),
            'hianyzik' => $missing ?: null,
            'ellenorizve' => $item->checked_at?->toDateString(),
            'modositva' => $item->updated_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function full(CatalogItem $item): array
    {
        return [
            ...self::summary($item),
            'data' => $item->data,
            'text' => $item->text,
            'forras' => $item->source,
        ];
    }
}
