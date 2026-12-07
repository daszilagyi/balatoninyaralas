<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class FaqBlock extends Block
{
    public static function type(): string
    {
        return 'faq';
    }

    public static function label(): string
    {
        return 'Gyakori kérdések';
    }

    public static function description(): string
    {
        return 'Kérdés–válasz párok lenyitható formában (1–12 darab).';
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'items' => Field::list('Kérdések', [
                'question' => Field::text('Kérdés', 160, required: true),
                'answer' => Field::rich('Válasz', 1500, required: true),
            ], maxItems: 12, minItems: 1),
        ];
    }
}
