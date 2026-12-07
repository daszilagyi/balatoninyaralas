<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

/**
 * Lead-űrlap: kapcsolattartási mezők az engedélylistából, kötelező adatkezelési
 * hozzájárulás, opcionális marketing-hozzájárulás és visszahívás-kérés.
 * Ha az oldalon kvíz is van, az űrlap küldi el a válaszokat.
 *
 * A mezők feliratai és a hozzájárulás szövege a platform felületi szövegei
 * (lang/<nyelv>.json), nem landingenként írandók.
 */
class FormBlock extends Block
{
    /** Az űrlapon kérhető adatok (a sorrend a megjelenítési sorrend alapja). */
    public const FIELDS = ['first_name', 'email', 'phone', 'party_size', 'arrival_date', 'message'];

    public static function type(): string
    {
        return 'form';
    }

    public static function label(): string
    {
        return 'Lead-űrlap';
    }

    public static function description(): string
    {
        return 'Kapcsolatfelvételi űrlap. Kérhető adatok: '.implode(', ', self::FIELDS).' (az e-mail mindig kell és mindig kötelező). '
            .'Az adatkezelési hozzájárulás mindig rajta van; a marketing-hozzájárulás és a visszahívás-kérés bekapcsolható. '
            .'Beküldés után a sikerüzenet jelenik meg.';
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
            'fields' => Field::list('Kért adatok', [
                'name' => Field::choice('Adat', self::FIELDS),
                'required' => Field::toggle('Kötelező'),
            ], maxItems: count(self::FIELDS), minItems: 1),
            'callback' => Field::toggle('Visszahívás kérhető'),
            'marketing' => Field::toggle('Marketing-hozzájárulás kérése', default: true),
        ];
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'intro' => Field::textarea('Bevezető', 300),
            'submit_label' => Field::text('Küldés gomb felirata', 40, required: true),
            'success_title' => Field::text('Sikerüzenet címe', 90, required: true),
            'success_body' => Field::textarea('Sikerüzenet szövege', 500),
            'email_body' => Field::textarea('Köszönő e-mail szövege (ha üres, a sikerüzenet szövege)', 1000),
        ];
    }

    public static function errors(array $data, array $text): array
    {
        $fields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
        $names = array_map(fn ($field) => is_array($field) ? ($field['name'] ?? null) : null, $fields);
        $errors = [];

        foreach (array_diff_assoc($names, array_unique($names)) as $position => $name) {
            $errors["data.fields.{$position}.name"] = "a(z) „{$name}” adat kétszer szerepel.";
        }

        if ($fields !== [] && ! in_array('email', $names, true)) {
            $errors['data.fields'] = 'az e-mail-cím mezőnek mindig szerepelnie kell (erre megy a válasz).';
        }

        return $errors;
    }

    /**
     * A megjelenítendő mezők: név => kötelező-e (az e-mail mindig kötelező).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, bool>
     */
    public static function fields(array $data): array
    {
        $fields = [];
        foreach (is_array($data['fields'] ?? null) ? $data['fields'] : [] as $field) {
            $name = $field['name'] ?? null;
            if (in_array($name, self::FIELDS, true)) {
                $fields[$name] = $name === 'email' || ($field['required'] ?? false) === true;
            }
        }

        return $fields;
    }
}
