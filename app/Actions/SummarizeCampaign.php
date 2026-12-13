<?php

namespace App\Actions;

use App\Enums\NewsletterStatus;
use App\Landing\Blocks\QuizBlock;
use App\Landing\HtmlLanding;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Support\MailerLite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Kampány-összesítő landingenként egy időszakra: kitöltések száma (és az előző, ugyanilyen
 * hosszú időszaké), napi bontás, visszahívás- és marketing-hozzájárulás-arány, státuszok,
 * szegmensek, eredmények, válaszeloszlás, forrás (UTM), nyelv.
 *
 * **Személyes adatot nem ad ki**: név, e-mail, telefon, üzenet nem kerül bele; a hosszú
 * szabad szöveges válaszok csak darabszámként szerepelnek.
 */
class SummarizeCampaign
{
    /** Ennél hosszabb válasz szabad szövegnek számít, a tartalma nem jelenik meg. */
    public const MAX_SHOWN_ANSWER = 60;

    /** Egy kérdésnél ennyi leggyakoribb válasz jelenik meg. */
    public const TOP_ANSWERS = 12;

    /**
     * @return array<string, mixed>
     */
    public function handle(?Landing $landing, Carbon $from, Carbon $until, bool $includeTests = false): array
    {
        $length = $from->diffInSeconds($until);
        $previousFrom = $from->copy()->subSeconds($length);

        $submissions = $this->query($landing, $from, $until, $includeTests)->get();
        $previous = $this->query($landing, $previousFrom, $from, $includeTests)
            ->select('landing_id')->selectRaw('count(*) as aggregate')
            ->groupBy('landing_id')
            ->pluck('aggregate', 'landing_id');
        $tests = $includeTests ? 0 : LandingSubmission::query()
            ->where('is_test', true)
            ->whereBetween('created_at', [$from, $until])
            ->when($landing, fn ($query) => $query->where('landing_id', $landing->getKey()))
            ->count();

        $landings = $landing !== null
            ? collect([$landing])
            : Landing::query()->whereIn('id', $submissions->pluck('landing_id')->merge($previous->keys())->unique()->filter())->get();

        $perLanding = $landings
            ->map(fn (Landing $item) => $this->landingSummary(
                $item,
                $submissions->where('landing_id', $item->getKey()),
                (int) ($previous[$item->getKey()] ?? 0),
                $from->diffInDays($until) <= 31,
            ))
            ->sortByDesc('kitoltesek')
            ->values()
            ->all();

        return [
            'idoszak' => [
                'tol' => $from->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                'ig' => $until->copy()->subSecond()->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            ],
            'osszesen' => [
                'kitoltesek' => $submissions->count(),
                'elozo_idoszak' => (int) $previous->sum(),
                'visszahivast_ker' => $submissions->where('callback_requested', true)->count(),
            ],
            'hirlevel_kapcsolat' => MailerLite::brands() === [] ? 'nincs beállítva' : 'beállítva (MailerLite)',
            'landingek' => $perLanding,
            'tesztkitoltesek_kihagyva' => $tests,
            'megjegyzes' => 'A megtekintéseket még nem mérjük, ezért konverziós arány nincs; az „elozo_idoszak” az ugyanilyen hosszú megelőző időszak kitöltéseinek száma. Személyes adat (név, e-mail, telefon, üzenet) nincs az összesítőben.',
        ];
    }

    private function query(?Landing $landing, Carbon $from, Carbon $until, bool $includeTests): Builder
    {
        return LandingSubmission::query()
            ->select(['id', 'landing_id', 'locale', 'answers', 'segment', 'score', 'result_key', 'status', 'callback_requested', 'consents', 'marketing_withdrawn_at', 'newsletter_status', 'plan_send_at', 'plan_sent_at', 'utm', 'is_test', 'created_at'])
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $until)
            ->when(! $includeTests, fn ($query) => $query->where('is_test', false))
            ->when($landing, fn ($query) => $query->where('landing_id', $landing->getKey()));
    }

    /**
     * @param  Collection<int, LandingSubmission>  $rows
     * @return array<string, mixed>
     */
    private function landingSummary(Landing $landing, Collection $rows, int $previous, bool $daily): array
    {
        $count = $rows->count();
        $percent = fn (int $part) => $count === 0 ? 0 : (int) round($part / $count * 100);
        $callbacks = $rows->where('callback_requested', true)->count();
        $marketing = $rows->filter(fn (LandingSubmission $row) => $row->hasMarketingConsent())->count();
        $scores = $rows->pluck('score')->filter(fn ($score) => $score !== null);

        return array_filter([
            'id' => $landing->getKey(),
            'cim' => $landing->adminTitle(),
            'tipus' => HtmlLanding::isHtml($landing->workingCopy()) ? 'saját HTML' : 'blokkos',
            'kitoltesek' => $count,
            'elozo_idoszak' => $previous,
            'napi' => $daily ? $this->counts($rows->map(fn (LandingSubmission $row) => $row->created_at->timezone(config('app.timezone'))->format('Y-m-d')), sortByKey: true) : null,
            'hetente' => $daily ? null : $this->counts($rows->map(fn (LandingSubmission $row) => $row->created_at->timezone(config('app.timezone'))->startOfWeek()->format('Y-m-d').' hete'), sortByKey: true),
            'visszahivast_ker' => ['db' => $callbacks, 'arany_szazalek' => $percent($callbacks)],
            'marketing_hozzajarulas' => ['db' => $marketing, 'arany_szazalek' => $percent($marketing)],
            'hirlevel_lista' => MailerLite::forBrand($landing->brand) === null ? null : $this->newsletter($rows),
            'programterv_pdf' => $landing->setting('plan_pdf') ? ['elkuldve' => $rows->whereNotNull('plan_sent_at')->count(), 'idozitve' => $rows->whereNotNull('plan_send_at')->count()] : null,
            'allapotok' => $this->counts($rows->map(fn (LandingSubmission $row) => $row->status->getLabel())),
            'szegmensek' => $this->counts($rows->pluck('segment')),
            'eredmenyek' => $this->counts($rows->pluck('result_key')),
            'pontszam' => $scores->isEmpty() ? null : ['atlag' => (int) round($scores->avg()), 'min' => $scores->min(), 'max' => $scores->max()],
            'valaszok' => $count === 0 ? null : $this->answers($landing, $rows),
            'forras' => array_filter([
                'utm_source' => $this->counts($rows->map(fn (LandingSubmission $row) => $row->utm['utm_source'] ?? null)),
                'utm_campaign' => $this->counts($rows->map(fn (LandingSubmission $row) => $row->utm['utm_campaign'] ?? null)),
            ]) ?: null,
            'nyelvek' => $this->counts($rows->pluck('locale')),
        ], fn (mixed $value) => $value !== null && $value !== []);
    }

    /**
     * A hírlevélre feliratkozottak átadása a MailerLite-nak.
     *
     * @param  Collection<int, LandingSubmission>  $rows
     * @return array{atadva: int, varakozik: int, nem_adhato_at: int}
     */
    private function newsletter(Collection $rows): array
    {
        $rows = $rows->filter(fn (LandingSubmission $row) => ! $row->is_test && $row->hasMarketingConsent());
        $synced = $rows->where('newsletter_status', NewsletterStatus::Synced)->count();
        $rejected = $rows->where('newsletter_status', NewsletterStatus::Rejected)->count();

        return ['atadva' => $synced, 'varakozik' => $rows->count() - $synced - $rejected, 'nem_adhato_at' => $rejected];
    }

    /**
     * Válaszeloszlás kérdésenként, a kvíz feliratai szerint (saját HTML-nél a kulcsokkal).
     *
     * @param  Collection<int, LandingSubmission>  $rows
     * @return array<string, array<string, int>>
     */
    private function answers(Landing $landing, Collection $rows): array
    {
        $quiz = collect($landing->blocks ?? [])->firstWhere('type', 'quiz');
        $steps = QuizBlock::steps($quiz['data'] ?? []);
        $texts = $quiz['text']['hu'] ?? [];

        $questions = [];
        $options = [];
        foreach ($steps as $index => $step) {
            $questions[$step['key']] = $texts['steps'][$index]['question'] ?? $step['key'];
            foreach ($step['options'] ?? [] as $position => $option) {
                $options[$step['key']][$option['key']] = $texts['steps'][$index]['options'][$position]['label'] ?? $option['key'];
            }
        }

        $distribution = [];
        foreach ($rows as $row) {
            foreach ($row->answers ?? [] as $key => $values) {
                foreach ((array) $values as $value) {
                    $value = (string) $value;
                    $label = $options[$key][$value] ?? (mb_strlen($value) > self::MAX_SHOWN_ANSWER ? '(szabad szöveges válasz)' : $value);
                    $question = $questions[$key] ?? $key;
                    $distribution[$question][$label] = ($distribution[$question][$label] ?? 0) + 1;
                }
            }
        }

        return array_map(function (array $counts) {
            arsort($counts);

            return array_slice($counts, 0, self::TOP_ANSWERS, true);
        }, $distribution);
    }

    /**
     * @param  Collection<int, mixed>  $values
     * @return array<string, int>
     */
    private function counts(Collection $values, bool $sortByKey = false): array
    {
        $counts = $values->filter(fn (mixed $value) => $value !== null && $value !== '')->countBy()->all();
        $sortByKey ? ksort($counts) : arsort($counts);

        return $counts;
    }
}
