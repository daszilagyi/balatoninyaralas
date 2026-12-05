<?php

namespace App\Models;

use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Models\Concerns\HasWorkingCopy;
use App\Support\Site;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Általános oldal (főoldal, rólunk, jogi oldalak). Út: /{slug}, /en/{slug}.
 *
 * @property array<string, ?string>|null $title
 * @property array<string, ?string>|null $body
 * @property array<string, ?string>|null $meta_description
 * @property ?int $hero_image_id
 * @property bool $is_home
 * @property ContentStatus $status
 * @property array<string, mixed>|null $draft
 * @property ?Carbon $published_at
 */
class Page extends Model implements Publishable
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasWorkingCopy;

    /**
     * Csak az Actionök írják a modellt; itt nincs tömeges kitöltés.
     */
    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'draft',
        'is_home' => false,
    ];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'body' => 'array',
            'meta_description' => 'array',
            'draft' => 'array',
            'is_home' => 'boolean',
            'status' => ContentStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public static function translatableFields(): array
    {
        return ['title', 'slug', 'body', 'meta_description'];
    }

    public static function requiredFields(array $data): array
    {
        // A főoldal a nyelv gyökerén él, ott nincs slug.
        return ($data['is_home'] ?? false) ? ['title', 'body'] : ['title', 'slug', 'body'];
    }

    public static function htmlFields(): array
    {
        return ['body'];
    }

    public static function maxLengths(): array
    {
        return ['title' => 120, 'slug' => 120, 'meta_description' => 300];
    }

    public static function plainFields(): array
    {
        return ['is_home', 'hero_image_id'];
    }

    public static function urlPathFor(array $data, string $locale): ?string
    {
        if ($data['is_home'] ?? false) {
            return '';
        }

        $slug = $data['slug'][$locale] ?? null;

        return filled($slug) ? $slug : null;
    }

    public function liveData(): array
    {
        $slugs = [];
        foreach (Site::locales() as $locale) {
            $slugs[$locale] = $this->exists ? $this->currentPath($locale) : null;
        }

        return [
            'title' => $this->title ?? [],
            'slug' => $slugs,
            'body' => $this->body ?? [],
            'meta_description' => $this->meta_description ?? [],
            'is_home' => (bool) $this->is_home,
            'hero_image_id' => $this->hero_image_id,
        ];
    }

    public function applyLiveData(array $data): void
    {
        $this->title = $data['title'];
        $this->body = $data['body'];
        $this->meta_description = $data['meta_description'];
        $this->is_home = (bool) ($data['is_home'] ?? false);
        $this->hero_image_id = $data['hero_image_id'] ?? null;
    }

    /** A cím a munkapéldányból (admin-táblázathoz), magyarul. */
    public function adminTitle(): string
    {
        return $this->workingCopy()['title'][Site::defaultLocale()] ?? '(cím nélkül)';
    }

    /**
     * Élő oldal abszolút URL-je adott nyelven, ha ott látható.
     */
    public function liveUrl(string $locale): ?string
    {
        if (! $this->isLiveIn($locale)) {
            return null;
        }

        return Site::url($locale, $this->is_home ? '' : (string) $this->currentPath($locale));
    }

    /** Meta leírás; ha üres, a törzs elejéből (ugyanazon a nyelven). */
    public function metaDescriptionFor(string $locale): string
    {
        $meta = trim((string) ($this->meta_description[$locale] ?? ''));
        if ($meta !== '') {
            return $meta;
        }

        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(
            str_replace('<', ' <', (string) ($this->body[$locale] ?? ''))
        ))));

        return Str::limit($text, 155);
    }
}
