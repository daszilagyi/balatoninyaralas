<?php

namespace App\Landing;

use App\Catalog\CatalogType;
use App\Landing\Blocks\ResultBlock;
use App\Models\CatalogItem;
use App\Models\Image;

/**
 * A kitöltés eredménye a látogatónak: a kiválasztott eredmény szövege és az ajánlott,
 * jóváhagyott szállások az adott nyelven. Csak sima adat (szöveg, ellenőrzött URL);
 * a böngésző szövegként jeleníti meg, HTML-t nem kap.
 */
final class ResultPayload
{
    /**
     * @param  array<string, mixed>  $block  A result blokk (data + text).
     * @param  array{index: int, key: string, accommodations: list<string>}  $outcome
     * @return array<string, mixed>
     */
    public static function build(array $block, array $outcome, string $locale): array
    {
        $text = is_array($block['text'][$locale] ?? null) ? $block['text'][$locale] : [];
        $outcomeText = is_array($text['outcomes'][$outcome['index']] ?? null) ? $text['outcomes'][$outcome['index']] : [];

        return [
            'key' => $outcome['key'],
            'eyebrow' => $text['eyebrow'] ?? null,
            'title' => $outcomeText['title'] ?? '',
            'body' => $outcomeText['body'] ?? null,
            'accommodations_title' => $text['accommodations_title'] ?? null,
            'booking_label' => $text['booking_label'] ?? '',
            'accommodations' => self::accommodations($outcome['accommodations'], $locale),
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private static function accommodations(array $keys, string $locale): array
    {
        if ($keys === []) {
            return [];
        }

        $items = CatalogItem::query()->usable()->where('type', CatalogType::Accommodation)->whereIn('key', $keys)->get()->keyBy('key');
        $imageIds = $items->map(fn (CatalogItem $item) => $item->data['images'][0]['image'] ?? null)->filter()->values()->all();
        $images = Image::lookup($imageIds);

        $result = [];
        foreach ($keys as $key) {
            $item = $items->get($key);
            if ($item === null || $item->missing($locale) !== []) {
                continue;
            }

            $text = $item->text[$locale];
            $data = $item->data;
            $image = $images->get($data['images'][0]['image'] ?? 0);
            $sources = $image?->sources();
            $min = $data['capacity_min'] ?? null;
            $max = $data['capacity_max'] ?? null;

            $result[] = [
                'key' => $item->key,
                'name' => $text['name'],
                'summary' => $text['summary'] ?? null,
                'capacity' => $max ? __(':count fő', ['count' => $min && $min !== $max ? "{$min}–{$max}" : (string) $max], $locale) : null,
                'price_info' => $text['price_info'] ?? null,
                'discounts' => $text['discounts'] ?? null,
                'booking_url' => is_string($data['booking_url'] ?? null) && str_starts_with($data['booking_url'], 'https://') ? $data['booking_url'] : null,
                'image' => $sources && $image->altText($locale) ? [...$sources, 'alt' => $image->altText($locale)] : null,
            ];
        }

        return $result;
    }

    /**
     * Az oldal result blokkja (ha van) és a kiértékelt eredmény.
     *
     * @param  array<string, mixed>  $landingData
     * @param  array<string, string|list<string>>  $answers
     * @return array{block: array<string, mixed>, outcome: array{index: int, key: string, accommodations: list<string>}}|null
     */
    public static function evaluate(array $landingData, array $answers): ?array
    {
        $block = collect($landingData['blocks'] ?? [])->first(fn (mixed $block) => is_array($block) && ($block['type'] ?? null) === 'result');
        if ($block === null) {
            return null;
        }

        $outcome = ResultBlock::evaluate(is_array($block['data'] ?? null) ? $block['data'] : [], $answers);

        return $outcome === null ? null : ['block' => $block, 'outcome' => $outcome];
    }
}
