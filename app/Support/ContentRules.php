<?php

namespace App\Support;

use App\Contracts\HasStructuredContent;
use App\Contracts\Publishable;
use App\Models\UrlSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tartalom-előkészítés és -ellenőrzés, közösen az adminnak és az MCP-nek.
 * A hibakulcsok dot notationben vannak (pl. "slug.en"), a mezőnevekkel egyezően.
 */
class ContentRules
{
    public function __construct(private HtmlCleaner $html) {}

    /**
     * Tisztítás: szóközök, üres → null, HTML engedélylista, slug a címből.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function prepare(Model&Publishable $content, array $data): array
    {
        $data = $content::normalizeData($data);

        foreach ($content::translatableFields() as $field) {
            foreach ($data[$field] as $locale => $value) {
                if (in_array($field, $content::htmlFields(), true)) {
                    $value = $this->html->clean($value);
                } elseif (is_string($value)) {
                    $value = trim(preg_replace('/\s+/u', ' ', $value));
                }

                $data[$field][$locale] = ($value === '' ? null : $value);
            }
        }

        foreach (array_keys($data['slug'] ?? []) as $locale) {
            $data['slug'][$locale] = $this->slugFor($data, $locale);
        }

        if (array_key_exists('is_home', $data)) {
            $data['is_home'] = (bool) $data['is_home'];
        }

        if ($content instanceof HasStructuredContent) {
            $data = $content::prepareStructure($data);
        }

        return $data;
    }

    /**
     * Mentéskori ellenőrzés: hosszak, slug-formátum, foglalt és már használt slugok.
     * Hiányzó nyelvi mezők mentéskor megengedettek (a munkapéldány lehet félkész).
     *
     * @param  array<string, mixed>  $data
     */
    public function validateDraft(Model&Publishable $content, array $data): void
    {
        $errors = [];

        foreach ($content::maxLengths() as $field => $max) {
            foreach ($data[$field] ?? [] as $locale => $value) {
                if ($value !== null && mb_strlen($value) > $max) {
                    $errors["{$field}.{$locale}"] = "Legfeljebb {$max} karakter lehet.";
                }
            }
        }

        foreach ($data['slug'] ?? [] as $locale => $slug) {
            if ($slug === null || isset($errors["slug.{$locale}"])) {
                continue;
            }

            if (Site::isReservedSlug($slug)) {
                $errors["slug.{$locale}"] = "A(z) „{$slug}” foglalt cím, nem használható.";

                continue;
            }

            $path = $content::urlPathFor(['is_home' => false] + $data, $locale);
            if ($path !== null && $this->pathTakenByOther($content, $locale, $path)) {
                $errors["slug.{$locale}"] = "A(z) „{$slug}” címet már egy másik tartalom használja (vagy korábban használta).";
            }
        }

        if ($content instanceof HasStructuredContent) {
            $errors += $content::structureErrors($data);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Publikáláskori ellenőrzés: a mentési szabályok + a magyar változat teljes.
     *
     * @param  array<string, mixed>  $data
     */
    public function validatePublish(Model&Publishable $content, array $data): void
    {
        $this->validateDraft($content, $data);

        $locale = Site::defaultLocale();

        if ($content instanceof HasStructuredContent) {
            $messages = $content::missingMessages($data, $locale);
            if ($messages !== []) {
                throw ValidationException::withMessages(array_map(
                    fn (string $message) => "Publikáláshoz kötelező: {$message}",
                    $messages,
                ));
            }

            return;
        }

        $missing = $content::missingFields($data, $locale);

        if ($missing !== []) {
            throw ValidationException::withMessages(collect($missing)->mapWithKeys(fn (string $field) => [
                "{$field}.{$locale}" => 'Publikáláshoz kötelező a magyar változatban.',
            ])->all());
        }
    }

    /** @param  array<string, mixed>  $data */
    private function slugFor(array $data, string $locale): ?string
    {
        $slug = $data['slug'][$locale] ?? null;
        $title = $data['title'][$locale] ?? null;

        $source = filled($slug) ? $slug : $title;
        if (! filled($source)) {
            return null;
        }

        $slug = Str::slug($source, '-', $locale);

        $slug = rtrim(Str::limit($slug, 120, ''), '-');

        return $slug === '' ? null : $slug;
    }

    private function pathTakenByOther(Model&Publishable $content, string $locale, string $path): bool
    {
        return UrlSlug::query()
            ->where('locale', $locale)
            ->where('path', $path)
            ->where(fn ($query) => $query
                ->where('sluggable_type', '!=', $content->getMorphClass())
                ->orWhere('sluggable_id', '!=', $content->getKey() ?? 0))
            ->exists();
    }
}
