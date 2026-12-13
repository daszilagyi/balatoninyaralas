<?php

use App\Actions\ArchiveContent;
use App\Actions\PublishContent;
use App\Actions\RestoreRevision;
use App\Landing\BlockRegistry;
use App\Landing\Theme;
use App\Models\Landing;
use App\Support\Actor;
use App\Support\Site;
use Illuminate\Validation\ValidationException;

/**
 * Mentési hibák kulcs => első üzenet alakban (üres tömb, ha a mentés sikerült).
 *
 * @param  array<string, mixed>  $data
 * @return array<string, string>
 */
function landingErrors(array $data, ?Landing $landing = null): array
{
    try {
        draftLanding($data, $landing);
    } catch (ValidationException $e) {
        return array_map(fn (array $messages) => $messages[0], $e->errors());
    }

    return [];
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @return array<string, mixed>
 */
function withBlocks(array $blocks): array
{
    $data = bilingualLanding();
    $data['blocks'] = $blocks;

    return $data;
}

describe('séma', function () {
    it('a teljes kétnyelvű landing hiba nélkül menthető', function () {
        expect(landingErrors(bilingualLanding()))->toBe([]);
    });

    it('minden blokktípusnak van nézete', function (string $type) {
        expect(view()->exists(BlockRegistry::find($type)::view()))->toBeTrue();
    })->with(BlockRegistry::types());

    it('ismeretlen blokktípust elutasít, a választható típusokkal', function () {
        $errors = landingErrors(withBlocks([['type' => 'video', 'text' => ['hu' => ['title' => 'x']]]]));

        expect($errors['blocks.0.type'])->toContain('1. blokk')->toContain('„video”')->toContain('hero');
    });

    it('ismeretlen mezőt, blokkszintű kulcsot és nyelvet elutasít', function () {
        $errors = landingErrors(withBlocks([[
            'type' => 'text',
            'style' => 'color:red',
            'text' => ['hu' => ['body' => 'Szöveg', 'subtitle' => 'x'], 'xx' => ['body' => 'y']],
        ]]));

        expect($errors)->toHaveKeys(['blocks.0.style', 'blocks.0.text.hu.subtitle', 'blocks.0.text.xx'])
            ->and($errors['blocks.0.text.hu.subtitle'])->toContain('lehetséges: title, body');
    });

    it('sima szöveges mezőben nem enged HTML-t', function (string $html) {
        $errors = landingErrors(withBlocks([['type' => 'cta', 'data' => ['button_target' => '#cta'], 'text' => ['hu' => ['title' => $html, 'button_label' => 'Mehet']]]]));

        expect($errors['blocks.0.text.hu.title'])->toContain('nem lehet HTML');
    })->with(['<script>alert(1)</script>', 'Szia <b>te</b>', '<img src=x onerror=alert(1)>', '<!-- rejtett -->']);

    it('formázott szövegben csak a szűk engedélylista mehet át', function (string $html) {
        $errors = landingErrors(withBlocks([['type' => 'text', 'text' => ['hu' => ['body' => $html]]]]));

        expect($errors)->toHaveKey('blocks.0.text.hu.body');
    })->with([
        'script' => '<script>alert(1)</script>',
        'stílus' => '<strong style="color:red">x</strong>',
        'eseménykezelő' => '<em onclick="x()">x</em>',
        'nem https link' => '<a href="javascript:alert(1)">x</a>',
        'http link' => '<a href="http://example.com">x</a>',
        'kép' => '<img src="https://example.com/a.jpg">',
        'iframe' => '<iframe src="https://example.com"></iframe>',
        'csonka' => 'szöveg <script',
    ]);

    it('a megengedett formázást elfogadja és biztonságosan jeleníti meg', function () {
        $data = withBlocks([['type' => 'text', 'text' => [
            'hu' => ['body' => "<strong>Félkövér</strong>, <em>dőlt</em><br>és <a href=\"https://pelsocamping.hu\">link</a>.\nÚj sor."],
            'en' => ['body' => 'English.'],
        ]]]);

        expect(landingErrors($data))->toBe([]);

        publishedLanding($data);

        $this->get('/ajanlat/nyaralastervezo')->assertOk()
            ->assertSee('<strong>Félkövér</strong>', false)
            ->assertSee('<a href="https://pelsocamping.hu" rel="noopener">link</a>', false)
            ->assertSee('link</a>.<br />', false)
            ->assertSee('Új sor.');
    });

    it('hosszkorlátot mezőpontosan, a jelenlegi hosszal jelzi', function () {
        $errors = landingErrors(withBlocks([['type' => 'hero', 'text' => ['en' => ['title' => str_repeat('a', 95)]]]]));

        expect($errors['blocks.0.text.en.title'])
            ->toBe('1. blokk (Nyitókép), angol szöveg, „Cím”: legfeljebb 90 karakter lehet (most 95).');
    });

    it('listaelem hibáját az elem sorszámával jelzi', function () {
        $errors = landingErrors(withBlocks([['type' => 'benefits', 'text' => ['hu' => ['items' => [
            ['title' => 'Jó'],
            ['title' => 'Rossz', 'icon' => 'rakéta'],
        ]]]]]));

        expect($errors['blocks.0.text.hu.items.1.icon'])->toContain('2. elem')->toContain('választható értékek');
    });

    it('a listák maximális elemszámát ellenőrzi', function () {
        $items = array_fill(0, 9, ['title' => 'Előny']);
        $errors = landingErrors(withBlocks([['type' => 'benefits', 'text' => ['hu' => ['items' => $items]]]]));

        expect($errors['blocks.0.text.hu.items'])->toContain('legfeljebb 8 elem');
    });

    it('a gomb csak létező blokkra vagy engedélyezett https-címre mutathat', function (string $target) {
        $errors = landingErrors(withBlocks([['type' => 'cta', 'data' => ['button_target' => $target], 'text' => ['hu' => ['title' => 'Cím', 'button_label' => 'Mehet']]]]));

        expect($errors)->toHaveKey('blocks.0.data.button_target');
    })->with([
        'nem létező blokk' => '#faq',
        'idegen domain' => 'https://example.com/foglalas',
        'hasonló domain' => 'https://pelsocamping.hu.example.com',
        'http' => 'http://pelsocamping.hu',
        'javascript' => 'javascript:alert(1)',
    ]);

    it('engedélyezett gombcélokat elfogad', function (string $target) {
        $errors = landingErrors(withBlocks([['type' => 'cta', 'data' => ['button_target' => $target], 'text' => ['hu' => ['title' => 'Cím', 'button_label' => 'Mehet']]]]));

        expect($errors)->toBe([]);
    })->with(['#cta', 'https://pelsocamping.hu/booking_new/?lang=hu', 'https://www.pelsocamping.hu', 'https://mybalatonholiday.com']);

    it('legfeljebb 20 blokk lehet', function () {
        $errors = landingErrors(withBlocks(array_fill(0, 21, ['type' => 'text', 'text' => ['hu' => ['body' => 'x']]])));

        expect($errors['blocks'])->toContain('legfeljebb 20 blokk');
    });

    it('a szöveget menti: szóközök rendbetéve, üres mező törölve, alapértelmezett ikon', function () {
        $landing = draftLanding(withBlocks([['type' => 'benefits', 'text' => ['hu' => [
            'title' => '  Miért   jó? ',
            'intro' => '',
            'items' => [['title' => 'Egy'], ['title' => 'Kettő', 'body' => "Első sor  \r\n\r\n\r\nMásodik"]],
        ]]]]));

        $text = $landing->draft['blocks'][0]['text']['hu'];

        expect($text['title'])->toBe('Miért jó?')
            ->and($text)->not->toHaveKey('intro')
            ->and($text['items'][0]['icon'])->toBe('check')
            ->and($text['items'][1]['body'])->toBe("Első sor\n\nMásodik");
    });
});

describe('arculat és beállítások', function () {
    it('minden paletta kiemelőszíne olvasható fehér felirattal', function () {
        foreach (array_keys(Theme::presets()) as $preset) {
            expect(Theme::errors(['preset' => $preset]))->toBe([]);
        }
    });

    it('túl világos kiemelőszínt elutasít, a kontraszttal együtt', function () {
        $errors = landingErrors(bilingualLanding(['theme' => ['accent' => '#ffd700']]));

        expect($errors['theme.accent'])->toContain('túl világos')->toContain(':1');
    });

    it('hibás színkódot, ismeretlen palettát és szabad CSS-t elutasít', function () {
        $errors = landingErrors(bilingualLanding(['theme' => ['preset' => 'neon', 'accent' => 'red', 'css' => 'body{}']]));

        expect($errors)->toHaveKeys(['theme.preset', 'theme.accent', 'theme.css']);
    });

    it('a kiemelőszín bekerül az oldalba', function () {
        publishedLanding(bilingualLanding(['theme' => ['preset' => 'nyar', 'accent' => '#7c2d12']]));

        $this->get('/ajanlat/nyaralastervezo')->assertSee('--accent:#7c2d12', false);
    });

    it('ismeretlen beállítást és márkát elutasít', function () {
        $errors = landingErrors(bilingualLanding(['settings' => ['tracking' => true, 'noindex' => 'igen'], 'brand' => 'valami']));

        expect($errors)->toHaveKeys(['settings.tracking', 'settings.noindex', 'brand']);
    });

    it('alapértékeket ad: Pelso márka, alap paletta, noindex, nyelvváltó', function () {
        $landing = draftLanding(bilingualLanding());

        expect($landing->draft['brand'])->toBe('pelso')
            ->and($landing->draft['theme'])->toBe(['preset' => 'alap'])
            ->and($landing->draft['settings'])->toBe(['noindex' => true, 'language_switcher' => true, 'plan_pdf' => false, 'plan_newsletter' => false]);
    });
});

describe('publikálás és megjelenés', function () {
    it('az /ajanlat/ és /en/offer/ címen jelenik meg, a blokkok szövegével', function () {
        publishedLanding(bilingualLanding());

        $this->get('/ajanlat/nyaralastervezo')->assertOk()
            ->assertSee('<html lang="hu">', false)
            ->assertSee('Tervezzük meg együtt a nyaralást')
            ->assertSee('Mobilház 10% kedvezménnyel')
            ->assertSee('href="#offer"', false)
            ->assertSee('id="offer"', false);

        $this->get('/en/offer/holiday-planner')->assertOk()->assertSee('Let us plan your holiday');
    });

    it('a webcím nyelvenként a szekció-előtaggal kerül a url_slugs táblába', function () {
        $landing = publishedLanding(bilingualLanding());

        expect($landing->slugs()->pluck('path', 'locale')->all())->toEqualCanonicalizing(['hu' => 'ajanlat/nyaralastervezo', 'en' => 'offer/holiday-planner'])
            ->and($landing->workingCopy()['slug'])->toBe(['hu' => 'nyaralastervezo', 'en' => 'holiday-planner']);
    });

    it('publikáláskor statikus fájl készül, ami megegyezik a dinamikus válasszal', function () {
        publishedLanding(bilingualLanding());

        expect(staticFile('ajanlat/nyaralastervezo/index.html'))->toBeFile()
            ->and(staticFile('en/offer/holiday-planner/index.html'))->toBeFile()
            ->and(file_get_contents(staticFile('ajanlat/nyaralastervezo/index.html')))->toBe($this->get('/ajanlat/nyaralastervezo')->getContent());
    });

    it('a piszkozat nem látszik élőben', function () {
        draftLanding(bilingualLanding());

        $this->get('/ajanlat/nyaralastervezo')->assertNotFound();
    });

    it('hiányos fordításnál az a nyelv 404 – nincs félig magyar angol oldal', function () {
        $data = bilingualLanding();
        $data['blocks'][2]['text']['en']['title'] = null;
        $landing = publishedLanding($data);

        $this->get('/ajanlat/nyaralastervezo')->assertOk();
        $this->get('/en/offer/holiday-planner')->assertNotFound();
        expect($landing->liveLocales())->toBe(['hu'])
            ->and(staticFile('en/offer/holiday-planner/index.html'))->not->toBeFile();
    });

    it('a hiányzó magyar blokkszöveg miatt nem publikálható, emberi nyelvű üzenettel', function () {
        $data = bilingualLanding();
        $data['blocks'][1]['text']['hu']['items'] = [['title' => 'Csak egy']];
        $data['blocks'][2]['text']['hu']['button_label'] = null;

        try {
            publishedLanding($data);
            $this->fail('Nem dobott kivételt.');
        } catch (ValidationException $e) {
            expect($e->errors()['blocks.1.text.hu.items'][0])->toBe('Publikáláshoz kötelező: 2. blokk (Előnyök), magyar szöveg, „Előnyök”: legalább 2 elem kell (most 1).')
                ->and($e->errors()['blocks.2.text.hu.button_label'][0])->toContain('A gombnak felirat kell');
        }
    });

    it('blokkok nélkül nem publikálható', function () {
        $data = bilingualLanding();
        $data['blocks'] = [];

        expect(fn () => publishedLanding($data))->toThrow(ValidationException::class);
    });

    it('a kötelező gombcél hiánya minden nyelven hiány', function () {
        $data = withBlocks([['type' => 'cta', 'text' => ['hu' => ['title' => 'Cím', 'button_label' => 'Mehet']]]]);

        expect(Landing::missingFields($data, 'hu'))->toContain('blocks.0.data.button_target');
    });

    it('kampányoldal alapból noindex, akkor is, ha a webhely indexelhető', function () {
        config(['site.indexable' => true]);
        publishedLanding(bilingualLanding());
        publishedLanding(bilingualLanding([
            'slug' => ['hu' => 'indexelt', 'en' => 'indexed'],
            'settings' => ['noindex' => false],
        ]));

        $this->get('/ajanlat/nyaralastervezo')->assertSee('noindex', false);
        $this->get('/ajanlat/indexelt')->assertDontSee('noindex', false);
    });

    it('a nyelvváltó kikapcsolható', function () {
        publishedLanding(bilingualLanding(['settings' => ['language_switcher' => false]]));

        $this->get('/ajanlat/nyaralastervezo')->assertDontSee('hreflang="en" lang="en"', false)->assertDontSee('/en/offer/holiday-planner">English', false);
    });

    it('hreflang csak a publikált fordításokra', function () {
        publishedLanding(bilingualLanding());

        $this->get('/ajanlat/nyaralastervezo')
            ->assertSee('<link rel="alternate" hreflang="en" href="'.Site::url('en', 'offer/holiday-planner').'">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="'.Site::url('hu', 'ajanlat/nyaralastervezo').'">', false);
    });

    it('slugváltáskor a régi cím 301-gyel az újra visz', function () {
        $landing = publishedLanding(bilingualLanding());
        publishedLanding(['slug' => ['hu' => 'tavaszi-ajanlat']], $landing);

        $this->get('/ajanlat/nyaralastervezo')->assertRedirect(Site::url('hu', 'ajanlat/tavaszi-ajanlat'))->assertStatus(301);
        expect(staticFile('ajanlat/nyaralastervezo/index.html'))->not->toBeFile();
    });

    it('oldal és landing ugyanazt a slugot használhatja, mert más az előtag', function () {
        publishedPage(bilingualPage(['slug' => ['hu' => 'nyaralastervezo', 'en' => 'holiday-planner']]));
        publishedLanding(bilingualLanding());

        $this->get('/nyaralastervezo')->assertOk()->assertSee('Magyar szöveg.');
        $this->get('/ajanlat/nyaralastervezo')->assertOk()->assertSee('Tervezzük meg együtt');
    });

    it('két landing nem kaphatja ugyanazt a webcímet', function () {
        publishedLanding(bilingualLanding());

        expect(landingErrors(bilingualLanding()))->toHaveKey('slug.hu');
    });

    it('archiválás után 404 és a statikus fájl törlődik; újrapublikálható', function () {
        $landing = publishedLanding(bilingualLanding());
        app(ArchiveContent::class)->handle($landing, Actor::system());

        $this->get('/ajanlat/nyaralastervezo')->assertNotFound();
        expect(staticFile('ajanlat/nyaralastervezo/index.html'))->not->toBeFile();

        app(PublishContent::class)->handle($landing->fresh(), Actor::system());
        $this->get('/ajanlat/nyaralastervezo')->assertOk();
    });

    it('egy korábbi verzió a blokkokkal együtt visszaállítható', function () {
        $landing = publishedLanding(bilingualLanding());
        $data = bilingualLanding();
        $data['blocks'][0]['text']['hu']['title'] = 'Átírt cím';
        draftLanding($data, $landing);

        $published = $landing->revisions()->where('event', 'published')->first();
        app(RestoreRevision::class)->handle($published, Actor::system());

        expect($landing->fresh()->draft['blocks'][0]['text']['hu']['title'])->toBe('Tervezzük meg együtt a nyaralást');
    });

    it('a site:build a landingeket is legenerálja', function () {
        publishedLanding(bilingualLanding());
        @unlink(staticFile('ajanlat/nyaralastervezo/index.html'));

        $this->artisan('site:build')->assertSuccessful();

        expect(staticFile('ajanlat/nyaralastervezo/index.html'))->toBeFile();
    });

    it('a márka neve és az adatkezelő megjelenik a láblécben', function () {
        config(['site.brands.pelso.controller' => 'Példa Kft.', 'site.brands.pelso.privacy_url' => 'https://pelsocamping.hu/adatvedelem']);
        publishedLanding(bilingualLanding());

        $this->get('/ajanlat/nyaralastervezo')
            ->assertSee('Pelso Camping')
            ->assertSee('Adatkezelő: Példa Kft.')
            ->assertSee('href="https://pelsocamping.hu/adatvedelem"', false);
    });
});
