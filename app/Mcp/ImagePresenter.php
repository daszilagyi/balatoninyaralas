<?php

namespace App\Mcp;

use App\Landing\LandingSchema;
use App\Models\Image;
use App\Models\Landing;
use App\Support\Site;
use Illuminate\Support\Collection;

/**
 * A médiatár képeinek leírása Claude-nak: azonosító, megnevezés, képleírások,
 * méret, kis előnézet és hogy mely landingek használják.
 */
class ImagePresenter
{
    /**
     * @param  Collection<int, Landing>|null  $landings
     * @return array<string, mixed>
     */
    public static function present(Image $image, ?Collection $landings = null): array
    {
        $landings ??= Landing::query()->get();
        $usedBy = $landings->filter(fn (Landing $landing) => in_array($image->id, [
            ...LandingSchema::imageIds($landing->blocks ?? []),
            ...LandingSchema::imageIds($landing->workingCopy()['blocks'] ?? []),
        ], true));

        return [
            'kep_id' => $image->id,
            'megnevezes' => $image->title,
            'kepleiras' => $image->alt ?? [],
            'hianyzo_kepleiras' => array_values(array_filter(Site::locales(), fn (string $locale) => $image->altText($locale) === null)),
            'meret' => $image->width && $image->height
                ? "{$image->width}×{$image->height} px".($image->width >= $image->height ? ' (fekvő)' : ' (álló)')
                : 'feldolgozás alatt',
            'elonezet' => $image->thumbUrl(),
            'hasznalja' => $usedBy->map(fn (Landing $landing) => $landing->adminTitle())->values()->all(),
            'feltoltve' => $image->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
        ];
    }
}
