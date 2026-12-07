<?php

use App\Catalog\CatalogType;
use App\Enums\ActorType;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\KatalogusJovahagyas;
use App\Mcp\Tools\KatalogusLista;
use App\Mcp\Tools\KatalogusMentes;
use App\Mcp\Tools\Szabalyok;
use App\Mcp\Tools\VerziokLista;
use App\Mcp\Tools\Visszaallitas;
use App\Models\CatalogItem;
use App\Models\Image;
use App\Models\User;

beforeEach(function () {
    config(['site.admin_emails' => ['tulajdonos@example.com']]);
    $this->owner = User::factory()->create(['email' => 'tulajdonos@example.com']);
});

/**
 * Egy teljes program-tétel a mentéshez.
 *
 * @return array<string, mixed>
 */
function programItem(string $key = 'tihanyi_apatsag'): array
{
    return [
        'kulcs' => $key,
        'tipus' => 'program',
        'data' => [
            'place' => 'Tihany',
            'distance_km' => 22,
            'slots' => ['delelott', 'delutan'],
            'audiences' => ['iskolas', 'par'],
            'interests' => ['kultura'],
            'indoor' => true,
            'season' => 'egesz_ev',
            'price_level' => 'olcso',
        ],
        'text' => [
            'hu' => ['name' => 'Tihanyi apátság', 'description' => 'Templom, kilátás a tóra és levendulás fagyi a faluban.'],
        ],
        'forras' => 'https://tihanyiapatsag.hu',
        'ellenorizve' => '2026-12-01',
    ];
}

describe('mentés', function () {
    it('új programot és szállást ment, és megmondja, mely nyelveken teljes', function () {
        $image = Image::factory()->create();
        $accommodation = [
            'kulcs' => 'beachview',
            'tipus' => 'szallas',
            'data' => ['kind' => 'mobilhaz', 'capacity_max' => 6, 'audiences' => ['kisgyerek', 'nagycsalad'], 'booking_url' => 'https://pelsocamping.hu/booking_new/?lang=hu', 'images' => [['image' => $image->id]]],
            'text' => ['hu' => ['name' => 'Beachview mobilház', 'summary' => 'Közvetlenül a vízparton.']],
        ];

        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, [
            'tetelek' => [programItem(), $accommodation],
            'jovahagyva' => true,
        ])->assertOk()->assertSee(['2 tétel mentve, jóváhagyva', '"teljes_nyelvek":["hu"]', '"hianyzik":{"en"']);

        $program = CatalogItem::query()->where('key', 'tihanyi_apatsag')->sole();
        expect($program->type)->toBe(CatalogType::Program)
            ->and($program->verified_at)->not->toBeNull()
            ->and($program->checked_at->toDateString())->toBe('2026-12-01')
            ->and($program->revisions()->sole()->actor_type)->toBe(ActorType::Mcp)
            ->and(CatalogItem::usable()->count())->toBe(2);
    });

    it('a Claude által gyűjtött adat jóváhagyásig rejtve marad', function () {
        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, ['tetelek' => [programItem()], 'jovahagyva' => false])
            ->assertOk()->assertSee('Jóváhagyásra vár');

        expect(CatalogItem::usable()->count())->toBe(0);

        LandingServer::actingAs($this->owner)->tool(KatalogusLista::class, ['csak_jovahagyasra_var' => true])
            ->assertSee(['tihanyi_apatsag', '"jovahagyva":false']);

        LandingServer::actingAs($this->owner)->tool(KatalogusJovahagyas::class, ['kulcsok' => ['tihanyi_apatsag']])
            ->assertOk()->assertSee('1 tétel jóváhagyva');

        expect(CatalogItem::usable()->count())->toBe(1);
    });

    it('módosításnál csak a megadott mezők változnak', function () {
        CatalogItem::factory()->create(['key' => 'strand']);

        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, [
            'tetelek' => [['kulcs' => 'strand', 'data' => ['distance_km' => 0], 'text' => ['hu' => ['tip' => 'Reggel még csendes.']]]],
            'jovahagyva' => true,
        ])->assertOk();

        $item = CatalogItem::query()->where('key', 'strand')->sole();
        expect($item->data['distance_km'])->toBe(0)
            ->and($item->data['place'])->toBe('Alsóörs')
            ->and($item->text['hu']['tip'])->toBe('Reggel még csendes.')
            ->and($item->text['hu']['name'])->toBe('Strandolás a kemping partján')
            ->and($item->text['en']['name'])->toBe('Beach time at the campsite');
    });

    it('hibánál mezőpontos magyar hibalistát ad, és semmit sem ment', function () {
        $bad = programItem('rossz');
        $bad['data']['slots'] = ['ejjel'];
        $bad['data']['distance_km'] = 'messze';
        $bad['text']['hu']['name'] = '<b>HTML</b>';

        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, [
            'tetelek' => [programItem(), $bad, ['kulcs' => 'uj_tetel', 'text' => ['hu' => ['name' => 'x']]], ['kulcs' => 'Rossz Kulcs']],
            'jovahagyva' => true,
        ])->assertHasErrors([
            'tetelek.1.data.slots', 'ismeretlen érték: ejjel',
            'tetelek.1.data.distance_km',
            'tetelek.1.text.hu.name', 'nem lehet HTML',
            'tetelek.2.tipus', 'új tételnél meg kell adni a típust',
            'tetelek.3.kulcs',
        ]);

        expect(CatalogItem::count())->toBe(0);
    });

    it('a szállás foglalási linkje csak engedélyezett oldalra mutathat, a kép létezzen', function () {
        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, [
            'tetelek' => [[
                'kulcs' => 'deluxe', 'tipus' => 'szallas',
                'data' => ['capacity_max' => 4, 'audiences' => ['par'], 'booking_url' => 'https://gonosz.example.com', 'images' => [['image' => 999]]],
                'text' => ['hu' => ['name' => 'Deluxe', 'summary' => 'x']],
            ]],
            'jovahagyva' => true,
        ])->assertHasErrors(['tetelek.0.data.booking_url', 'pelsocamping.hu', 'nincs 999 azonosítójú kép']);
    });

    it('a kulcs nem válthat típust', function () {
        CatalogItem::factory()->create(['key' => 'beachview']);

        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, [
            'tetelek' => [['kulcs' => 'beachview', 'tipus' => 'szallas']], 'jovahagyva' => true,
        ])->assertHasErrors(['másik típusú tételé']);
    });
});

describe('lista, verziók, szabályok', function () {
    it('kulcsokkal a teljes adatokat adja, és jelzi a nem létezőt', function () {
        CatalogItem::factory()->accommodation()->create(['key' => 'beachview']);

        LandingServer::actingAs($this->owner)->tool(KatalogusLista::class, ['kulcsok' => ['beachview', 'nincs_ilyen']])
            ->assertOk()->assertSee(['"capacity_max":6', 'booking_new', '"nem_talalhato":["nincs_ilyen"]']);

        LandingServer::actingAs($this->owner)->tool(KatalogusLista::class, ['tipus' => 'program'])
            ->assertSee('"osszesen":0');
    });

    it('a korábbi változat visszaállítható', function () {
        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, ['tetelek' => [programItem()], 'jovahagyva' => true]);
        LandingServer::actingAs($this->owner)->tool(KatalogusMentes::class, [
            'tetelek' => [['kulcs' => 'tihanyi_apatsag', 'text' => ['hu' => ['name' => 'Átírt név']]]], 'jovahagyva' => false,
        ]);

        LandingServer::actingAs($this->owner)->tool(VerziokLista::class, ['katalogus_kulcs' => 'tihanyi_apatsag'])
            ->assertOk()->assertSee(['Átírt név', 'Tihanyi apátság']);

        $first = CatalogItem::query()->sole()->revisions()->reorder()->oldest('id')->first();
        LandingServer::actingAs($this->owner)->tool(Visszaallitas::class, ['verzio_id' => $first->id])
            ->assertOk()->assertSee('visszaállítva');

        $item = CatalogItem::query()->sole();
        expect($item->name())->toBe('Tihanyi apátság')
            ->and($item->verified_at)->not->toBeNull();
    });

    it('a szabályok leírják a katalógus típusait és mezőit', function () {
        LandingServer::actingAs($this->owner)->tool(Szabalyok::class)
            ->assertOk()->assertSee(['"katalogus"', '"tipus":"szallas"', '"distance_km"', '"type":"choices"', 'jóváhagyásáig']);
    });
});
