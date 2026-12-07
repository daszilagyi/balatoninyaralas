<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class HeroBlock extends Block
{
    public static function type(): string
    {
        return 'hero';
    }

    public static function label(): string
    {
        return 'Nyitókép';
    }

    public static function description(): string
    {
        return 'Az oldal teteje: fő ígéret (cím), alcím és egy gomb, amely a kvízhez, az űrlaphoz vagy a foglaláshoz visz. Opcionális kép a médiatárból (mobilon a cím alatt, nagy képernyőn mellette). Landingenként egy, az első helyen.';
    }

    public static function textFields(): array
    {
        return [
            'eyebrow' => Field::text('Felcím', 60),
            'title' => Field::text('Cím', 90, required: true),
            'subtitle' => Field::textarea('Alcím', 240),
            'button_label' => Field::text('Gomb felirata', 40),
        ];
    }

    public static function dataFields(): array
    {
        return [
            'button_target' => Field::link('Gomb célja'),
            'image' => Field::image('Háttérkép'),
        ];
    }

    public static function missing(array $data, array $text): array
    {
        return static::buttonMissing($data, $text);
    }
}
