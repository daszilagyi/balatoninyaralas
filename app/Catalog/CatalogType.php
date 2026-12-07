<?php

namespace App\Catalog;

use App\Landing\Field;
use Filament\Support\Contracts\HasLabel;

/**
 * A katalógus tételtípusai: amit ajánlunk (szállás) és amiből a nyaralásterv
 * épül (program). A mezők ugyanazzal a Field-rendszerrel írhatók le, mint a
 * landing-blokkok: „data” = nyelvfüggetlen adatok, „text.{nyelv}” = szövegek.
 */
enum CatalogType: string implements HasLabel
{
    case Accommodation = 'szallas';
    case Program = 'program';

    /** @var list<string> Kinek szól (a kvíz utazótársaság-kérdéséhez igazítva). */
    public const AUDIENCES = ['kisgyerek', 'iskolas', 'kamasz', 'par', 'nagycsalad', 'barati', 'kutyas'];

    /** @var list<string> Érdeklődés / jelleg. */
    public const INTERESTS = ['pihenes', 'gyerekprogram', 'aktiv', 'kultura', 'gasztro', 'kenyelem', 'viz'];

    /** @var list<string> Napszakok a nyaralástervben. */
    public const SLOTS = ['delelott', 'delutan', 'este'];

    public function getLabel(): string
    {
        return match ($this) {
            self::Accommodation => 'Szállástípus',
            self::Program => 'Program',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Accommodation => 'Egy foglalható szállástípus (mobilház, parcella, sátorhely): férőhely, felszereltség, kinek ajánljuk, árinformáció szövegesen, foglalási link, képek. Ezt ajánlja a landing a kitöltés után.',
            self::Program => 'Egy program a környéken (strand, kirándulás, étterem, múzeum, esti program…): távolság a kempingtől, napszakok, kinek szól, esős napra jó-e, szezon. Ebből épül a napról napra nyaralásterv.',
        };
    }

    /**
     * Nyelvfüggetlen adatok.
     *
     * @return array<string, Field>
     */
    public function dataFields(): array
    {
        return match ($this) {
            self::Accommodation => [
                'kind' => Field::choice('Fajta', ['mobilhaz', 'parcella', 'satorhely'], 'mobilhaz'),
                'capacity_min' => Field::number('Férőhely legalább (fő)', 1, 20),
                'capacity_max' => Field::number('Férőhely legfeljebb (fő)', 1, 20, required: true),
                'bedrooms' => Field::number('Hálószobák száma', 0, 6),
                'area_m2' => Field::number('Alapterület (m²)', 0, 500),
                'audiences' => Field::choices('Kinek ajánljuk', self::AUDIENCES, required: true),
                'features' => Field::choices('Jellemzők', ['vizpart', 'tora_nezo', 'csendes', 'medence_kozel', 'klima', 'mosogatogep', 'akadalymentes', 'kutya_hozhato', 'kedvezo_ar', 'premium']),
                'booking_url' => Field::link('Foglalási link'),
                'images' => Field::list('Képek', ['image' => Field::image('Kép', required: true)], maxItems: 8),
                'sort' => Field::number('Sorrend (kisebb elöl)', 0, 999),
            ],
            self::Program => [
                'place' => Field::text('Helyszín (település, hely neve)', 80, required: true),
                'distance_km' => Field::number('Távolság a kempingtől (km)', 0, 200, required: true),
                'slots' => Field::choices('Napszakok', self::SLOTS, required: true),
                'duration_hours' => Field::number('Időtartam (óra, kb.)', 1, 12),
                'audiences' => Field::choices('Kinek szól', self::AUDIENCES, required: true),
                'interests' => Field::choices('Jelleg', self::INTERESTS, required: true),
                'indoor' => Field::toggle('Fedett, esős napra is jó'),
                'dogs' => Field::toggle('Kutyával látogatható'),
                'season' => Field::choice('Szezon', ['egesz_ev', 'aprilis_oktober', 'medenceszezon', 'foszezon'], 'aprilis_oktober'),
                'repeatable' => Field::toggle('Többször is betehető a tervbe'),
                'price_level' => Field::choice('Ár', ['ingyenes', 'olcso', 'kozepes', 'draga'], 'kozepes'),
                'image' => Field::image('Kép'),
            ],
        };
    }

    /**
     * Nyelvenkénti szövegek.
     *
     * @return array<string, Field>
     */
    public function textFields(): array
    {
        return match ($this) {
            self::Accommodation => [
                'name' => Field::text('Név', 60, required: true),
                'summary' => Field::text('Egymondatos jellemzés', 200, required: true),
                'description' => Field::textarea('Leírás', 1200),
                'location' => Field::text('Elhelyezkedés a kempingben', 160),
                'equipment' => Field::textarea('Felszereltség', 600),
                'price_info' => Field::textarea('Árinformáció (szövegesen)', 400),
                'discounts' => Field::textarea('Kedvezmények', 400),
            ],
            self::Program => [
                'name' => Field::text('Név', 80, required: true),
                'description' => Field::textarea('Leírás (mit csinálunk ott)', 400, required: true),
                'tip' => Field::text('Tipp (pl. mikor érdemes menni)', 200),
                'opening' => Field::text('Nyitvatartás / menetrend röviden', 200),
            ],
        };
    }

    /**
     * A típus leírása a `szabalyok` sémához.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return [
            'tipus' => $this->value,
            'nev' => $this->getLabel(),
            'leiras' => $this->description(),
            'data' => array_map(fn (Field $field) => $field->describe(), $this->dataFields()),
            'text' => array_map(fn (Field $field) => $field->describe(), $this->textFields()),
        ];
    }
}
