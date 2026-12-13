<?php

namespace App\Models;

use App\Contracts\HasStructuredContent;
use App\Contracts\Publishable;
use App\Enums\ContentStatus;
use App\Landing\HtmlLanding;
use App\Landing\LandingSchema;
use App\Landing\Theme;
use App\Models\Concerns\HasWorkingCopy;
use App\Support\Site;
use Database\Factories\LandingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Kampányoldal (landing) előre gyártott blokkokból, vagy saját HTML-ből (lezárt keretben). Út: /ajanlat/{slug}, /en/offer/{slug}.
 *
 * A munkapéldány alakja:
 *   title, slug, meta_description – nyelvkulcsos szövegek,
 *   brand – márka/adatkezelő kulcsa (config/site.php → brands),
 *   blocks – [{type, data, text: {nyelv: {mező: érték}}}],
 *   theme – {preset, accent},
 *   settings – {noindex, language_switcher},
 *   html – saját HTML nyelvenként (ilyenkor blocks üres; lásd HtmlLanding),
 *   email – köszönőlevél nyelvenként {subject, body} (saját HTML-es landinghez).
 *
 * @property array<string, ?string>|null $title
 * @property array<string, ?string>|null $meta_description
 * @property ?string $brand
 * @property ?string $newsletter_group_id
 * @property list<array<string, mixed>>|null $blocks
 * @property array<string, mixed>|null $theme
 * @property array<string, mixed>|null $settings
 * @property array<string, ?string>|null $html
 * @property array<string, mixed>|null $email
 * @property ContentStatus $status
 * @property array<string, mixed>|null $draft
 * @property ?Carbon $published_at
 */
class Landing extends Model implements HasStructuredContent, Publishable
{
    /** @use HasFactory<LandingFactory> */
    use HasFactory, HasWorkingCopy {
        normalizeData as normalizeFields;
        missingFields as missingTextFields;
    }

    /**
     * Csak az Actionök írják a modellt; itt nincs tömeges kitöltés.
     */
    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'draft',
    ];

    /** Az előnézeti link ennyi napig érvényes. */
    public const PREVIEW_DAYS = 7;

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'meta_description' => 'array',
            'blocks' => 'array',
            'theme' => 'array',
            'settings' => 'array',
            'html' => 'array',
            'email' => 'array',
            'draft' => 'array',
            'status' => ContentStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public static function translatableFields(): array
    {
        return ['title', 'slug', 'meta_description'];
    }

    public static function requiredFields(array $data): array
    {
        return ['title', 'slug'];
    }

    public static function htmlFields(): array
    {
        return [];
    }

    public static function maxLengths(): array
    {
        return ['title' => 90, 'slug' => 80, 'meta_description' => 300];
    }

    public static function plainFields(): array
    {
        return ['brand', 'blocks', 'theme', 'settings', 'html', 'email'];
    }

    public static function urlPathFor(array $data, string $locale): ?string
    {
        $slug = $data['slug'][$locale] ?? null;

        return filled($slug) ? Site::section('offer', $locale).'/'.$slug : null;
    }

    public static function normalizeData(array $data): array
    {
        $data = static::normalizeFields($data);

        $data['brand'] ??= config('site.default_brand');
        $data['blocks'] ??= [];
        $data['theme'] = is_array($data['theme']) ? $data['theme'] + ['preset' => Theme::DEFAULT_PRESET] : ($data['theme'] ?? ['preset' => Theme::DEFAULT_PRESET]);
        $data['settings'] = is_array($data['settings']) ? $data['settings'] + LandingSchema::SETTINGS : ($data['settings'] ?? LandingSchema::SETTINGS);

        return $data;
    }

    public static function prepareStructure(array $data): array
    {
        $data['blocks'] = LandingSchema::prepareBlocks($data['blocks']);
        $data['settings'] = LandingSchema::prepareSettings($data['settings']);
        $data['html'] = HtmlLanding::prepare($data['html'] ?? null);
        $data['email'] = HtmlLanding::prepareEmail($data['email'] ?? null);

        return $data;
    }

    public static function structureErrors(array $data): array
    {
        return HtmlLanding::isHtml($data)
            ? [...HtmlLanding::errors($data), ...array_diff_key(LandingSchema::errors($data), ['blocks' => true])]
            : [...LandingSchema::errors($data), ...HtmlLanding::errors($data)];
    }

    public static function missingMessages(array $data, string $locale): array
    {
        $language = (string) config("site.locales.{$locale}.hu_name", $locale);
        $labels = ['title' => 'az oldal címe', 'slug' => 'az oldal webcíme'];

        $messages = [];
        foreach (static::missingTextFields($data, $locale) as $field) {
            $messages["{$field}.{$locale}"] = 'Hiányzik '.($labels[$field] ?? $field)." ({$language}).";
        }

        return $messages + (HtmlLanding::isHtml($data) ? HtmlLanding::missing($data, $locale) : LandingSchema::missing($data, $locale));
    }

    public static function missingFields(array $data, string $locale): array
    {
        return array_keys(static::missingMessages($data, $locale));
    }

    public function liveData(): array
    {
        $slugs = [];
        foreach (Site::locales() as $locale) {
            $path = $this->exists ? $this->currentPath($locale) : null;
            $slugs[$locale] = $path === null ? null : Str::after($path, '/');
        }

        return [
            'title' => $this->title ?? [],
            'slug' => $slugs,
            'meta_description' => $this->meta_description ?? [],
            'brand' => $this->brand,
            'blocks' => $this->blocks ?? [],
            'theme' => $this->theme,
            'settings' => $this->settings,
            'html' => $this->html,
            'email' => $this->email,
        ];
    }

    public function applyLiveData(array $data): void
    {
        $this->title = $data['title'];
        $this->meta_description = $data['meta_description'];
        $this->brand = $data['brand'];
        $this->blocks = $data['blocks'];
        $this->theme = $data['theme'];
        $this->settings = $data['settings'];
        $this->html = $data['html'] ?? null;
        $this->email = $data['email'] ?? null;
    }

    /** Saját HTML-ből áll-e (az élő változat szerint). */
    public function isHtml(): bool
    {
        return HtmlLanding::isHtml(['html' => $this->html]);
    }

    /** A cím a munkapéldányból (admin-táblázathoz), magyarul. */
    public function adminTitle(): string
    {
        return $this->workingCopy()['title'][Site::defaultLocale()] ?? '(cím nélkül)';
    }

    /**
     * Aláírt, lejáró előnézeti link a munkapéldányhoz (noindex; később a kitöltés itt tesztmódban fut).
     */
    public function previewUrl(string $locale, ?Carbon $expires = null): string
    {
        return URL::temporarySignedRoute(
            'landing.preview',
            $expires ?? now()->addDays(self::PREVIEW_DAYS),
            ['landing' => $this->getKey(), 'locale' => $locale],
        );
    }

    /**
     * Az előnézeti űrlap jelzője: ezzel beküldve a kitöltés tesztmódban fut
     * (a munkapéldány szerint ellenőrzött, nem küld levelet, is_test jelölést kap).
     */
    public function testToken(): string
    {
        return hash_hmac('sha256', 'landing-preview:'.$this->getKey(), (string) config('app.key'));
    }

    public function isValidTestToken(mixed $token): bool
    {
        return is_string($token) && hash_equals($this->testToken(), $token);
    }

    /**
     * Kik kapjanak értesítést az új leadről: a landing saját címzettjei (élő változat),
     * különben a márka alapértelmezettjei, végső esetben az adminisztrátorok.
     *
     * @return list<string>
     */
    public function leadRecipients(): array
    {
        $own = array_values(array_filter((array) ($this->settings['lead_recipients'] ?? [])));
        if ($own !== []) {
            return $own;
        }

        return config("site.brands.{$this->brand}.lead_recipients") ?: config('site.admin_emails');
    }

    /** Beállítás az élő változatból, alapértékkel. */
    public function setting(string $key): bool
    {
        return (bool) (($this->settings ?? []) + LandingSchema::SETTINGS)[$key];
    }

    /**
     * Mikor menjen ki a most kitöltő vendég programterve (az élő beállítások szerint);
     * null, ha a landing nem küld tervet. Megadott napszaknál a késleltetés utáni első
     * ilyen időpont, magyar idő szerint.
     */
    public function planSendAt(): ?Carbon
    {
        if (! $this->setting('plan_pdf')) {
            return null;
        }

        $sendAt = now()->addMinutes((int) ($this->settings['plan_pdf_delay'] ?? 0));
        $time = $this->settings['plan_pdf_time'] ?? null;

        if ($time !== null) {
            $slot = $sendAt->copy()->timezone(config('app.timezone'))->setTimeFromTimeString($time);
            $sendAt = $slot->lessThan($sendAt) ? $slot->addDay() : $slot;
        }

        return $sendAt->timezone(config('app.timezone'));
    }
}
