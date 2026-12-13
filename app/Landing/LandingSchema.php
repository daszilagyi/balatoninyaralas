<?php

namespace App\Landing;

use App\Landing\Blocks\Block;
use App\Models\Image;
use App\Support\Site;

/**
 * A landing szerkezetének (blokkok, arculat, beállítások) tisztítása, ellenőrzése
 * és nyelvenkénti teljesség-vizsgálata.
 *
 * Minden hibaüzenet magyar, üzleti nyelvű és mezőpontos: a kulcs a JSON-beli útvonal
 * (pl. "blocks.2.text.en.title"), az üzenet megmondja, melyik blokk melyik mezőjéről van szó.
 */
final class LandingSchema
{
    public const MAX_BLOCKS = 20;

    /** A teljes landing JSON-mérete legfeljebb ennyi bájt. */
    public const MAX_BYTES = 200_000;

    /** @var array<string, bool> Beállítások és alapértékeik. */
    public const SETTINGS = [
        // Kampányoldal alapból nem kerül a keresőkbe.
        'noindex' => true,
        'language_switcher' => true,
        // A vendég terve PDF-mellékletben, időzítve (csak ahol az oldal tervet küld: saját HTML).
        'plan_pdf' => false,
        // A hozzájárulást adóknak a terv levelét a MailerLite automatizmusa küldi.
        'plan_newsletter' => false,
    ];

    /** A programterv késleltetése (settings.plan_pdf_delay) percben: legfeljebb 30 nap. */
    public const MAX_PLAN_DELAY = 43_200;

    /** @var list<string> A nem igen/nem beállítások. */
    private const OTHER_SETTINGS = ['lead_recipients', 'plan_pdf_delay', 'plan_pdf_time'];

    /** Lead-értesítés címzettjei (settings.lead_recipients) legfeljebb ennyien. */
    public const MAX_LEAD_RECIPIENTS = 5;

    /** @var list<string> */
    private const BLOCK_KEYS = ['type', 'data', 'text'];

    /**
     * Beállítások rendbetétele: a lead-címzettek kisbetűsítve, ismétlés nélkül;
     * üres lista → a kulcs elmarad (a márka alapértelmezett címzettjei érvényesek).
     */
    public static function prepareSettings(mixed $settings): mixed
    {
        if (! is_array($settings)) {
            return $settings;
        }

        foreach (['plan_pdf_delay', 'plan_pdf_time'] as $key) {
            if (in_array($settings[$key] ?? null, [null, ''], true)) {
                unset($settings[$key]);
            }
        }
        if (is_string($settings['plan_pdf_delay'] ?? null) && ctype_digit($settings['plan_pdf_delay'])) {
            $settings['plan_pdf_delay'] = (int) $settings['plan_pdf_delay'];
        }
        if (is_string($settings['plan_pdf_time'] ?? null)) {
            $settings['plan_pdf_time'] = preg_replace('/^(\d{2}:\d{2}):\d{2}$/', '$1', trim($settings['plan_pdf_time']));
        }

        if (! array_key_exists('lead_recipients', $settings)) {
            return $settings;
        }

        $recipients = $settings['lead_recipients'];
        if (is_string($recipients)) {
            $recipients = preg_split('/[\s,;]+/', $recipients);
        }
        if (is_array($recipients) && array_is_list($recipients)) {
            $recipients = array_values(array_unique(array_filter(array_map(
                fn (mixed $email) => is_string($email) ? mb_strtolower(trim($email)) : $email,
                $recipients,
            ), fn (mixed $email) => $email !== '' && $email !== null)));
        }

        if ($recipients === []) {
            unset($settings['lead_recipients']);
        } else {
            $settings['lead_recipients'] = $recipients;
        }

        return $settings;
    }

    /**
     * Szóközök, sortörések rendbetétele, üres szöveg → null, alapértékek.
     * Ismeretlen kulcsokhoz nem nyúl (azokat az errors() jelzi).
     */
    public static function prepareBlocks(mixed $blocks): mixed
    {
        if (! is_array($blocks)) {
            return $blocks;
        }

        return array_map(function (mixed $block) {
            $class = is_array($block) ? BlockRegistry::find($block['type'] ?? null) : null;
            if ($class === null) {
                return $block;
            }

            if (is_array($block['data'] ?? null)) {
                $block['data'] = self::cleanFields($class::dataFields(), $block['data']);
            }

            if (is_array($block['text'] ?? null)) {
                foreach ($block['text'] as $locale => $text) {
                    if (is_array($text)) {
                        $block['text'][$locale] = self::cleanFields($class::textFields(), $text);
                    }
                }
            }

            return $block;
        }, array_values($blocks));
    }

    /**
     * Szerkezeti hibák (mentéskor): ismeretlen blokk/kulcs/nyelv, tiltott HTML,
     * hosszkorlát, rossz linkcél, rossz arculat. A hiányzó szöveg nem hiba – az a teljesség dolga.
     *
     * @param  array<string, mixed>  $data  A landing munkapéldánya.
     * @return array<string, string>
     */
    public static function errors(array $data): array
    {
        return [
            ...self::blockErrors($data['blocks'] ?? null),
            ...self::prefixed('theme', Theme::errors(is_array($data['theme'] ?? null) ? $data['theme'] : [])),
            ...self::settingsErrors($data['settings'] ?? null),
            ...self::brandErrors($data['brand'] ?? null),
        ];
    }

    /**
     * Ami hiányzik ahhoz, hogy a landing az adott nyelven teljes legyen (és megjelenhessen).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function missing(array $data, string $locale): array
    {
        $blocks = $data['blocks'] ?? null;
        if (! is_array($blocks) || $blocks === []) {
            return ['blocks' => 'Az oldalon még nincs egyetlen blokk sem.'];
        }

        $language = self::languageName($locale);
        $missing = [];
        $images = [];

        $types = array_map(fn (mixed $block) => is_array($block) ? ($block['type'] ?? null) : null, $blocks);
        if (in_array('quiz', $types, true) && ! in_array('form', $types, true)) {
            $missing['blocks'] = 'A kvíz válaszait az űrlap küldi el: tegyél az oldalra egy „Lead-űrlap” (form) blokkot is.';
        }

        foreach (array_values($blocks) as $index => $block) {
            $class = is_array($block) ? BlockRegistry::find($block['type'] ?? null) : null;
            if ($class === null) {
                continue;
            }

            $where = self::where($index, $class);
            $blockData = is_array($block['data'] ?? null) ? $block['data'] : [];
            $text = is_array($block['text'][$locale] ?? null) ? $block['text'][$locale] : [];

            $missing += self::missingFields($class::dataFields(), $blockData, "blocks.{$index}.data", $where);

            $prefix = "blocks.{$index}.text.{$locale}";
            $missing += self::missingFields($class::textFields(), $text, $prefix, "{$where}, {$language} szöveg");

            foreach ($class::missing($blockData, $text) as $name => $message) {
                $missing["{$prefix}.{$name}"] ??= "{$where}, {$language} szöveg: {$message}";
            }

            $images += self::imagePaths($class::dataFields(), $blockData, "blocks.{$index}.data", $where);
        }

        // Képek alt szövege: a képnél (médiatár) kell megadni, nyelvenként.
        $found = Image::lookup(array_values(array_map(fn (array $image) => $image['id'], $images)));
        foreach ($images as $key => $image) {
            $model = $found->get($image['id']);
            if ($model !== null && $model->altText($locale) === null) {
                $missing[$key] ??= "{$image['where']}: a(z) „{$model->title}” kép leírása (alt szöveg) hiányzik ({$language}). A médiatárban pótolható.";
            }
        }

        return $missing;
    }

    /**
     * @return array<string, string>
     */
    private static function blockErrors(mixed $blocks): array
    {
        if ($blocks === null) {
            return [];
        }

        if (! is_array($blocks) || ! array_is_list($blocks)) {
            return ['blocks' => 'A blokkokat listaként kell megadni.'];
        }

        if (count($blocks) > self::MAX_BLOCKS) {
            return ['blocks' => 'Egy oldalon legfeljebb '.self::MAX_BLOCKS.' blokk lehet (most '.count($blocks).').'];
        }

        if (strlen((string) json_encode($blocks)) > self::MAX_BYTES) {
            return ['blocks' => 'Az oldal tartalma túl nagy (legfeljebb '.(self::MAX_BYTES / 1000).' KB). Rövidíts a szövegeken, vagy bontsd két oldalra.'];
        }

        $types = array_values(array_filter(array_map(
            fn (mixed $block) => is_array($block) && BlockRegistry::find($block['type'] ?? null) ? $block['type'] : null,
            $blocks,
        )));

        $errors = self::compositionErrors($types);

        /** Blokkszintű szabályok hibái: a mezőhibák elsőbbséget kapnak ugyanazon a kulcson. */
        $blockLevel = [];

        foreach ($blocks as $index => $block) {
            $number = $index + 1;

            if (! is_array($block)) {
                $errors["blocks.{$index}"] = "A {$number}. blokk hibás: egy blokk típusból, beállításokból (data) és szövegekből (text) áll.";

                continue;
            }

            $class = BlockRegistry::find($block['type'] ?? null);
            if ($class === null) {
                $type = is_string($block['type'] ?? null) ? $block['type'] : '';
                $errors["blocks.{$index}.type"] = "A {$number}. blokk típusa ismeretlen („{$type}”). Választható: ".implode(', ', BlockRegistry::types()).'.';

                continue;
            }

            $where = self::where($index, $class);

            foreach (array_diff(array_keys($block), self::BLOCK_KEYS) as $key) {
                $errors["blocks.{$index}.{$key}"] = "{$where}: ismeretlen beállítás „{$key}”. Egy blokkban csak type, data és text lehet.";
            }

            $blockText = is_array($block['text'] ?? null) ? array_filter($block['text'], 'is_array') : [];
            foreach ($class::errors(is_array($block['data'] ?? null) ? $block['data'] : [], $blockText) as $key => $message) {
                $blockLevel["blocks.{$index}.{$key}"] = "{$where}: {$message}";
            }

            if (array_key_exists('data', $block)) {
                $errors += self::fieldsErrors($class::dataFields(), $block['data'], "blocks.{$index}.data", $where, $types);
            }

            if (! array_key_exists('text', $block)) {
                continue;
            }

            if (! is_array($block['text'])) {
                $errors["blocks.{$index}.text"] = "{$where}: a szövegeket nyelvenként kell megadni (pl. text.hu.title).";

                continue;
            }

            foreach ($block['text'] as $locale => $text) {
                if (! Site::isLocale((string) $locale)) {
                    $errors["blocks.{$index}.text.{$locale}"] = "{$where}: ismeretlen nyelv „{$locale}”. Használható: ".implode(', ', Site::locales()).'.';

                    continue;
                }

                $errors += self::fieldsErrors(
                    $class::textFields(),
                    $text,
                    "blocks.{$index}.text.{$locale}",
                    $where.', '.self::languageName($locale).' szöveg',
                    $types,
                );
            }
        }

        // Blokkok közötti szabályok (pl. az eredmény feltételei a kvíz kulcsaira hivatkoznak).
        foreach ($blocks as $index => $block) {
            $class = is_array($block) ? BlockRegistry::find($block['type'] ?? null) : null;
            if ($class !== null && is_array($block['data'] ?? null)) {
                foreach ($class::crossErrors($block['data'], $blocks) as $key => $message) {
                    $blockLevel["blocks.{$index}.{$key}"] ??= self::where($index, $class).": {$message}";
                }
            }
        }

        return $errors + $blockLevel;
    }

    /**
     * Az oldal összeállításának szabályai: egyedi blokkok, a kvízhez űrlap kell.
     *
     * @param  list<string>  $types
     * @return array<string, string>
     */
    private static function compositionErrors(array $types): array
    {
        $errors = [];
        $counts = array_count_values($types);

        foreach ($counts as $type => $count) {
            $class = BlockRegistry::find($type);
            if ($class::unique() && $count > 1) {
                $errors['blocks'] = 'Egy oldalon legfeljebb egy „'.$class::label()."” blokk lehet (most {$count}).";
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  list<string>  $types  A landingen szereplő blokktípusok (horgonyokhoz).
     * @return array<string, string>
     */
    private static function fieldsErrors(array $fields, mixed $values, string $prefix, string $where, array $types): array
    {
        if ($values === null) {
            return [];
        }

        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            return [$prefix => "{$where}: a mezőket név–érték párokként kell megadni."];
        }

        $errors = [];

        foreach (array_diff(array_keys($values), array_keys($fields)) as $key) {
            $known = $fields === [] ? 'itt nincs beállítható mező' : 'lehetséges: '.implode(', ', array_keys($fields));
            $errors["{$prefix}.{$key}"] = "{$where}: ismeretlen mező „{$key}” ({$known}).";
        }

        foreach ($fields as $name => $field) {
            $message = self::valueError($field, $values[$name] ?? null, "{$prefix}.{$name}", "{$where}, „{$field->label}”", $types, $errors);
            if ($message !== null) {
                $errors["{$prefix}.{$name}"] = "{$where}, „{$field->label}”: {$message}";
            }
        }

        return $errors;
    }

    /**
     * Egy érték hibája (vagy null). Listáknál az elemek hibái közvetlenül az $errors-ba kerülnek.
     *
     * @param  list<string>  $types
     * @param  array<string, string>  $errors
     */
    private static function valueError(Field $field, mixed $value, string $key, string $where, array $types, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }

        switch ($field->type) {
            case Field::Text:
            case Field::Textarea:
                if (! is_string($value)) {
                    return 'szöveget kell megadni.';
                }
                if (preg_match('~<\s*/?\s*[a-zA-Z!]~', $value)) {
                    return 'ebben a mezőben nem lehet HTML-jelölés, csak sima szöveg.';
                }

                return self::lengthError($value, $field->max);

            case Field::Rich:
                if (! is_string($value)) {
                    return 'szöveget kell megadni.';
                }
                if (($violation = RichText::violation($value)) !== null) {
                    return $violation;
                }

                return self::lengthError(html_entity_decode(strip_tags($value)), $field->max);

            case Field::Choice:
                return in_array($value, $field->options, true)
                    ? null
                    : 'választható értékek: '.implode(', ', $field->options).'.';

            case Field::Choices:
                if (! is_array($value) || ! array_is_list($value)) {
                    return 'értékek listáját kell megadni, pl. ["'.($field->options[0] ?? 'ertek').'"].';
                }
                $unknown = array_diff(array_map(fn (mixed $item) => is_string($item) ? $item : '?', $value), $field->options);

                return $unknown === []
                    ? null
                    : 'ismeretlen érték: '.implode(', ', $unknown).'. Választható: '.implode(', ', $field->options).'.';

            case Field::Keys:
                if (! is_array($value) || ! array_is_list($value)) {
                    return 'kulcsok listáját kell megadni, pl. ["kisgyerek", "iskolas"].';
                }
                if (count($value) > $field->maxItems) {
                    return "legfeljebb {$field->maxItems} elem lehet (most ".count($value).').';
                }
                foreach ($value as $item) {
                    if (! is_string($item) || ! preg_match('/^[a-z][a-z0-9_]{0,59}$/', $item)) {
                        return 'minden elem gépi kulcs legyen (kisbetű, szám, aláhúzás).';
                    }
                }

                return null;

            case Field::Toggle:
                return is_bool($value) ? null : 'igen (true) vagy nem (false) lehet.';

            case Field::Key:
                return is_string($value) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $value)
                    ? null
                    : 'rövid gépi azonosító kell: kisbetűvel kezdődik, csak kisbetű, szám és aláhúzás (pl. „utazok”, „kisgyerek_0_6”), legfeljebb 40 karakter.';

            case Field::Number:
                return is_int($value) && $value >= $field->minItems && $value <= $field->max
                    ? null
                    : "egész szám kell {$field->minItems} és {$field->max} között.";

            case Field::Image:
                if (! is_int($value)) {
                    return 'a kép azonosítóját (számot) kell megadni a médiatárból.';
                }

                return Image::query()->whereKey($value)->exists()
                    ? null
                    : "nincs {$value} azonosítójú kép a médiatárban.";

            case Field::Link:
                return self::linkError($value, $types);

            case Field::List:
                if (! is_array($value) || ! array_is_list($value)) {
                    return 'elemek listáját kell megadni.';
                }
                if (count($value) > $field->maxItems) {
                    return "legfeljebb {$field->maxItems} elem lehet (most ".count($value).').';
                }
                foreach ($value as $position => $item) {
                    $errors += self::fieldsErrors($field->item, $item ?? [], "{$key}.{$position}", "{$where} ".($position + 1).'. elem', $types);
                }

                return null;
        }

        return null;
    }

    private static function lengthError(string $value, ?int $max): ?string
    {
        $length = mb_strlen($value);

        return ($max !== null && $length > $max)
            ? "legfeljebb {$max} karakter lehet (most {$length})."
            : null;
    }

    /**
     * @param  list<string>  $types
     */
    private static function linkError(mixed $value, array $types): ?string
    {
        if (! is_string($value)) {
            return 'egy oldalon belüli horgony (pl. #offer) vagy egy https-cím kell.';
        }

        if (str_starts_with($value, '#')) {
            $type = substr($value, 1);

            return in_array($type, $types, true)
                ? null
                : "a(z) „{$value}” horgonyhoz nincs ilyen blokk az oldalon. Lehetséges: ".(implode(', ', array_map(fn ($t) => "#{$t}", array_unique($types))) ?: 'nincs').'.';
        }

        $hosts = config('site.allowed_link_hosts', []);
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        $allowed = str_starts_with($value, 'https://')
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            && collect($hosts)->contains(fn (string $allowedHost) => $host === $allowedHost || str_ends_with($host, '.'.$allowedHost));

        return $allowed
            ? null
            : 'csak oldalon belüli horgony (pl. #offer) vagy https-cím lehet ezekre az oldalakra: '.implode(', ', $hosts).'.';
    }

    /**
     * Mezőkészlet ellenőrzése más szerkezetekhez is (pl. katalógustétel): szerkezeti hibák.
     *
     * @param  array<string, Field>  $fields
     * @return array<string, string>
     */
    public static function validateFields(array $fields, mixed $values, string $prefix, string $where): array
    {
        return self::fieldsErrors($fields, $values, $prefix, $where, []);
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public static function missingValues(array $fields, array $values, string $prefix, string $where): array
    {
        return self::missingFields($fields, $values, $prefix, $where);
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function cleanValues(array $fields, array $values): array
    {
        return self::cleanFields($fields, $values);
    }

    /**
     * Képazonosítók egy mezőkészletben.
     *
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, array{id: int, where: string}>
     */
    public static function imagesIn(array $fields, array $values, string $prefix, string $where): array
    {
        return self::imagePaths($fields, $values, $prefix, $where);
    }

    /**
     * A blokkokban használt képek azonosítói (élő változat vagy munkapéldány blokkjaiból).
     *
     * @return list<int>
     */
    public static function imageIds(mixed $blocks): array
    {
        if (! is_array($blocks)) {
            return [];
        }

        $ids = [];
        foreach (array_values($blocks) as $block) {
            $class = is_array($block) ? BlockRegistry::find($block['type'] ?? null) : null;
            if ($class !== null) {
                $data = is_array($block['data'] ?? null) ? $block['data'] : [];
                foreach (self::imagePaths($class::dataFields(), $data, '', '') as $image) {
                    $ids[] = $image['id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, array{id: int, where: string}>
     */
    private static function imagePaths(array $fields, array $values, string $prefix, string $where): array
    {
        $found = [];
        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;
            if ($field->type === Field::Image && is_int($value)) {
                $found["{$prefix}.{$name}"] = ['id' => $value, 'where' => "{$where}, „{$field->label}”"];
            } elseif ($field->type === Field::List && is_array($value) && array_is_list($value)) {
                foreach ($value as $position => $item) {
                    $found += self::imagePaths($field->item, is_array($item) ? $item : [], "{$prefix}.{$name}.{$position}", "{$where}, „{$field->label}” ".($position + 1).'. elem');
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private static function missingFields(array $fields, array $values, string $prefix, string $where): array
    {
        $missing = [];

        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;

            if ($field->type === Field::List) {
                $items = is_array($value) && array_is_list($value) ? $value : [];
                if (count($items) < $field->minItems) {
                    $missing["{$prefix}.{$name}"] = "{$where}, „{$field->label}”: legalább {$field->minItems} elem kell (most ".count($items).').';
                }
                foreach ($items as $position => $item) {
                    $missing += self::missingFields($field->item, is_array($item) ? $item : [], "{$prefix}.{$name}.{$position}", "{$where}, „{$field->label}” ".($position + 1).'. elem');
                }

                continue;
            }

            if ($field->required && $field->isEmpty($value)) {
                $missing["{$prefix}.{$name}"] = "{$where}, „{$field->label}”: hiányzik.";
            }
        }

        return $missing;
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function cleanFields(array $fields, array $values): array
    {
        foreach ($fields as $name => $field) {
            if (! array_key_exists($name, $values)) {
                if ($field->default !== null) {
                    $values[$name] = $field->default;
                }

                continue;
            }

            $values[$name] = self::clean($field, $values[$name]);

            // Üres mező nem tárolódik: ugyanaz a JSON, akár Claude, akár az admin mentette.
            if ($values[$name] === null || $values[$name] === []) {
                unset($values[$name]);
            }
        }

        return $values;
    }

    private static function clean(Field $field, mixed $value): mixed
    {
        if ($field->type === Field::Choices || $field->type === Field::Keys) {
            return is_array($value) && array_is_list($value)
                ? array_values(array_unique(array_map(fn (mixed $item) => is_string($item) ? trim($item) : $item, $value), SORT_REGULAR))
                : $value;
        }

        if ($field->type === Field::List) {
            if (! is_array($value) || ! array_is_list($value)) {
                return $value;
            }

            return array_map(fn (mixed $item) => is_array($item) ? self::cleanFields($field->item, $item) : $item, $value);
        }

        if (! is_string($value)) {
            return $value;
        }

        // Az űrlapok a számot szövegként küldik.
        if ($field->type === Field::Number || $field->type === Field::Image) {
            $value = trim($value);

            return $value === '' ? $field->default : (ctype_digit($value) ? (int) $value : $value);
        }

        $value = match ($field->type) {
            Field::Textarea => trim(preg_replace(["~\r\n?~", '~[ \t]+~u', "~ *\n *~", "~\n{3,}~"], ["\n", ' ', "\n", "\n\n"], $value)),
            Field::Rich => trim(str_replace(["\r\n", "\r"], "\n", $value)),
            default => trim(preg_replace('~\s+~u', ' ', $value)),
        };

        if ($value === '') {
            return $field->default;
        }

        return $value;
    }

    /**
     * @return array<string, string>
     */
    private static function settingsErrors(mixed $settings): array
    {
        if ($settings === null) {
            return [];
        }
        if (! is_array($settings)) {
            return ['settings' => 'A beállításokat név–érték párokként kell megadni.'];
        }

        $errors = [];
        foreach ($settings as $key => $value) {
            if ($key === 'lead_recipients') {
                $errors += self::recipientErrors($value);
            } elseif ($key === 'plan_pdf_delay') {
                if (! is_int($value) || $value < 0 || $value > self::MAX_PLAN_DELAY) {
                    $errors["settings.{$key}"] = 'A programterv késleltetése percben megadott egész szám, legfeljebb '.self::MAX_PLAN_DELAY.' (30 nap).';
                }
            } elseif ($key === 'plan_pdf_time') {
                if (! is_string($value) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) !== 1) {
                    $errors["settings.{$key}"] = 'A programterv küldési időpontja ÓÓ:PP alakú legyen (pl. 09:00).';
                }
            } elseif (! array_key_exists($key, self::SETTINGS)) {
                $errors["settings.{$key}"] = "Ismeretlen beállítás: „{$key}”. Lehetséges: ".implode(', ', [...array_keys(self::SETTINGS), ...self::OTHER_SETTINGS]).'.';
            } elseif (! is_bool($value)) {
                $errors["settings.{$key}"] = "A(z) „{$key}” beállítás igen (true) vagy nem (false) lehet.";
            }
        }

        return $errors;
    }

    /**
     * Lead-címzettek: e-mail-címek listája (üres = a márka alapértelmezett címzettjei).
     *
     * @return array<string, string>
     */
    private static function recipientErrors(mixed $recipients): array
    {
        if (! is_array($recipients) || ! array_is_list($recipients)) {
            return ['settings.lead_recipients' => 'A lead-címzetteket e-mail-címek listájaként kell megadni.'];
        }
        if (count($recipients) > self::MAX_LEAD_RECIPIENTS) {
            return ['settings.lead_recipients' => 'Legfeljebb '.self::MAX_LEAD_RECIPIENTS.' lead-címzett adható meg.'];
        }

        $errors = [];
        foreach ($recipients as $index => $email) {
            if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors["settings.lead_recipients.{$index}"] = 'A(z) '.($index + 1).'. lead-címzett nem érvényes e-mail-cím'.(is_string($email) ? ": „{$email}”." : '.');
            }
        }

        return $errors;
    }

    /**
     * @return array<string, string>
     */
    private static function brandErrors(mixed $brand): array
    {
        $brands = array_keys(config('site.brands', []));

        return is_string($brand) && in_array($brand, $brands, true)
            ? []
            : ['brand' => 'Ismeretlen márka. Választható: '.implode(', ', $brands).'.'];
    }

    /**
     * @param  array<string, string>  $errors
     * @return array<string, string>
     */
    private static function prefixed(string $prefix, array $errors): array
    {
        $result = [];
        foreach ($errors as $key => $message) {
            $result["{$prefix}.{$key}"] = $message;
        }

        return $result;
    }

    /**
     * @param  class-string<Block>  $class
     */
    private static function where(int $index, string $class): string
    {
        return ($index + 1).'. blokk ('.$class::label().')';
    }

    private static function languageName(string $locale): string
    {
        return (string) config("site.locales.{$locale}.hu_name", $locale);
    }
}
