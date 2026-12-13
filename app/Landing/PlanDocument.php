<?php

namespace App\Landing;

use App\Catalog\CatalogType;
use App\Models\CatalogItem;
use App\Models\LandingSubmission;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;

/**
 * A vendég programterve PDF-ben, egy előre megírt sablonból (resources/views/pdf/plan.blade.php).
 *
 * A beküldött terv sorai („1. nap – délelőtt: Strand; délután: …”) adják a vázat. A programok
 * helyszíne, távolsága és leírása a katalógusból jön, név szerint; ami nincs (jóváhagyva) a
 * katalógusban, az csak a nevével szerepel. A beküldött szöveg adat: a sablon mindig kódolja.
 */
final class PlanDocument
{
    private const RAINY_DAY_IDEAS = 4;

    public static function pdf(LandingSubmission $submission): string
    {
        $previous = App::getLocale();
        App::setLocale($submission->locale);

        try {
            return Pdf::loadView('pdf.plan', self::data($submission))
                ->setPaper('a4')
                ->setOptions(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true])
                ->output();
        } finally {
            App::setLocale($previous);
        }
    }

    public static function filename(LandingSubmission $submission): string
    {
        return Str::slug(__('Balatoni programterv', locale: $submission->locale)).'.pdf';
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(LandingSubmission $submission): array
    {
        $locale = $submission->locale;
        $programs = CatalogItem::query()->usable()->where('type', CatalogType::Program)->get()
            ->filter(fn (CatalogItem $item) => $item->missing($locale) === []);
        $byName = $programs->keyBy(fn (CatalogItem $item) => self::normalize($item->name($locale)));

        $days = array_map(fn (string $line) => self::day($line, $byName, $locale), array_values((array) ($submission->details['plan'] ?? [])));
        $used = collect($days)->flatMap(fn (array $day) => array_column($day['items'], 'name'))->all();

        return [
            'name' => $submission->name,
            'days' => $days,
            'rainy' => self::rainyDayIdeas($programs, $submission, $used),
            'accommodation' => self::accommodation($submission),
            'resultSummary' => $submission->details['result_summary'] ?? null,
            'brand' => (array) config('site.brands.'.($submission->landing?->brand ?? config('site.default_brand')), []),
            'locale' => $locale,
        ];
    }

    /**
     * @param  Collection<string, CatalogItem>  $programs
     * @return array{title: ?string, items: list<array<string, mixed>>}
     */
    private static function day(string $line, Collection $programs, string $locale): array
    {
        $parts = preg_split('/\s+[–-]\s+/u', $line, 2);
        [$title, $body] = count($parts) === 2 ? $parts : [null, $line];

        $items = [];
        foreach (preg_split('/\s*;\s*/u', $body, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            $pair = preg_split('/:\s+/u', $entry, 2);
            [$slot, $name] = count($pair) === 2 ? $pair : [null, $entry];
            if (trim($name) === '') {
                continue;
            }

            $program = $programs->get(self::normalize($name));
            $items[] = ['slot' => $slot, ...($program === null ? ['name' => trim($name)] : self::program($program, $locale))];
        }

        return ['title' => $title, 'items' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    private static function program(CatalogItem $item, string $locale): array
    {
        return [
            'name' => $item->name($locale),
            'place' => $item->data['place'] ?? null,
            'distance' => (int) ($item->data['distance_km'] ?? 0),
            'description' => $item->text[$locale]['description'] ?? null,
            'tip' => $item->text[$locale]['tip'] ?? null,
        ];
    }

    /**
     * Fedett programok, amelyek nincsenek a tervben: előbb a társasághoz illők, aztán a közelebbiek.
     *
     * @param  Collection<int, CatalogItem>  $programs
     * @param  list<string>  $used
     * @return list<array<string, mixed>>
     */
    private static function rainyDayIdeas(Collection $programs, LandingSubmission $submission, array $used): array
    {
        $answers = collect($submission->answers ?? [])->flatten()->all();

        return $programs
            ->filter(fn (CatalogItem $item) => ($item->data['indoor'] ?? false) === true && ! in_array($item->name($submission->locale), $used, true))
            ->sortBy([
                fn (CatalogItem $a, CatalogItem $b) => self::matches($b, $answers) <=> self::matches($a, $answers),
                fn (CatalogItem $a, CatalogItem $b) => ($a->data['distance_km'] ?? 0) <=> ($b->data['distance_km'] ?? 0),
            ])
            ->take(self::RAINY_DAY_IDEAS)
            ->map(fn (CatalogItem $item) => self::program($item, $submission->locale))
            ->values()
            ->all();
    }

    /** @param  list<mixed>  $answers */
    private static function matches(CatalogItem $item, array $answers): int
    {
        return count(array_intersect([...($item->data['audiences'] ?? []), ...($item->data['interests'] ?? [])], $answers));
    }

    /**
     * Az ajánlott szállás a katalógusból: az eredmény kulcsa a tétel kulcsa, vagy a nevének
     * eleje (pl. „3_bedroom” → „3 Bedroom mobilház”). Árat szándékosan nem ad.
     *
     * @return array<string, ?string>|null
     */
    private static function accommodation(LandingSubmission $submission): ?array
    {
        $key = $submission->result_key;
        if (blank($key)) {
            return null;
        }

        $items = CatalogItem::query()->usable()->where('type', CatalogType::Accommodation)->get()
            ->filter(fn (CatalogItem $item) => $item->missing($submission->locale) === []);
        $item = $items->firstWhere('key', $key)
            ?? $items->first(fn (CatalogItem $item) => str_starts_with(Str::slug($item->name($submission->locale), '_').'_', Str::slug($key, '_').'_'));

        if ($item === null) {
            return null;
        }

        $text = $item->text[$submission->locale];

        return [
            'name' => $text['name'],
            'summary' => $text['summary'] ?? null,
            'location' => $text['location'] ?? null,
            'equipment' => $text['equipment'] ?? null,
            'booking_url' => $item->data['booking_url'] ?? null,
        ];
    }

    private static function normalize(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
    }
}
