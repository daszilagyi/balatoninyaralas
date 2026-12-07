<?php

namespace App\Models;

use App\Catalog\CatalogType;
use App\Landing\LandingSchema;
use App\Support\Site;
use Database\Factories\CatalogItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * Egy katalógustétel: szállástípus vagy program. A `key` stabil gépi azonosító
 * (a szabályok és a nyaralásterv erre hivatkoznak). Módosítás azonnal érvényes,
 * de minden mentés verzióként visszaállítható; ellenőrizetlen tétel nem kerül
 * a látogató elé.
 *
 * @property int $id
 * @property CatalogType $type
 * @property string $key
 * @property array<string, mixed> $data
 * @property array<string, array<string, mixed>> $text
 * @property bool $active
 * @property ?Carbon $verified_at
 * @property ?string $source
 * @property ?Carbon $checked_at
 */
class CatalogItem extends Model
{
    /** @use HasFactory<CatalogItemFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => CatalogType::class,
            'data' => 'array',
            'text' => 'array',
            'active' => 'boolean',
            'verified_at' => 'datetime',
            'checked_at' => 'date',
        ];
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'revisionable')->latest('id');
    }

    /**
     * Aktív és jóváhagyott tételek – csak ezek kerülhetnek a látogató elé.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->where('active', true)->whereNotNull('verified_at');
    }

    public function name(string $locale = 'hu'): string
    {
        $name = $this->text[$locale]['name'] ?? $this->text[Site::defaultLocale()]['name'] ?? null;

        return is_string($name) && $name !== '' ? $name : $this->key;
    }

    /**
     * Ami hiányzik ahhoz, hogy a tétel az adott nyelven használható legyen.
     *
     * @return array<string, string>
     */
    public function missing(string $locale): array
    {
        return static::missingFor($this->type, $this->data ?? [], $this->text ?? [], $locale);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $text
     * @return array<string, string>
     */
    public static function missingFor(CatalogType $type, array $data, array $text, string $locale): array
    {
        $language = Site::localeName($locale);
        $locales = is_array($text[$locale] ?? null) ? $text[$locale] : [];

        return [
            ...LandingSchema::missingValues($type->dataFields(), $data, 'data', 'Adatok'),
            ...LandingSchema::missingValues($type->textFields(), $locales, "text.{$locale}", "{$language} szöveg"),
        ];
    }

    /** @return list<string> */
    public function completeLocales(): array
    {
        return array_values(array_filter(Site::locales(), fn (string $locale) => $this->missing($locale) === []));
    }

    /**
     * Verzió-pillanatkép (visszaállításhoz).
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'type' => $this->type->value,
            'key' => $this->key,
            'data' => $this->data,
            'text' => $this->text,
            'active' => $this->active,
            'verified' => $this->verified_at !== null,
            'source' => $this->source,
            'checked_at' => $this->checked_at?->toDateString(),
        ];
    }
}
