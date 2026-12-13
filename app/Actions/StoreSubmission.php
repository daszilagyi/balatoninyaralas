<?php

namespace App\Actions;

use App\Enums\RevisionEvent;
use App\Jobs\SubscribeToNewsletter;
use App\Landing\Blocks\FormBlock;
use App\Landing\Blocks\QuizBlock;
use App\Landing\HtmlLanding;
use App\Landing\ResultPayload;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Support\MailerLite;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Egy landing-kitöltés ellenőrzése és tárolása.
 *
 * - Élő kitöltésnél a landing **aktuális élő** változata szerint ellenőriz (ismeretlen
 *   kérdés- vagy válaszkulcs → elutasítás); tesztkitöltésnél (előnézet) a munkapéldány szerint.
 * - A hibaüzenetek a látogató nyelvén jönnek (lang/<nyelv>.json).
 * - Saját HTML-es landingnél a válaszok szabad szerkezetűek (kulcs → szöveg vagy szöveglista,
 *   méretkorláttal), az eredményt (szegmens, pont, eredmény, terv) maga az oldal számolja.
 * - Csapdamező kitöltésekor nem tárol, de sikert mutat (a robot ne tanuljon belőle).
 */
class StoreSubmission
{
    public function __construct(private SendSubmissionMails $sendMails) {}

    /** @var array<string, mixed>|null Az utolsó kitöltés eredménye a látogatónak (ResultPayload), ha az oldalon van eredményblokk. */
    public ?array $result = null;

    public const UTM_FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    /** A mezők feliratai (felületi szövegek, a lang-fájlokban fordítva). */
    public const FIELD_LABELS = [
        'first_name' => 'Keresztnév',
        'email' => 'E-mail-cím',
        'phone' => 'Telefonszám',
        'party_size' => 'Hányan érkeztek?',
        'arrival_date' => 'Tervezett érkezés',
        'message' => 'Üzenet',
        'result_summary' => 'Eredmény',
        'plan' => 'Terv',
    ];

    /** Saját HTML-es landing: legfeljebb ennyi válasz, válaszonként ennyi elem, elemenként ennyi karakter. */
    public const MAX_FREE_ANSWERS = 40;

    public const MAX_FREE_VALUES = 20;

    public const MAX_FREE_LENGTH = 300;

    /** A terv legfeljebb ennyi sor (pl. naponként egy), soronként ennyi karakter. */
    public const MAX_PLAN_LINES = 31;

    public const MAX_PLAN_LINE = 500;

    /** Az oldalról átírt terv miatt ennyiszer mehet ki legfeljebb ugyanannak a vendégnek. */
    private const MAX_PLAN_SENDS = 3;

    /**
     * @param  array<string, mixed>  $input
     * @return LandingSubmission|null null, ha a csapdamező ki volt töltve
     *
     * @throws ValidationException
     * @throws NotFoundHttpException ha a landing ezen a nyelven nem fogad kitöltést
     */
    public function handle(Landing $landing, array $input): ?LandingSubmission
    {
        $isTest = $landing->isValidTestToken($input['test_token'] ?? null);
        $locale = is_string($input['locale'] ?? null) ? $input['locale'] : '';

        $data = $isTest ? $landing->workingCopy() : $landing->liveData();
        $available = $isTest
            ? Landing::isComplete($data, $locale)
            : $landing->isLiveIn($locale);

        $isHtml = HtmlLanding::isHtml($data);
        $form = $isHtml
            ? ['data' => ['callback' => true, 'marketing' => true]]
            : collect($data['blocks'] ?? [])->firstWhere('type', 'form');
        if (! $available || $form === null) {
            throw new NotFoundHttpException;
        }

        if (filled($input['website'] ?? null)) {
            return null;
        }

        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            $fields = $isHtml ? HtmlLanding::FORM_FIELDS : FormBlock::fields($form['data'] ?? []);
            $quiz = $isHtml ? null : collect($data['blocks'])->firstWhere('type', 'quiz');
            $valid = $this->validate($input, $fields, $quiz, $isHtml);
        } finally {
            App::setLocale($previous);
        }

        // Szabálymotor: a szerver dönt az eredményről és az ajánlott szállásról.
        $evaluated = $isHtml ? null : ResultPayload::evaluate($data, $valid['answers'] ?? []);
        $this->result = $evaluated === null ? null : ResultPayload::build($evaluated['block'], $evaluated['outcome'], $locale);

        if ($isHtml && ! $isTest && ($existing = $this->recentSubmission($landing, $valid)) !== null) {
            return $this->complete($existing, $valid);
        }

        $consentAt = now()->toIso8601String();
        $version = (string) config('site.consent_version');

        $submission = new LandingSubmission;
        $submission->forceFill([
            'landing_id' => $landing->getKey(),
            'landing_revision_id' => $isTest ? null : $landing->revisions()->where('event', RevisionEvent::Published)->value('id'),
            'locale' => $locale,
            'answers' => $valid['answers'],
            'name' => $valid['first_name'] ?? null,
            'email' => mb_strtolower($valid['email']),
            'email_hash' => LandingSubmission::emailHash($valid['email']),
            'phone' => $valid['phone'] ?? null,
            'details' => array_filter(Arr::only($valid, ['party_size', 'arrival_date', 'message', 'result_summary', 'plan']), fn ($value) => filled($value)) ?: null,
            'consents' => [
                'privacy' => ['at' => $consentAt, 'version' => $version],
                'marketing' => ($form['data']['marketing'] ?? true) && ($valid['consent_marketing'] ?? false)
                    ? ['at' => $consentAt, 'version' => $version]
                    : null,
            ],
            'callback_requested' => ($form['data']['callback'] ?? false) && ($valid['callback'] ?? false),
            'segment' => $valid['segment'] ?? null,
            'score' => $valid['score'] ?? null,
            'result_key' => $isHtml ? ($valid['result_key'] ?? null) : ($evaluated['outcome']['key'] ?? null),
            'utm' => array_filter(Arr::only($valid, self::UTM_FIELDS), fn ($value) => filled($value)) ?: null,
            'is_test' => $isTest,
            'plan_send_at' => ! $isTest && filled($valid['plan'] ?? null) ? $landing->planSendAt() : null,
        ])->save();

        // Tesztkitöltés (előnézet) nem küld levelet, és nem kerül a hírlevéllistára.
        if (! $isTest) {
            $this->sendMails->handle($submission);

            $this->subscribe($submission);
        }

        return $submission;
    }

    private function subscribe(LandingSubmission $submission): void
    {
        if ($submission->hasMarketingConsent() && MailerLite::forBrand($submission->landing?->brand) !== null) {
            SubscribeToNewsletter::dispatch($submission);
        }
    }

    /**
     * Ugyanaz a vendég ugyanezekkel a válaszokkal az elmúlt egy napban: az oldal a terv
     * megjelenése után is küldhet (utólagos visszahívás-kérés, átírt terv), ez nem új lead.
     * Eltérő telefonszámnál új lead készül, a meglévő adatot nem írjuk felül.
     *
     * @param  array<string, mixed>  $valid
     */
    private function recentSubmission(Landing $landing, array $valid): ?LandingSubmission
    {
        $latest = LandingSubmission::query()
            ->where('landing_id', $landing->getKey())
            ->where('email_hash', LandingSubmission::emailHash($valid['email']))
            ->where('is_test', false)
            ->where('created_at', '>=', now()->subDay())
            ->latest('id')
            ->first();

        // Laza összehasonlítás: a MySQL a JSON kulcsait átrendezi.
        return $latest !== null
            && ($latest->answers ?? []) == ($valid['answers'] ?? [])
            && (blank($valid['phone'] ?? null) || blank($latest->phone) || $latest->phone === $valid['phone'])
                ? $latest
                : null;
    }

    /**
     * A meglévő lead kiegészítése. Az értékesítés csak új visszahívás-kérésről kap levelet;
     * a már elküldött tervet csak akkor küldjük újra, ha megváltozott (legfeljebb háromszor).
     *
     * @param  array<string, mixed>  $valid
     */
    private function complete(LandingSubmission $submission, array $valid): LandingSubmission
    {
        $newCallback = ($valid['callback'] ?? false) && ! $submission->callback_requested;
        $details = array_filter(Arr::only($valid, ['party_size', 'arrival_date', 'message', 'result_summary', 'plan']), fn ($value) => filled($value));
        $planChanged = isset($details['plan']) && $details['plan'] !== ($submission->details['plan'] ?? null);

        $submission->forceFill([
            'details' => [...($submission->details ?? []), ...$details] ?: null,
            'phone' => $submission->phone ?: ($valid['phone'] ?? null),
            'callback_requested' => $submission->callback_requested || $newCallback,
        ]);

        if ($planChanged && $submission->plan_sent_at !== null && $submission->plan_send_at === null && $submission->plan_sends < self::MAX_PLAN_SENDS) {
            $submission->plan_send_at = now();
        }

        $newConsent = ($valid['consent_marketing'] ?? false) && ! $submission->hasMarketingConsent();
        if ($newConsent) {
            $submission->forceFill([
                'consents' => [...$submission->consents, 'marketing' => ['at' => now()->toIso8601String(), 'version' => (string) config('site.consent_version')]],
                'marketing_withdrawn_at' => null,
                'newsletter_status' => null,
            ]);
        }

        $submission->save();

        if ($newCallback) {
            $this->sendMails->notifySales($submission);
        }
        if ($newConsent) {
            $this->subscribe($submission);
        }

        return $submission;
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, bool>  $fields
     * @param  array<string, mixed>|null  $quiz
     * @return array<string, mixed>
     */
    private function validate(array $input, array $fields, ?array $quiz, bool $isHtml = false): array
    {
        $rules = [
            'consent_privacy' => ['accepted'],
            'consent_marketing' => ['nullable', 'boolean'],
            'callback' => ['nullable', 'boolean'],
        ];
        foreach (self::UTM_FIELDS as $utm) {
            $rules[$utm] = ['nullable', 'string', 'max:100'];
        }

        if ($isHtml) {
            $rules += [
                'segment' => ['nullable', 'string', 'max:60'],
                'score' => ['nullable', 'integer', 'between:-100000,100000'],
                'result_key' => ['nullable', 'string', 'max:60'],
                'result_summary' => ['nullable', 'string', 'max:500'],
                'plan' => ['nullable', 'array', 'list', 'max:'.self::MAX_PLAN_LINES],
                'plan.*' => ['string', 'max:'.self::MAX_PLAN_LINE],
            ];
        }

        foreach ($fields as $name => $required) {
            $rules[$name] = [
                $required ? 'required' : 'nullable',
                ...match ($name) {
                    'email' => ['string', 'email:rfc', 'max:254'],
                    'first_name' => ['string', 'max:100'],
                    'phone' => ['string', 'max:40', 'regex:/^[0-9 +()\/.-]{6,40}$/'],
                    'party_size' => ['integer', 'between:1,30'],
                    'arrival_date' => ['date_format:Y-m-d', 'after_or_equal:today'],
                    'message' => ['string', 'max:2000'],
                },
            ];
        }

        $validator = Validator::make($input, $rules, [
            'required' => __('Ezt a mezőt ki kell tölteni.'),
            'consent_privacy.accepted' => __('A küldéshez el kell fogadnod az adatkezelést.'),
            'email' => __('Adj meg egy érvényes e-mail-címet.'),
            'max' => __('Ez túl hosszú.'),
            'regex' => __('Adj meg egy érvényes telefonszámot.'),
            'integer' => __('Adj meg egy számot 1 és 30 között.'),
            'between' => __('Adj meg egy számot 1 és 30 között.'),
            'date_format' => __('Adj meg egy érvényes dátumot.'),
            'after_or_equal' => __('Az érkezés nem lehet a múltban.'),
            'string' => __('Érvénytelen érték.'),
            'boolean' => __('Érvénytelen érték.'),
            'array' => __('Érvénytelen érték.'),
            'list' => __('Érvénytelen érték.'),
            'score.between' => __('Érvénytelen érték.'),
            'score.integer' => __('Érvénytelen érték.'),
            'plan.max' => __('Ez túl hosszú.'),
        ]);

        $answers = [];
        $validator->after(function ($validator) use ($input, $quiz, $isHtml, &$answers) {
            $answers = $isHtml
                ? $this->freeAnswers($input['answers'] ?? null, $validator->errors())
                : $this->answers($input['answers'] ?? null, $quiz, $validator->errors());
        });

        $valid = $validator->validate();
        if (isset($valid['party_size'])) {
            $valid['party_size'] = (int) $valid['party_size'];
        }
        if (isset($valid['score'])) {
            $valid['score'] = (int) $valid['score'];
        }
        $valid['answers'] = $answers ?: null;

        return $valid;
    }

    /**
     * Saját HTML-es landing válaszai: kulcs (kisbetű, szám, aláhúzás) → szöveg vagy szöveglista.
     *
     * @return array<string, string|list<string>>
     */
    private function freeAnswers(mixed $input, MessageBag $errors): array
    {
        if ($input === null || $input === []) {
            return [];
        }

        $valid = is_array($input) && ! array_is_list($input) && count($input) <= self::MAX_FREE_ANSWERS;
        $answers = [];

        foreach ($valid ? $input : [] as $key => $value) {
            $values = is_array($value) ? $value : [$value];
            $valid = preg_match('/^[a-z][a-z0-9_]{0,59}$/', (string) $key) === 1
                && array_is_list($values)
                && count($values) <= self::MAX_FREE_VALUES
                && array_filter($values, fn (mixed $item) => ! (is_string($item) || is_int($item) || is_float($item)) || mb_strlen((string) $item) > self::MAX_FREE_LENGTH) === [];

            if (! $valid) {
                break;
            }

            $values = array_map(fn (mixed $item) => trim((string) $item), $values);
            $answers[$key] = is_array($value) ? $values : $values[0];
        }

        if (! $valid) {
            $errors->add('answers', __('A válaszok formátuma hibás.'));

            return [];
        }

        return $answers;
    }

    /**
     * A kvízválaszok ellenőrzése a kvíz szerkezete szerint.
     *
     * @param  array<string, mixed>|null  $quiz
     * @return array<string, string|list<string>>
     */
    private function answers(mixed $input, ?array $quiz, MessageBag $errors): array
    {
        $steps = QuizBlock::steps($quiz['data'] ?? []);

        if ($input === null || $input === []) {
            $input = [];
        } elseif (! is_array($input)) {
            $errors->add('answers', __('A válaszok formátuma hibás.'));

            return [];
        }

        $known = array_column($steps, 'key');
        foreach (array_keys($input) as $key) {
            if (! in_array($key, $known, true)) {
                $errors->add('answers', __('Ismeretlen kérdésre érkezett válasz. Frissítsd az oldalt, és próbáld újra.'));

                return [];
            }
        }

        $texts = $quiz['text'][App::getLocale()]['steps'] ?? [];
        $answers = [];

        foreach ($steps as $index => $step) {
            $key = $step['key'];
            $options = array_column($step['options'] ?? [], 'key');
            $value = $input[$key] ?? null;
            $question = $texts[$index]['question'] ?? $key;

            if ($value === null || $value === '' || $value === []) {
                $errors->add("answers.{$key}", __('Válaszolj erre a kérdésre: :question', ['question' => $question]));

                continue;
            }

            $multi = ($step['multi'] ?? false) === true;
            $values = $multi ? $value : [$value];

            $invalid = ! is_array($values)
                || ! array_is_list($values)
                || array_filter($values, fn (mixed $item) => ! is_string($item)) !== []
                || array_diff($values, $options) !== []
                || count($values) !== count(array_unique($values))
                || ($multi && is_int($step['max'] ?? null) && count($values) > $step['max']);

            if ($invalid || (! $multi && ! is_string($value))) {
                $errors->add("answers.{$key}", __('Érvénytelen válasz erre a kérdésre: :question', ['question' => $question]));

                continue;
            }

            $answers[$key] = $multi ? array_values($values) : $value;
        }

        return $answers;
    }
}
