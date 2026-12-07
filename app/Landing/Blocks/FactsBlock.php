<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class FactsBlock extends Block
{
    public static function type(): string
    {
        return 'facts';
    }

    public static function label(): string
    {
        return 'Tények';
    }

    public static function description(): string
    {
        return 'Rövid tényfelsorolás nagy számokkal (pl. „50 m – a strand”, „7 – mobilháztípus”), 1–6 tétel.';
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'items' => Field::list('Tények', [
                'value' => Field::text('Érték', 20, required: true),
                'label' => Field::text('Magyarázat', 60, required: true),
            ], maxItems: 6, minItems: 1),
        ];
    }
}
