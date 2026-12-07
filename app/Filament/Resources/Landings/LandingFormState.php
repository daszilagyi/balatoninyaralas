<?php

namespace App\Filament\Resources\Landings;

use App\Landing\BlockRegistry;
use App\Landing\Field;
use App\Landing\RichText;
use Closure;

/**
 * Átalakítás a landing munkapéldánya és az admin-űrlap állapota között.
 *
 * Munkapéldány: blocks = [{type, data, text}]
 * Űrlap (Filament Builder): blocks = [uuid => {type, data: {data, text}}], a formázott
 * szövegek bekezdésekkel (a szerkesztő így várja).
 */
final class LandingFormState
{
    /**
     * @param  array<string, mixed>  $workingCopy
     * @return array<string, mixed>
     */
    public static function toForm(array $workingCopy): array
    {
        $blocks = [];
        foreach ($workingCopy['blocks'] ?? [] as $block) {
            $class = BlockRegistry::find($block['type'] ?? null);
            if ($class === null) {
                continue;
            }

            $blocks[] = [
                'type' => $class::type(),
                'data' => [
                    'data' => $block['data'] ?? [],
                    'text' => self::mapText($class::textFields(), $block['text'] ?? [], RichText::toEditor(...)),
                ],
            ];
        }

        $workingCopy['blocks'] = $blocks;

        return $workingCopy;
    }

    /**
     * @param  array<string, mixed>  $state  Az űrlap (dehidratált) állapota.
     * @return array<string, mixed>
     */
    public static function fromForm(array $state): array
    {
        $blocks = [];
        foreach (array_values($state['blocks'] ?? []) as $item) {
            $class = BlockRegistry::find($item['type'] ?? null);
            if ($class === null) {
                continue;
            }

            $block = ['type' => $class::type()];
            if ($class::dataFields() !== []) {
                $block['data'] = $item['data']['data'] ?? [];
            }
            $block['text'] = self::mapText($class::textFields(), $item['data']['text'] ?? [], RichText::fromEditor(...));

            $blocks[] = $block;
        }

        $state['blocks'] = $blocks;

        return $state;
    }

    /**
     * A mentés hibakulcsa (pl. "blocks.2.text.en.items.1.title") → az űrlap állapotútja,
     * ahol a listák elemei uuid-kulcsosak, és a blokk mezői egy "data" szint alatt vannak.
     *
     * @param  array<string, mixed>  $formState
     */
    public static function errorPath(string $key, array $formState): string
    {
        $segments = explode('.', $key);
        if ($segments[0] !== 'blocks' || ! isset($segments[1])) {
            return $key;
        }

        $path = ['blocks'];
        $node = $formState['blocks'] ?? [];
        $first = true;

        foreach (array_slice($segments, 1) as $segment) {
            if (is_array($node) && ! array_key_exists($segment, $node) && ctype_digit($segment)) {
                $segment = (string) (array_keys($node)[(int) $segment] ?? $segment);
            }

            $path[] = $segment;
            $node = is_array($node) ? ($node[$segment] ?? null) : null;

            // A Builder-elem mezői a "data" kulcs alatt vannak.
            if ($first) {
                $path[] = 'data';
                $node = is_array($node) ? ($node['data'] ?? null) : null;
                $first = false;
            }
        }

        return implode('.', $path);
    }

    /**
     * A formázott (rich) mezők átalakítása minden nyelven, a listák elemeiben is.
     *
     * @param  array<string, Field>  $fields
     * @param  Closure(?string): ?string  $convert
     */
    private static function mapText(array $fields, mixed $text, Closure $convert): mixed
    {
        if (! is_array($text)) {
            return $text;
        }

        foreach ($text as $locale => $values) {
            if (is_array($values)) {
                $text[$locale] = self::mapFields($fields, $values, $convert);
            }
        }

        return $text;
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @param  Closure(?string): ?string  $convert
     * @return array<string, mixed>
     */
    private static function mapFields(array $fields, array $values, Closure $convert): array
    {
        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;

            if ($field->type === Field::Rich && (is_string($value) || $value === null)) {
                $values[$name] = $convert($value);
            } elseif ($field->type === Field::List && is_array($value)) {
                $values[$name] = array_values(array_map(
                    fn (mixed $item) => is_array($item) ? self::mapFields($field->item, $item, $convert) : $item,
                    $value,
                ));
            }
        }

        return $values;
    }
}
