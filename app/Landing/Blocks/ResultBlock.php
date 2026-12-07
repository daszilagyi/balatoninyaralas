<?php

namespace App\Landing\Blocks;

use App\Catalog\CatalogType;
use App\Landing\Field;
use App\Models\CatalogItem;

/**
 * Eredmény a kitöltés után: a kvízválaszokból a szerver választja ki az első
 * illeszkedő eredményt (szabálymotor), és ahhoz ajánlott szállásokat mutat a
 * katalógusból. A böngésző csak megjeleníti, nem dönt.
 *
 * Szabály: az eredmény akkor illeszkedik, ha minden feltétele teljesül; egy feltétel
 * akkor, ha a kérdésre adott válasz (többválasztósnál bármelyik) szerepel a felsoroltak
 * között. A feltétel nélküli eredmény az alapeset – csak az utolsó lehet.
 */
class ResultBlock extends Block
{
    public const MAX_OUTCOMES = 12;

    public const MAX_CONDITIONS = 4;

    public const MAX_ACCOMMODATIONS = 3;

    public static function type(): string
    {
        return 'result';
    }

    public static function label(): string
    {
        return 'Eredmény (kitöltés után)';
    }

    public static function description(): string
    {
        return 'A kitöltés után megjelenő személyre szabott eredmény: a kvízválaszok alapján a szerver kiválasztja az első illeszkedő eredményt (data.outcomes sorrendjében), '
            .'és megmutatja a hozzá tartozó szöveget és az ajánlott szállásokat a katalógusból (katalógus-kulcsokkal, legfeljebb '.self::MAX_ACCOMMODATIONS.'). '
            .'Egy eredmény feltételei: [{"question": "kérdéskulcs", "answers": ["válaszkulcs", ...]}] – mind teljesüljön; egy feltétel teljesül, ha a válasz a felsoroltak egyike. '
            .'Az utolsó eredmény legyen feltétel nélküli alapeset. A szövegek nyelvenként a text.{nyelv}.outcomes alatt, ugyanabban a sorrendben. Kvíz és űrlap kell mellé.';
    }

    public static function interactive(): bool
    {
        return true;
    }

    public static function unique(): bool
    {
        return true;
    }

    public static function dataFields(): array
    {
        return [
            'outcomes' => Field::list('Eredmények', [
                'key' => Field::key('Eredmény kulcsa'),
                'conditions' => Field::list('Feltételek (mind teljesüljön)', [
                    'question' => Field::key('Kérdés kulcsa'),
                    'answers' => Field::keys('Válaszok (bármelyik)', QuizBlock::MAX_OPTIONS, required: true),
                ], maxItems: self::MAX_CONDITIONS),
                'accommodations' => Field::keys('Ajánlott szállások (katalógus-kulcsok)', self::MAX_ACCOMMODATIONS),
            ], maxItems: self::MAX_OUTCOMES, minItems: 1),
        ];
    }

    public static function textFields(): array
    {
        return [
            'eyebrow' => Field::text('Felcím', 60),
            'outcomes' => Field::list('Eredmények szövege', [
                'title' => Field::text('Cím', 120, required: true),
                'body' => Field::textarea('Szöveg', 600),
            ], maxItems: self::MAX_OUTCOMES, minItems: 1),
            'accommodations_title' => Field::text('Az ajánlott szállások címe', 90),
            'booking_label' => Field::text('Foglalás gomb felirata', 40, required: true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function outcomes(array $data): array
    {
        $outcomes = $data['outcomes'] ?? [];

        return is_array($outcomes) ? array_values(array_filter($outcomes, 'is_array')) : [];
    }

    public static function errors(array $data, array $text): array
    {
        $outcomes = self::outcomes($data);
        $errors = [];
        $seen = [];

        foreach ($outcomes as $index => $outcome) {
            $key = $outcome['key'] ?? null;
            if (is_string($key) && isset($seen[$key])) {
                $errors["data.outcomes.{$index}.key"] = "a(z) „{$key}” eredménykulcs kétszer szerepel.";
            }
            $seen[$key] = true;

            if (($outcome['conditions'] ?? []) === [] && $index !== count($outcomes) - 1) {
                $errors["data.outcomes.{$index}.conditions"] = 'feltétel nélküli eredmény (alapeset) csak az utolsó lehet, különben az utána következők sosem jelennének meg.';
            }
        }

        foreach ($text as $locale => $values) {
            $textOutcomes = is_array($values['outcomes'] ?? null) ? $values['outcomes'] : [];
            if (count($textOutcomes) > count($outcomes)) {
                $errors["text.{$locale}.outcomes"] = 'több eredmény szövege van megadva ('.count($textOutcomes).'), mint ahány eredmény a szerkezetben ('.count($outcomes).').';
            }
        }

        return $errors;
    }

    public static function crossErrors(array $data, array $blocks): array
    {
        $quiz = collect($blocks)->first(fn (mixed $block) => is_array($block) && ($block['type'] ?? null) === 'quiz');
        $steps = collect(QuizBlock::steps(is_array($quiz['data'] ?? null) ? $quiz['data'] : []))
            ->filter(fn (mixed $step) => is_array($step) && is_string($step['key'] ?? null))
            ->mapWithKeys(fn (array $step) => [$step['key'] => array_column(is_array($step['options'] ?? null) ? $step['options'] : [], 'key')]);

        $errors = [];
        if ($quiz === null || ! collect($blocks)->contains(fn (mixed $block) => is_array($block) && ($block['type'] ?? null) === 'form')) {
            $errors['data'] = 'az eredményhez kvíz és lead-űrlap is kell az oldalon (a kvíz válaszaiból számol, az űrlap küldi el).';
        }

        $accommodationKeys = [];
        foreach (self::outcomes($data) as $index => $outcome) {
            foreach (is_array($outcome['conditions'] ?? null) ? $outcome['conditions'] : [] as $position => $condition) {
                $question = is_array($condition) ? ($condition['question'] ?? null) : null;
                if (! is_string($question)) {
                    continue;
                }
                if (! $steps->has($question)) {
                    $errors["data.outcomes.{$index}.conditions.{$position}.question"] = "a(z) „{$question}” kérdés nincs a kvízben. Kvízkérdések: ".($steps->keys()->implode(', ') ?: 'nincs').'.';

                    continue;
                }
                $unknown = array_diff(is_array($condition['answers'] ?? null) ? $condition['answers'] : [], $steps[$question]);
                if ($unknown !== []) {
                    $errors["data.outcomes.{$index}.conditions.{$position}.answers"] = "a(z) „{$question}” kérdésnek nincs ilyen válasza: ".implode(', ', $unknown).'. Válaszok: '.implode(', ', $steps[$question]).'.';
                }
            }
            foreach (is_array($outcome['accommodations'] ?? null) ? $outcome['accommodations'] : [] as $key) {
                $accommodationKeys[$key][] = $index;
            }
        }

        if ($accommodationKeys !== []) {
            $existing = CatalogItem::query()->where('type', CatalogType::Accommodation)->whereIn('key', array_keys($accommodationKeys))->pluck('key')->all();
            foreach (array_diff(array_keys($accommodationKeys), $existing) as $key) {
                $index = $accommodationKeys[$key][0];
                $errors["data.outcomes.{$index}.accommodations"] = "nincs „{$key}” kulcsú szállás a katalógusban (katalogus_lista, típus: szallas).";
            }
        }

        return $errors;
    }

    public static function missing(array $data, array $text): array
    {
        $outcomes = self::outcomes($data);
        $textOutcomes = is_array($text['outcomes'] ?? null) ? $text['outcomes'] : [];
        $missing = [];

        if (count($textOutcomes) < count($outcomes)) {
            $missing['outcomes'] = 'mind a(z) '.count($outcomes).' eredmény szövege kell (most '.count($textOutcomes).').';
        }

        return $missing;
    }

    /**
     * Figyelmeztetés (nem akadályoz): az ajánlott szállások közül melyik nem jelenik meg
     * a látogatónak, mert nincs jóváhagyva vagy ki van kapcsolva. Élő oldalt nem vesz le,
     * ha egy szállást később kikapcsolnak – akkor egyszerűen nem ajánlja.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function hiddenAccommodations(array $data): array
    {
        $keys = [];
        foreach (self::outcomes($data) as $outcome) {
            foreach (is_array($outcome['accommodations'] ?? null) ? $outcome['accommodations'] : [] as $key) {
                $keys[$key] = true;
            }
        }
        if ($keys === []) {
            return [];
        }

        $usable = CatalogItem::query()->usable()->where('type', CatalogType::Accommodation)->whereIn('key', array_keys($keys))->pluck('key')->all();

        return array_values(array_diff(array_keys($keys), $usable));
    }

    /**
     * A szabálymotor: az első eredmény, amelynek minden feltétele teljesül.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string|list<string>>  $answers
     * @return array{index: int, key: string, accommodations: list<string>}|null
     */
    public static function evaluate(array $data, array $answers): ?array
    {
        foreach (self::outcomes($data) as $index => $outcome) {
            $conditions = is_array($outcome['conditions'] ?? null) ? $outcome['conditions'] : [];
            $matches = true;
            foreach ($conditions as $condition) {
                $given = $answers[$condition['question'] ?? ''] ?? [];
                $given = is_array($given) ? $given : [$given];
                if (array_intersect($given, is_array($condition['answers'] ?? null) ? $condition['answers'] : []) === []) {
                    $matches = false;
                    break;
                }
            }

            if ($matches && is_string($outcome['key'] ?? null)) {
                return [
                    'index' => $index,
                    'key' => $outcome['key'],
                    'accommodations' => array_values(is_array($outcome['accommodations'] ?? null) ? $outcome['accommodations'] : []),
                ];
            }
        }

        return null;
    }
}
