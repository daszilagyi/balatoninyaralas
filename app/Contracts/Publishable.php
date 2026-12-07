<?php

namespace App\Contracts;

use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Munkapéldánnyal, verziókkal és nyelvenkénti slugokkal rendelkező tartalom
 * (oldal, később szállás, program, blogbejegyzés).
 */
interface Publishable
{
    /**
     * Nyelvkulcsos mezők (a slug is ide tartozik, de a url_slugs táblában él).
     *
     * @return list<string>
     */
    public static function translatableFields(): array;

    /**
     * Mezők, amelyek nélkül egy nyelv nem teljes (és azon a nyelven 404).
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function requiredFields(array $data): array;

    /** @return list<string> RichEditor-mezők, amelyek HTML-tisztításon mennek át. */
    public static function htmlFields(): array;

    /** @return array<string, int> mező => max. hossz */
    public static function maxLengths(): array;

    /** @return list<string> Nem fordítható mezők a munkapéldányban. */
    public static function plainFields(): array;

    /**
     * Előtag nélküli teljes út a url_slugs táblába ('' = nyelvi főoldal, nem kerül a táblába).
     *
     * @param  array<string, mixed>  $data
     */
    public static function urlPathFor(array $data, string $locale): ?string;

    /** @return array<string, mixed> Az élő változat munkapéldány-formában. */
    public function liveData(): array;

    /** @param  array<string, mixed>  $data */
    public function applyLiveData(array $data): void;

    public function slugs(): MorphMany;

    /** Publikált és az adott nyelven teljes-e. */
    public function isLiveIn(string $locale): bool;

    /** @return list<string> A nyelvek, amelyeken élőben látható. */
    public function liveLocales(): array;

    /** Élő abszolút URL adott nyelven, vagy null. */
    public function liveUrl(string $locale): ?string;

    public function revisions(): MorphMany;
}
