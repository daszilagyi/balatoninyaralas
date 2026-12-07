<?php

namespace App\Contracts;

/**
 * Publishable tartalom, amelynek a mezőkön túl saját szerkezete is van
 * (pl. a landing blokkjai). A ContentRules ezeket a horgokat hívja mentéskor és publikáláskor.
 */
interface HasStructuredContent
{
    /**
     * Tisztítás a mezőszintű előkészítés után.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepareStructure(array $data): array;

    /**
     * Szerkezeti hibák (mentést megakadályozzák): hibakulcs => magyar üzenet.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function structureErrors(array $data): array;

    /**
     * Ami egy nyelven hiányzik a teljességhez: hibakulcs => magyar üzenet.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function missingMessages(array $data, string $locale): array;
}
