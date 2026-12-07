<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

class AudienceBlock extends Block
{
    public static function type(): string
    {
        return 'audience';
    }

    public static function label(): string
    {
        return 'Kinek szól';
    }

    public static function description(): string
    {
        return '„Nektek szól, ha… / Nem nektek szól, ha…” – két rövid lista; a második elhagyható.';
    }

    public static function textFields(): array
    {
        return [
            'title' => Field::text('Cím', 90),
            'yes_title' => Field::text('„Nektek szól” lista címe', 60, required: true),
            'yes_items' => Field::list('„Nektek szól” pontok', [
                'text' => Field::text('Pont', 140, required: true),
            ], maxItems: 8, minItems: 1),
            'no_title' => Field::text('„Nem nektek szól” lista címe', 60),
            'no_items' => Field::list('„Nem nektek szól” pontok', [
                'text' => Field::text('Pont', 140, required: true),
            ], maxItems: 8),
        ];
    }

    public static function missing(array $data, array $text): array
    {
        if (filled($text['no_items'] ?? null) && blank($text['no_title'] ?? null)) {
            return ['no_title' => 'A „Nem nektek szól” listának cím is kell.'];
        }

        return [];
    }
}
