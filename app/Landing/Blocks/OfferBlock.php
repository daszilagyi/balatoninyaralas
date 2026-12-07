<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class OfferBlock extends Block
{
    public static function type(): string
    {
        return 'offer';
    }

    public static function label(): string
    {
        return 'Ajánlatdoboz';
    }

    public static function description(): string
    {
        return 'Kiemelt ajánlat: címke (pl. „Előfoglalási ajánlat”), cím, mit tartalmaz, érvényesség és gomb a foglaláshoz.';
    }

    public static function textFields(): array
    {
        return [
            'badge' => Field::text('Címke', 40),
            'title' => Field::text('Cím', 90, required: true),
            'body' => Field::rich('Leírás', 1500),
            'items' => Field::list('Mit tartalmaz', [
                'text' => Field::text('Tétel', 140, required: true),
            ], maxItems: 10),
            'validity' => Field::text('Érvényesség', 120),
            'button_label' => Field::text('Gomb felirata', 40),
        ];
    }

    public static function dataFields(): array
    {
        return [
            'button_target' => Field::link('Gomb célja'),
        ];
    }

    public static function missing(array $data, array $text): array
    {
        return static::buttonMissing($data, $text);
    }
}
