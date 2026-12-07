<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

/**
 * Kvíz: lépésenként egy kérdés, kártyás válaszlehetőségekkel.
 *
 * A szerkezet (kérdés- és válaszkulcsok, többválasztós-e) a `data`-ban van, nyelvtől
 * függetlenül – ezekkel a kulcsokkal tárolódnak a válaszok. A szövegek nyelvenként,
 * ugyanabban a sorrendben a `text.{nyelv}.steps` alatt.
 */
class QuizBlock extends Block
{
    public const MAX_STEPS = 12;

    public const MAX_OPTIONS = 8;

    public static function type(): string
    {
        return 'quiz';
    }

    public static function label(): string
    {
        return 'Kvíz';
    }

    public static function description(): string
    {
        return 'Lépésenkénti kérdések kártyás válaszokkal, folyamatjelzővel. A válaszokat az oldal űrlapja küldi el (ezért kell mellé egy „form” blokk). '
            .'A kérdések és válaszok kulcsai a data.steps alatt, a szövegek nyelvenként a text.{nyelv}.steps alatt, ugyanabban a sorrendben.';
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
            'steps' => Field::list('Kérdések szerkezete', [
                'key' => Field::key('Kérdés kulcsa'),
                'multi' => Field::toggle('Több válasz is jelölhető'),
                'max' => Field::number('Legfeljebb ennyi jelölhető', 2, self::MAX_OPTIONS),
                'options' => Field::list('Válaszlehetőségek', [
                    'key' => Field::key('Válasz kulcsa'),
                ], maxItems: self::MAX_OPTIONS, minItems: 2),
            ], maxItems: self::MAX_STEPS, minItems: 1),
        ];
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'intro' => Field::textarea('Bevezető', 300),
            'steps' => Field::list('Kérdések', [
                'question' => Field::text('Kérdés', 160, required: true),
                'help' => Field::textarea('Segítség a kérdéshez', 240),
                'options' => Field::list('Válaszok', [
                    'label' => Field::text('Válasz', 80, required: true),
                    'sub' => Field::text('Kiegészítés', 120),
                ], maxItems: self::MAX_OPTIONS, minItems: 2),
            ], maxItems: self::MAX_STEPS, minItems: 1),
        ];
    }

    public static function errors(array $data, array $text): array
    {
        $steps = self::steps($data);
        $errors = [];

        $seen = [];
        foreach ($steps as $index => $step) {
            $key = $step['key'] ?? null;
            if (is_string($key) && isset($seen[$key])) {
                $errors["data.steps.{$index}.key"] = 'a(z) „'.$key.'” kérdéskulcs kétszer szerepel; minden kérdésnek egyedi kulcs kell.';
            }
            $seen[$key] = true;

            $options = is_array($step['options'] ?? null) ? $step['options'] : [];
            $optionKeys = array_map(fn ($option) => is_array($option) ? ($option['key'] ?? null) : null, $options);
            foreach (array_diff_assoc($optionKeys, array_unique($optionKeys)) as $position => $optionKey) {
                $errors["data.steps.{$index}.options.{$position}.key"] = 'a(z) „'.$optionKey.'” válaszkulcs kétszer szerepel ennél a kérdésnél.';
            }

            if (is_int($step['max'] ?? null) && ($step['multi'] ?? false) !== true) {
                $errors["data.steps.{$index}.max"] = 'a „legfeljebb ennyi jelölhető” csak többválasztós kérdésnél adható meg.';
            }
        }

        foreach ($text as $locale => $values) {
            $textSteps = is_array($values['steps'] ?? null) ? $values['steps'] : [];
            if (count($textSteps) > count($steps)) {
                $errors["text.{$locale}.steps"] = 'több kérdés szövege van megadva ('.count($textSteps).'), mint ahány kérdés a szerkezetben ('.count($steps).').';

                continue;
            }

            foreach ($textSteps as $index => $textStep) {
                $textOptions = is_array($textStep['options'] ?? null) ? $textStep['options'] : [];
                $options = is_array($steps[$index]['options'] ?? null) ? $steps[$index]['options'] : [];
                if (count($textOptions) > count($options)) {
                    $errors["text.{$locale}.steps.{$index}.options"] = 'több válasz szövege van megadva ('.count($textOptions).'), mint ahány válaszlehetőség a szerkezetben ('.count($options).').';
                }
            }
        }

        return $errors;
    }

    public static function missing(array $data, array $text): array
    {
        $steps = self::steps($data);
        $textSteps = is_array($text['steps'] ?? null) ? $text['steps'] : [];
        $missing = [];

        if (count($textSteps) < count($steps)) {
            $missing['steps'] = 'mind a(z) '.count($steps).' kérdés szövege kell (most '.count($textSteps).').';
        }

        foreach ($steps as $index => $step) {
            $options = is_array($step['options'] ?? null) ? $step['options'] : [];
            $textOptions = $textSteps[$index]['options'] ?? null;
            if (isset($textSteps[$index]) && count(is_array($textOptions) ? $textOptions : []) < count($options)) {
                $missing["steps.{$index}.options"] = 'a(z) '.($index + 1).'. kérdés mind a(z) '.count($options).' válaszának szövege kell.';
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function steps(array $data): array
    {
        $steps = $data['steps'] ?? [];

        return is_array($steps) && array_is_list($steps)
            ? array_values(array_filter($steps, 'is_array'))
            : [];
    }
}
