<?php

namespace App\Actions;

use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Support\Site;
use Illuminate\Support\Carbon;

/**
 * Egy landing leadjei személyes adatokkal (név, e-mail, telefon) és olvasható
 * válaszokkal, táblázatba (Excel) és elemzéshez. Csak a `leadek_lista` MCP-eszköz
 * hívja, külön joggal (User::canReadLeadsViaMcp); minden hívás naplózva.
 *
 * A válaszok a magyar kérdés- és válaszfeliratokkal jönnek, hogy a különböző nyelvű
 * kitöltések egy oszlopba kerüljenek. A programterv szövege nem része a listának.
 */
class ListLeads
{
    /** Egy lekérésben legfeljebb ennyi lead jön (a régebbiek előbb). */
    public const MAX_ROWS = 2000;

    /**
     * @return array{landing: array<string, mixed>, idoszak: array{tol: string, ig: string}, db: int, csonkolva: bool, leadek: list<array<string, mixed>>, figyelem: string}
     */
    public function handle(Landing $landing, Carbon $from, Carbon $until, bool $includeTests = false): array
    {
        $timezone = (string) config('app.timezone');

        $rows = LandingSubmission::query()
            ->where('landing_id', $landing->getKey())
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $until)
            ->when(! $includeTests, fn ($query) => $query->where('is_test', false))
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::MAX_ROWS + 1)
            ->get();

        $truncated = $rows->count() > self::MAX_ROWS;
        $rows = $rows->take(self::MAX_ROWS)->each->setRelation('landing', $landing);

        return [
            'landing' => array_filter([
                'id' => $landing->getKey(),
                'cim' => $landing->adminTitle(),
                'elo_cim' => $landing->liveUrl(Site::defaultLocale()),
            ]),
            'idoszak' => [
                'tol' => $from->copy()->timezone($timezone)->format('Y-m-d'),
                'ig' => $until->copy()->subSecond()->timezone($timezone)->format('Y-m-d'),
            ],
            'db' => $rows->count(),
            'csonkolva' => $truncated,
            'leadek' => $rows->map(fn (LandingSubmission $row) => $this->row($row, $timezone, $includeTests))->values()->all(),
            'figyelem' => 'Személyes adatok (GDPR). Csak a felhasználó által kért táblázathoz és elemzéshez használd; ne tedd nyilvános oldalra, landingre vagy megosztott linkre. Elemzésben, grafikonon név és e-mail ne szerepeljen, csak összesített számok.'
                .($truncated ? ' A lista csonka: legfeljebb '.self::MAX_ROWS.' lead fér egy lekérésbe, kérj rövidebb időszakot („tol”/„ig”) a többihez.' : ''),
        ];
    }

    /**
     * Minden sorban ugyanazok a mezők (üresen null), hogy táblázatba tehetők legyenek.
     *
     * @return array<string, mixed>
     */
    private function row(LandingSubmission $row, string $timezone, bool $withTestFlag): array
    {
        $details = $row->details ?? [];

        $columns = [
            'datum' => $row->created_at->copy()->timezone($timezone)->format('Y-m-d H:i'),
            'nev' => $row->name,
            'email' => $row->email,
            'telefon' => $row->phone,
            'nyelv' => $row->locale,
            'letszam' => $details['party_size'] ?? null,
            'erkezes' => $details['arrival_date'] ?? null,
            'valaszok' => $row->readableAnswers(Site::defaultLocale()),
            'eredmeny' => $details['result_summary'] ?? $row->result_key,
            'szegmens' => $row->segment,
            'pontszam' => $row->score,
            'megjegyzes' => $details['message'] ?? null,
            'visszahivast_ker' => $row->callback_requested,
            'hirlevelet_ker' => $row->hasMarketingConsent(),
            'allapot' => $row->status->getLabel(),
            'forras' => $row->utm['utm_source'] ?? null,
            'kampany' => $row->utm['utm_campaign'] ?? null,
        ];

        return $withTestFlag ? [...$columns, 'teszt' => $row->is_test] : $columns;
    }
}
