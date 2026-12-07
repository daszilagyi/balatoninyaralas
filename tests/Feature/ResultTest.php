<?php

use App\Actions\SaveDraft;
use App\Landing\Blocks\ResultBlock;
use App\Mcp\LandingPresenter;
use App\Models\CatalogItem;
use App\Models\Image;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Support\Actor;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->image = Image::factory()->withFile()->create(['alt' => ['hu' => 'Mobilház a vízparton', 'en' => 'Mobile home by the water']]);
    CatalogItem::factory()->accommodation()->create([
        'key' => 'beachview',
        'data' => ['kind' => 'mobilhaz', 'capacity_min' => 2, 'capacity_max' => 6, 'audiences' => ['kisgyerek'], 'booking_url' => 'https://pelsocamping.hu/booking_new/?lang=hu', 'images' => [['image' => $this->image->id]]],
        'text' => [
            'hu' => ['name' => 'Beachview mobilház', 'summary' => 'Közvetlenül a vízparton.', 'discounts' => '7 éj után 10% kedvezmény'],
            'en' => ['name' => 'Beachview mobile home', 'summary' => 'Right on the waterfront.'],
        ],
    ]);
    CatalogItem::factory()->accommodation()->create(['key' => 'optimum', 'text' => ['hu' => ['name' => 'Optimum mobilház', 'summary' => 'Kedvező áron.'], 'en' => ['name' => 'Optimum', 'summary' => 'Good value.']]]);
});

/**
 * Kvízes landing eredményblokkal: családnak Beachview, mindenki másnak Optimum.
 *
 * @return array<string, mixed>
 */
function resultLanding(): array
{
    $data = quizLanding();
    $data['blocks'][] = [
        'type' => 'result',
        'data' => ['outcomes' => [
            ['key' => 'csaladi', 'conditions' => [['question' => 'utazok', 'answers' => ['csalad']]], 'accommodations' => ['beachview']],
            ['key' => 'strandolo_par', 'conditions' => [['question' => 'utazok', 'answers' => ['par']], ['question' => 'erdekel', 'answers' => ['strand']]], 'accommodations' => ['beachview', 'optimum']],
            ['key' => 'alap', 'accommodations' => ['optimum']],
        ]],
        'text' => [
            'hu' => [
                'eyebrow' => 'A ti eredményetek',
                'outcomes' => [
                    ['title' => 'Családi vízparti hét', 'body' => 'Nektek a vízpart a legjobb.'],
                    ['title' => 'Strandolós pároknak'],
                    ['title' => 'Nyugodt balatoni hét'],
                ],
                'accommodations_title' => 'Ezt a szállást ajánljuk',
                'booking_label' => 'Foglalás',
            ],
            'en' => [
                'outcomes' => [['title' => 'Family week by the water'], ['title' => 'For beach couples'], ['title' => 'A relaxed week']],
                'booking_label' => 'Book now',
            ],
        ],
    ];

    return $data;
}

describe('szabálymotor', function () {
    it('az első illeszkedő eredményt választja; minden feltételnek teljesülnie kell', function (array $answers, string $expected) {
        $blocks = resultLanding()['blocks'];
        $data = end($blocks)['data'];

        expect(ResultBlock::evaluate($data, $answers)['key'])->toBe($expected);
    })->with([
        'család' => [['utazok' => 'csalad', 'erdekel' => ['tura']], 'csaladi'],
        'strandoló pár' => [['utazok' => 'par', 'erdekel' => ['tura', 'strand']], 'strandolo_par'],
        'túrázó pár → alapeset' => [['utazok' => 'par', 'erdekel' => ['tura']], 'alap'],
        'nincs válasz → alapeset' => [[], 'alap'],
    ]);

    it('alapeset nélkül nem ad eredményt, ha semmi sem illeszkedik', function () {
        $data = ['outcomes' => [['key' => 'csaladi', 'conditions' => [['question' => 'utazok', 'answers' => ['csalad']]]]]];

        expect(ResultBlock::evaluate($data, ['utazok' => 'par']))->toBeNull();
    });
});

describe('beküldés eredménnyel', function () {
    it('a szerver kiszámolja és eltárolja az eredményt, és visszaadja az ajánlott szállást', function () {
        $landing = publishedLanding(resultLanding());

        submitLead($landing, validSubmission())
            ->assertOk()
            ->assertJsonPath('result.key', 'csaladi')
            ->assertJsonPath('result.title', 'Családi vízparti hét')
            ->assertJsonPath('result.accommodations.0.name', 'Beachview mobilház')
            ->assertJsonPath('result.accommodations.0.capacity', '2–6 fő')
            ->assertJsonPath('result.accommodations.0.discounts', '7 éj után 10% kedvezmény')
            ->assertJsonPath('result.accommodations.0.booking_url', 'https://pelsocamping.hu/booking_new/?lang=hu')
            ->assertJsonPath('result.accommodations.0.image.alt', 'Mobilház a vízparton');

        expect(LandingSubmission::sole()->result_key)->toBe('csaladi');
    });

    it('a látogató nyelvén ad eredményt', function () {
        $landing = publishedLanding(resultLanding());

        submitLead($landing, validSubmission(['locale' => 'en', 'answers' => ['utazok' => 'par', 'erdekel' => ['strand']]]))
            ->assertOk()
            ->assertJsonPath('result.title', 'For beach couples')
            ->assertJsonPath('result.booking_label', 'Book now')
            ->assertJsonPath('result.accommodations.0.name', 'Beachview mobile home')
            ->assertJsonPath('result.accommodations.1.name', 'Optimum');
    });

    it('a kikapcsolt szállást nem ajánlja', function () {
        $landing = publishedLanding(resultLanding());
        CatalogItem::query()->where('key', 'beachview')->update(['active' => false]);

        submitLead($landing, validSubmission())
            ->assertOk()
            ->assertJsonPath('result.key', 'csaladi')
            ->assertJsonCount(0, 'result.accommodations');
    });

    it('eredményblokk nélkül nincs eredmény', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission())->assertOk()->assertJsonPath('result', null);
        expect(LandingSubmission::sole()->result_key)->toBeNull();
    });

    it('JavaScript nélkül a köszönőoldal mutatja az eredményt', function () {
        $landing = publishedLanding(resultLanding());

        submitLead($landing, validSubmission(), json: false)
            ->assertOk()
            ->assertSee(['Családi vízparti hét', 'Beachview mobilház', 'Foglalás']);
    });

    it('a statikus oldalon az eredmény üres és rejtett (nincs benne személyes vagy előre kiszámolt tartalom)', function () {
        $landing = publishedLanding(resultLanding());
        $html = file_get_contents(staticFile('ajanlat/nyaralastervezo/index.html'));

        expect($html)->toContain('data-result hidden')
            ->not->toContain('Családi vízparti hét');
    });
});

describe('mentéskori ellenőrzés', function () {
    it('nem létező kvízkérdésre, válaszra vagy szállásra hivatkozó szabályt elutasít', function () {
        $data = resultLanding();
        $r = count($data['blocks']) - 1;
        $data['blocks'][$r]['data']['outcomes'][0]['conditions'][0]['question'] = 'nincs_ilyen';
        $data['blocks'][$r]['data']['outcomes'][1]['conditions'][1]['answers'] = ['strand', 'vitorlazas'];
        $data['blocks'][$r]['data']['outcomes'][2]['accommodations'] = ['kastely'];

        try {
            app(SaveDraft::class)->handle(new Landing, $data, Actor::system());
            $this->fail('Elfogadta a hibás szabályokat.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            expect($errors)->toHaveKeys([
                "blocks.{$r}.data.outcomes.0.conditions.0.question",
                "blocks.{$r}.data.outcomes.1.conditions.1.answers",
                "blocks.{$r}.data.outcomes.2.accommodations",
            ])->and($errors["blocks.{$r}.data.outcomes.1.conditions.1.answers"][0])->toContain('vitorlazas');
        }
    });

    it('feltétel nélküli eredmény csak az utolsó lehet', function () {
        $data = resultLanding();
        unset($data['blocks'][count($data['blocks']) - 1]['data']['outcomes'][0]['conditions']);

        expect(fn () => app(SaveDraft::class)->handle(new Landing, $data, Actor::system()))
            ->toThrow(ValidationException::class, 'csak az utolsó lehet');
    });

    it('a jóvá nem hagyott szállásra figyelmeztet, de az élő oldalt nem veszi le', function () {
        $landing = publishedLanding(resultLanding());
        CatalogItem::query()->where('key', 'optimum')->update(['verified_at' => null]);

        expect(LandingPresenter::draftStatus($landing->fresh())['figyelmeztetes'])->toContain('optimum')
            ->and($landing->fresh()->isLiveIn('hu'))->toBeTrue();

        submitLead($landing, validSubmission(['answers' => ['utazok' => 'par', 'erdekel' => ['tura']]]))
            ->assertOk()
            ->assertJsonPath('result.key', 'alap')
            ->assertJsonCount(0, 'result.accommodations');
    });
});
