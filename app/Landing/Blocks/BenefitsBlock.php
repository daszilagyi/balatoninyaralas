<?php

namespace App\Landing\Blocks;

use App\Landing\Field;
use App\Landing\Icons;

class BenefitsBlock extends Block
{
    public static function type(): string
    {
        return 'benefits';
    }

    public static function label(): string
    {
        return 'Előnyök';
    }

    public static function description(): string
    {
        return 'Előnykártyák ikonnal (2–8 darab): miért jó ez a vendégnek.';
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'intro' => Field::textarea('Bevezető', 300),
            'items' => Field::list('Előnyök', [
                'icon' => Field::choice('Ikon', Icons::names(), 'check'),
                'title' => Field::text('Előny címe', 60, required: true),
                'body' => Field::textarea('Előny leírása', 240),
            ], maxItems: 8, minItems: 2),
        ];
    }
}
