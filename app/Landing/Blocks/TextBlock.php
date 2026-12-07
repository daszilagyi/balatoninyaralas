<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class TextBlock extends Block
{
    public static function type(): string
    {
        return 'text';
    }

    public static function label(): string
    {
        return 'Szöveg';
    }

    public static function description(): string
    {
        return 'Egy rövid szövegrész címmel: történet, fájdalompont, magyarázat. Formázás: félkövér, dőlt, sortörés, https-link.';
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'body' => Field::rich('Szöveg', 4000, required: true),
        ];
    }
}
