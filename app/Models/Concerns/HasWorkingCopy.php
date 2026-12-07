<?php

namespace App\Models\Concerns;

use App\Enums\ContentStatus;
use App\Models\Revision;
use App\Models\UrlSlug;
use App\Support\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Közös logika a Publishable tartalmakhoz: munkapéldány, slugok, teljesség.
 *
 * @mixin Model
 */
trait HasWorkingCopy
{
    public function slugs(): MorphMany
    {
        return $this->morphMany(UrlSlug::class, 'sluggable');
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'revisionable')->latest('id');
    }

    /**
     * A szerkesztés alatt álló változat; ha nincs, az élő változat másolata.
     *
     * @return array<string, mixed>
     */
    public function workingCopy(): array
    {
        return static::normalizeData($this->draft ?? $this->liveData());
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->draft !== null;
    }

    /** Az aktuális (előtag nélküli) út egy nyelven, vagy null. */
    public function currentPath(string $locale): ?string
    {
        return $this->slugs
            ->first(fn (UrlSlug $slug) => $slug->locale === $locale && $slug->is_current)
            ?->path;
    }

    /** Publikált és az adott nyelven teljes-e – csak ekkor látható élőben. */
    public function isLiveIn(string $locale): bool
    {
        return $this->status === ContentStatus::Published
            && static::isComplete($this->liveData(), $locale);
    }

    /** Élő tartalom abszolút URL-je adott nyelven, ha ott látható. */
    public function liveUrl(string $locale): ?string
    {
        if (! $this->isLiveIn($locale)) {
            return null;
        }

        $path = $this->currentPath($locale);

        return $path === null ? null : Site::url($locale, $path);
    }

    /** @return list<string> */
    public function liveLocales(): array
    {
        return array_values(array_filter(Site::locales(), fn (string $locale) => $this->isLiveIn($locale)));
    }

    /**
     * Minden fordítható mező minden aktív nyelvre kulccsal szerepel.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeData(array $data): array
    {
        foreach (static::translatableFields() as $field) {
            // A MySQL a JSON-kulcsokat átrendezi: mindig a config nyelvi sorrendjében adjuk vissza.
            $stored = is_array($data[$field] ?? null) ? $data[$field] : [];
            $values = [];
            foreach (Site::locales() as $locale) {
                $value = $stored[$locale] ?? null;
                $values[$locale] = is_string($value) ? $value : null;
            }
            // Nem aktív nyelvek (pl. ideiglenesen kikapcsolt) adatai megmaradnak, a végén.
            $data[$field] = $values + $stored;
        }

        foreach (static::plainFields() as $field) {
            $data[$field] ??= null;
        }

        return $data;
    }

    /** @param  array<string, mixed>  $data */
    public static function isComplete(array $data, string $locale): bool
    {
        return static::missingFields($data, $locale) === [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function missingFields(array $data, string $locale): array
    {
        $missing = [];

        foreach (static::requiredFields($data) as $field) {
            $value = $data[$field][$locale] ?? null;
            $text = in_array($field, static::htmlFields(), true)
                ? trim(html_entity_decode(strip_tags((string) $value)))
                : trim((string) $value);

            if ($text === '') {
                $missing[] = $field;
            }
        }

        return $missing;
    }
}
