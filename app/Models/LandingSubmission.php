<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Enums\NewsletterStatus;
use App\Landing\Blocks\QuizBlock;
use App\Support\MailerLite;
use Database\Factories\LandingSubmissionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Egy landing kitöltése (lead). A kapcsolattartási adatok titkosítva tárolódnak,
 * IP-cím nincs. 12 hónap után (tesztkitöltés 30 nap után) automatikusan törlődik.
 *
 * @property ?int $landing_id
 * @property ?int $landing_revision_id
 * @property string $locale
 * @property array<string, string|list<string>>|null $answers
 * @property ?string $name
 * @property string $email
 * @property ?string $email_hash
 * @property ?string $phone
 * @property array<string, mixed>|null $details
 * @property array{privacy: array{at: string, version: string}, marketing: array{at: string, version: string, channel?: string, note?: ?string, recorded_at?: string, recorded_by?: int, recorded_by_name?: string}|null, previous_marketing?: list<array<string, mixed>>} $consents
 * @property ?Carbon $marketing_withdrawn_at
 * @property ?NewsletterStatus $newsletter_status
 * @property ?Carbon $newsletter_status_at
 * @property ?string $newsletter_note
 * @property ?Carbon $plan_send_at
 * @property ?Carbon $plan_sent_at
 * @property int $plan_sends
 * @property ?string $plan_error
 * @property ?string $plan_channel A legutóbbi küldés útja: mailerlite vagy email
 * @property ?string $plan_token
 * @property bool $callback_requested
 * @property array<string, string>|null $utm
 * @property LeadStatus $status
 * @property bool $is_test
 * @property Carbon $created_at
 */
class LandingSubmission extends Model
{
    /** @use HasFactory<LandingSubmissionFactory> */
    use HasFactory, MassPrunable;

    public const RETENTION_MONTHS = 12;

    public const TEST_RETENTION_DAYS = 30;

    /** Csak a StoreSubmission Action ír; tömeges kitöltés nincs. */
    protected $guarded = ['*'];

    protected $attributes = [
        'status' => 'new',
        'is_test' => false,
        'callback_requested' => false,
        'plan_sends' => 0,
    ];

    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'name' => 'encrypted',
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'details' => 'encrypted:array',
            'consents' => 'array',
            'utm' => 'array',
            'callback_requested' => 'boolean',
            'is_test' => 'boolean',
            'status' => LeadStatus::class,
            'offer_sent_at' => 'datetime',
            'marketing_withdrawn_at' => 'datetime',
            'newsletter_status' => NewsletterStatus::class,
            'newsletter_status_at' => 'datetime',
            'plan_send_at' => 'datetime',
            'plan_sent_at' => 'datetime',
            'plan_sends' => 'integer',
        ];
    }

    public function landing(): BelongsTo
    {
        return $this->belongsTo(Landing::class);
    }

    /**
     * A megőrzési idő lejárt: a napi `model:prune` törli.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query) => $query
            ->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS))
            ->orWhere(fn (Builder $query) => $query
                ->where('is_test', true)
                ->where('created_at', '<', now()->subDays(self::TEST_RETENTION_DAYS))));
    }

    public function hasMarketingConsent(): bool
    {
        return filled($this->consents['marketing'] ?? null) && $this->marketing_withdrawn_at === null;
    }

    /**
     * Hozzájárulást adott, de még nincs (sikeresen) átadva a hírlevélküldőnek. Csak azok
     * a márkák, amelyeknél a kapcsolat be van állítva.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingNewsletter(Builder $query): void
    {
        $query
            ->where('is_test', false)
            ->whereNotNull('consents->marketing->at')
            ->whereNull('marketing_withdrawn_at')
            ->where(fn (Builder $query) => $query->whereNull('newsletter_status')->orWhere('newsletter_status', NewsletterStatus::Failed))
            ->whereHas('landing', fn (Builder $query) => $query->whereIn('brand', MailerLite::brands()));
    }

    /** Van-e a címnek élő (vissza nem vont) marketing-hozzájárulása. */
    public static function hasActiveMarketingConsent(string $email): bool
    {
        return static::query()
            ->where('email_hash', self::emailHash($email))
            ->where('is_test', false)
            ->whereNotNull('consents->marketing->at')
            ->whereNull('marketing_withdrawn_at')
            ->exists();
    }

    public function hasPlan(): bool
    {
        return filled($this->details['plan'] ?? null);
    }

    /** A terv PDF-jének titkos linkje; a token az első használatkor készül. */
    public function planUrl(): string
    {
        if ($this->plan_token === null) {
            $this->forceFill(['plan_token' => Str::random(40)])->save();
        }

        return route('lead.plan', ['token' => $this->plan_token]);
    }

    /** Élő hozzájárulással át van adva a hírlevélküldőnek. */
    public function isOnNewsletter(): bool
    {
        return $this->newsletter_status === NewsletterStatus::Synced && $this->hasMarketingConsent();
    }

    /**
     * Kulcsolt hash az e-mail-címről: a titkosított cím helyett ezzel kereshető
     * (leiratkozás). Az alkalmazás kulcsa nélkül nem visszafejthető, nem próbálgatható.
     */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', 'lead-email:'.mb_strtolower(trim($email)), (string) config('app.key'));
    }

    /** Lejárat nélküli, aláírt leiratkozó link (minden marketing-levélben). */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('lead.unsubscribe', ['submission' => $this->getKey()]);
    }

    /**
     * A marketing-hozzájárulás visszavonása ennek a címnek minden leadjén.
     *
     * @return int az érintett leadek száma
     */
    public function withdrawMarketing(): int
    {
        return static::query()
            ->where(fn (Builder $query) => $query->whereKey($this->getKey())->when($this->email_hash, fn (Builder $query, string $hash) => $query->orWhere('email_hash', $hash)))
            ->whereNull('marketing_withdrawn_at')
            ->update(['marketing_withdrawn_at' => now()]);
    }

    /** Ugyanaz a cím hash-e alapján (a hírlevélküldő jelzésére). */
    public static function withdrawMarketingFor(string $emailHash): int
    {
        return static::query()
            ->where('email_hash', $emailHash)
            ->whereNull('marketing_withdrawn_at')
            ->update(['marketing_withdrawn_at' => now()]);
    }

    /**
     * A válaszok olvasható alakban (kérdés => válaszok), a landing élő kvíze szerint
     * a kitöltés nyelvén (vagy a megadott nyelven); ismeretlen kulcsnál maga a kulcs látszik.
     *
     * @return array<string, string>
     */
    public function readableAnswers(?string $locale = null): array
    {
        $quiz = collect($this->landing?->blocks ?? [])->firstWhere('type', 'quiz');
        $steps = QuizBlock::steps($quiz['data'] ?? []);
        $texts = $quiz['text'][$locale ?? $this->locale] ?? $quiz['text']['hu'] ?? [];

        $readable = [];
        foreach ($this->answers ?? [] as $key => $values) {
            $index = collect($steps)->search(fn (array $step) => ($step['key'] ?? null) === $key);
            $question = $index === false ? $key : ($texts['steps'][$index]['question'] ?? $key);

            $labels = array_map(function (string $value) use ($steps, $texts, $index) {
                if ($index === false) {
                    return $value;
                }
                $position = collect($steps[$index]['options'] ?? [])->search(fn (array $option) => ($option['key'] ?? null) === $value);

                return $position === false ? $value : ($texts['steps'][$index]['options'][$position]['label'] ?? $value);
            }, (array) $values);

            $readable[$question] = implode(', ', $labels);
        }

        return $readable;
    }
}
