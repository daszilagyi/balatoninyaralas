<?php

namespace App\Landing\Blocks;

use App\Landing\Field;

/**
 * Landing-blokk: séma (mezők), plusz blokkszintű szabályok.
 *
 * A blokk JSON-alakja: {"type": "hero", "data": {...}, "text": {"hu": {...}, "en": {...}}}
 * – `data`: nem fordítható beállítások (pl. a gomb célja),
 * – `text.{nyelv}.{mező}`: a szövegek nyelvenként.
 *
 * Új blokktípus = egy ilyen osztály + egy nézet (resources/views/landing/blocks/<típus>.blade.php)
 * + felvétel a BlockRegistry-be + teszt.
 */
abstract class Block
{
    abstract public static function type(): string;

    /** Magyar megnevezés a hibaüzenetekhez és a szerkesztőfelülethez. */
    abstract public static function label(): string;

    /** Mire való a blokk – a `szabalyok` eszköz mutatja Claude-nak. */
    abstract public static function description(): string;

    /** @return array<string, Field> Nyelvenkénti szövegmezők. */
    abstract public static function textFields(): array;

    /** @return array<string, Field> Nem fordítható beállítások. */
    public static function dataFields(): array
    {
        return [];
    }

    /** Kell-e hozzá a landing.js (csak ilyen blokk esetén töltődik be). */
    public static function interactive(): bool
    {
        return false;
    }

    /** Landingenként legfeljebb egy lehet belőle. */
    public static function unique(): bool
    {
        return false;
    }

    public static function view(): string
    {
        return 'landing.blocks.'.static::type();
    }

    /**
     * Blokkszintű hiányok egy nyelven, a mezőszabályokon felül
     * (pl. ha van gombcél, a gomb felirata is kell).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $text  Az adott nyelv szövegei.
     * @return array<string, string> mezőnév => üzenet
     */
    public static function missing(array $data, array $text): array
    {
        return [];
    }

    /**
     * Blokkszintű szerkezeti hibák a mezőszabályokon felül (pl. ismétlődő kulcs,
     * a fordítás több kérdést tartalmaz, mint a kvíz). Mentést akadályoz.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $text  Minden nyelv szövegei: nyelv => mezők.
     * @return array<string, string> a blokkon belüli kulcs (pl. "data.steps.2.key") => üzenet
     */
    public static function errors(array $data, array $text): array
    {
        return [];
    }

    /**
     * Más blokkokra (vagy a katalógusra) hivatkozó szerkezeti hibák. Mentést akadályoz.
     *
     * @param  array<string, mixed>  $data  A blokk adatai.
     * @param  list<mixed>  $blocks  Az oldal összes blokkja.
     * @return array<string, string>
     */
    public static function crossErrors(array $data, array $blocks): array
    {
        return [];
    }

    /**
     * Gombos blokkoknál: felirat cél nélkül, vagy cél felirat nélkül nem teljes.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $text
     * @return array<string, string>
     */
    protected static function buttonMissing(array $data, array $text): array
    {
        $hasTarget = filled($data['button_target'] ?? null);
        $hasLabel = filled($text['button_label'] ?? null);

        return match (true) {
            $hasTarget && ! $hasLabel => ['button_label' => 'A gombnak felirat kell, mert meg van adva, hová vigyen.'],
            $hasLabel && ! $hasTarget => ['button_label' => 'A gombhoz meg kell adni, hová vigyen (button_target).'],
            default => [],
        };
    }

    /**
     * A blokk leírása a `szabalyok` sémához.
     *
     * @return array<string, mixed>
     */
    public static function describe(): array
    {
        return [
            'type' => static::type(),
            'label' => static::label(),
            'description' => static::description(),
            'data' => array_map(fn (Field $field) => $field->describe(), static::dataFields()),
            'text' => array_map(fn (Field $field) => $field->describe(), static::textFields()),
        ];
    }
}
