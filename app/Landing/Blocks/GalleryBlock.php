<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class GalleryBlock extends Block
{
    public const MAX_IMAGES = 12;

    public static function type(): string
    {
        return 'gallery';
    }

    public static function label(): string
    {
        return 'Galéria';
    }

    public static function description(): string
    {
        return 'Képek rácsban (2–'.self::MAX_IMAGES.' kép a médiatárból), opcionális címmel. A képek leírása (alt szöveg) a médiatárban, nyelvenként.';
    }

    public static function dataFields(): array
    {
        return [
            'images' => Field::list('Képek', [
                'image' => Field::image('Kép', required: true),
            ], maxItems: self::MAX_IMAGES, minItems: 2),
        ];
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
        ];
    }
}
