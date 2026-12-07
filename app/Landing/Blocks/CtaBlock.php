<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class CtaBlock extends Block
{
    public static function type(): string
    {
        return 'cta';
    }

    public static function label(): string
    {
        return 'Záró felhívás';
    }

    public static function description(): string
    {
        return 'Az oldal végi felhívás egy gombbal (pl. „Kérem a nyaralástervemet”).';
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90, required: true),
            'body' => Field::textarea('Szöveg', 300),
            'button_label' => Field::text('Gomb felirata', 40, required: true),
        ];
    }

    public static function dataFields(): array
    {
        return [
            'button_target' => Field::link('Gomb célja', required: true),
        ];
    }
}
