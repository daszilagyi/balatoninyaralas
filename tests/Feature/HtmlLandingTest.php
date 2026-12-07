<?php

use App\Actions\SaveDraft;
use App\Landing\HtmlLanding;
use App\Mail\LeadThankYou;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\HtmlModositas;
use App\Mcp\Tools\Szabalyok;
use App\Mcp\Tools\TartalomMentes;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Egyszerű saját HTML-es landing (a tulajdonos prototípusához hasonló szerkezettel).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function htmlLanding(array $overrides = []): array
{
    return array_replace([
        'title' => ['hu' => 'Balatoni nyaralástervező'],
        'slug' => ['hu' => 'nyaralastervezo'],
        'html' => ['hu' => '<!DOCTYPE html><html lang="hu"><head><meta charset="utf-8"><title>Terv</title><style>body{font-family:system-ui}</style></head><body><h1>Megtervezzük a balatoni hetetek</h1><script>window.addEventListener("load",function(){document.body.dataset.ok="1"});</script></body></html>'],
        'email' => ['hu' => ['subject' => 'Itt a nyaralástervetek', 'body' => "Köszönjük!\nCsatoltuk a tervet."]],
        'blocks' => [],
    ], $overrides);
}

describe('megjelenítés', function () {
    it('élesben a keretet tartalmazó oldal készül, a HTML a lezárt keretben jön', function () {
        $landing = publishedLanding(htmlLanding());
        $shell = file_get_contents(staticFile('ajanlat/nyaralastervezo/index.html'));
        $version = HtmlLanding::version($landing->html['hu']);

        expect($shell)
            ->toContain('<title>Balatoni nyaralástervező')
            ->toContain('sandbox="'.HtmlLanding::SANDBOX.'"')
            ->toContain("/keret/{$landing->id}/hu/{$version}")
            ->not->toContain('Megtervezzük a balatoni hetetek')
            ->not->toContain('allow-same-origin');

        $frame = $this->get("/keret/{$landing->id}/hu/{$version}")->assertOk();

        expect($frame->headers->get('Content-Security-Policy'))
            ->toContain("connect-src 'none'")
            ->toContain("form-action 'none'")
            ->toContain('sandbox allow-scripts')
            ->not->toContain('allow-same-origin')
            ->and($frame->headers->get('Cache-Control'))->toContain('max-age=300');

        // A HTML változatlanul, a <head> elején a híddal.
        expect($frame->getContent())
            ->toContain('<head><meta name="robots" content="noindex, nofollow"><script>(function(){')
            ->toContain('window.mbh=')
            ->toContain('<h1>Megtervezzük a balatoni hetetek</h1><script>window.addEventListener("load"');
    });

    it('a keret csak élő nyelven és élő landingnél érhető el; a munkapéldány csak aláírt előnézetben', function () {
        $landing = draftLanding(htmlLanding());
        $version = HtmlLanding::version($landing->workingCopy()['html']['hu']);

        $this->get("/keret/{$landing->id}/hu/{$version}")->assertNotFound();
        $this->get("/keret-elonezet/{$landing->id}/hu")->assertForbidden();

        $preview = $this->get($landing->previewUrl('hu'))->assertOk();
        preg_match('/src="([^"]+keret-elonezet[^"]+)"/', $preview->getContent(), $match);
        expect($preview->getContent())->toContain('Előnézet')->toContain('"test_token":"'.$landing->testToken().'"');

        $this->get(html_entity_decode($match[1]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('"preview":true', false);
    });

    it('a megváltozott HTML új változatcímet kap, a régi cím sem tör el', function () {
        $landing = publishedLanding(htmlLanding());
        $old = HtmlLanding::version($landing->html['hu']);

        publishedLanding(htmlLanding(['html' => ['hu' => str_replace('hetetek', 'napjaitok', htmlLanding()['html']['hu'])]]), $landing);
        $new = HtmlLanding::version($landing->fresh()->html['hu']);

        expect($new)->not->toBe($old)
            ->and(file_get_contents(staticFile('ajanlat/nyaralastervezo/index.html')))->toContain($new);
        $this->get("/keret/{$landing->id}/hu/{$old}")->assertOk()->assertHeader('Cache-Control', 'no-cache, private')->assertSee('napjaitok');
    });

    it('nyelvi visszaesés nincs: HTML nélküli nyelven nem jelenik meg', function () {
        $landing = publishedLanding(htmlLanding(['title' => ['hu' => 'Terv', 'en' => 'Plan'], 'slug' => ['hu' => 'terv', 'en' => 'plan']]));

        expect($landing->isLiveIn('hu'))->toBeTrue()
            ->and($landing->isLiveIn('en'))->toBeFalse()
            ->and(Landing::missingMessages($landing->workingCopy(), 'en'))->toHaveKey('html.en');
    });
});

describe('mentéskori ellenőrzés', function () {
    it('elutasítja, ami a keretben úgysem működne, érthető üzenettel', function (string $snippet, string $message) {
        $html = '<!DOCTYPE html><html><head>'.$snippet.'</head><body>x</body></html>';

        expect(fn () => app(SaveDraft::class)->handle(new Landing, htmlLanding(['html' => ['hu' => $html]]), Actor::system()))
            ->toThrow(ValidationException::class, $message);
    })->with([
        'Google Fonts' => ['<link href="https://fonts.googleapis.com/css2?family=Outfit" rel="stylesheet">', 'Google Fonts'],
        'külső szkript' => ['<script src="https://cdn.example.com/x.js"></script>', '<script src>'],
        'külső kép' => ['<img src="https://pelsocamping.hu/a.jpg" alt="">', 'pelsocamping.hu/a.jpg'],
        'külső CSS-háttér' => ['<style>body{background:url("https://example.com/bg.png")}</style>', 'example.com/bg.png'],
        'beágyazott keret' => ['<iframe src="https://example.com"></iframe>', '<iframe>'],
        'máshova küldő űrlap' => ['<form action="https://example.com/x"></form>', 'mbh.submit'],
    ]);

    it('a saját domain képei és a külső linkek rendben vannak', function () {
        $html = '<!DOCTYPE html><html><head></head><body><img src="'.config('app.url').'/storage/1/kep.webp" alt=""><a href="https://pelsocamping.hu/booking_new/" target="_blank">Foglalás</a><img src="data:image/png;base64,AAAA" alt=""></body></html>';

        $landing = app(SaveDraft::class)->handle(new Landing, htmlLanding(['html' => ['hu' => $html]]), Actor::system());

        expect($landing->workingCopy()['html']['hu'])->toBe($html);
    });

    it('blokkok és saját HTML együtt nem lehet; túl nagy HTML sem', function () {
        $withBlocks = htmlLanding(['blocks' => bilingualLanding()['blocks']]);
        expect(fn () => app(SaveDraft::class)->handle(new Landing, $withBlocks, Actor::system()))
            ->toThrow(ValidationException::class, 'vagy blokkokból, vagy saját HTML-ből');

        $huge = htmlLanding(['html' => ['hu' => '<!DOCTYPE html><p>'.str_repeat('a', HtmlLanding::MAX_BYTES).'</p>']]);
        expect(fn () => app(SaveDraft::class)->handle(new Landing, $huge, Actor::system()))
            ->toThrow(ValidationException::class, 'túl nagy');
    });
});

describe('beküldés', function () {
    it('eltárolja a szabad válaszokat, a szegmenst, a pontot, az eredményt és a tervet; levelet küld', function () {
        Mail::fake();
        $landing = publishedLanding(htmlLanding());

        submitLead($landing, [
            'locale' => 'hu',
            'first_name' => 'Anna',
            'email' => 'Anna@Example.com',
            'phone' => '+36 30 123 4567',
            'callback' => true,
            'consent_privacy' => true,
            'answers' => ['utazok' => 'kisgyerek', 'fontos' => ['pihenes', 'gyerekprogram'], 'letszam' => '3-4'],
            'segment' => 'KISGYEREK_FOSZEZON',
            'score' => 55,
            'result_key' => 'premium',
            'result_summary' => 'Nektek a Premium mobilházat ajánljuk.',
            'plan' => ['1. nap – délelőtt: Érkezés; délután: Strand', '2. nap – délelőtt: Somlyó-hegyi kilátó'],
            'utm_campaign' => 'tavasz',
        ])->assertOk()->assertJson(['ok' => true, 'result' => null]);

        $lead = LandingSubmission::sole();
        expect($lead->answers)->toEqualCanonicalizing(['utazok' => 'kisgyerek', 'fontos' => ['pihenes', 'gyerekprogram'], 'letszam' => '3-4'])
            ->and($lead->segment)->toBe('KISGYEREK_FOSZEZON')
            ->and($lead->score)->toBe(55)
            ->and($lead->result_key)->toBe('premium')
            ->and($lead->details['plan'])->toHaveCount(2)
            ->and($lead->callback_requested)->toBeTrue()
            ->and($lead->email)->toBe('anna@example.com')
            ->and($lead->utm)->toBe(['utm_campaign' => 'tavasz'])
            ->and($lead->landing_revision_id)->not->toBeNull();

        Mail::assertQueued(LeadThankYou::class, function (LeadThankYou $mail) {
            $html = $mail->render();

            return $mail->envelope()->subject === 'Itt a nyaralástervetek'
                && str_contains($html, 'Csatoltuk a tervet')
                && str_contains($html, 'Nektek a Premium mobilházat ajánljuk.')
                && str_contains($html, '2. nap – délelőtt: Somlyó-hegyi kilátó')
                && ! str_contains($html, 'utazok');
        });
    });

    it('hozzájárulás nélkül, rossz e-maillel vagy hibás válaszformátummal elutasít', function (array $overrides, string $field) {
        $landing = publishedLanding(htmlLanding());

        submitLead($landing, array_replace(['locale' => 'hu', 'email' => 'anna@example.com', 'consent_privacy' => true], $overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        expect(LandingSubmission::count())->toBe(0);
    })->with([
        'nincs hozzájárulás' => [['consent_privacy' => false], 'consent_privacy'],
        'rossz e-mail' => [['email' => 'nem-email'], 'email'],
        'rossz kulcs' => [['answers' => ['Utazók' => 'x']], 'answers'],
        'beágyazott objektum' => [['answers' => ['utazok' => ['a' => ['b' => 'c']]]], 'answers'],
        'túl hosszú terv' => [['plan' => array_fill(0, 40, 'nap')], 'plan'],
    ]);

    it('az előnézetből tesztként tárol, levél nélkül', function () {
        Mail::fake();
        $landing = draftLanding(htmlLanding());

        submitLead($landing, ['locale' => 'hu', 'email' => 'anna@example.com', 'consent_privacy' => true, 'test_token' => $landing->testToken()])->assertOk();

        expect(LandingSubmission::sole()->is_test)->toBeTrue();
        Mail::assertNothingQueued();
    });

    it('a keret eredetéről (null) közvetlenül nem lehet beküldeni', function () {
        $landing = publishedLanding(htmlLanding());

        submitLead($landing, ['locale' => 'hu', 'email' => 'anna@example.com', 'consent_privacy' => true], origin: 'null')->assertForbidden();
    });
});

describe('Claude (MCP)', function () {
    beforeEach(function () {
        $this->user = User::factory()->create(['email' => 'admin@mybalatonholiday.com']);
        config(['site.admin_emails' => ['admin@mybalatonholiday.com']]);
    });

    it('menthet saját HTML-es landinget, és nyelvenként módosíthatja', function () {
        LandingServer::actingAs($this->user)->tool(TartalomMentes::class, ['tartalom' => htmlLanding()])
            ->assertOk()
            ->assertSee('saját HTML');

        $landing = Landing::sole();
        LandingServer::actingAs($this->user)->tool(TartalomMentes::class, ['id' => $landing->id, 'tartalom' => ['html' => ['en' => '<!DOCTYPE html><p>Plan</p>']]])->assertOk();

        expect($landing->fresh()->workingCopy()['html'])->toHaveKeys(['hu', 'en']);
    });

    it('szövegcserével módosít; ha a régi szöveg nem egyedi, semmi nem változik', function () {
        $landing = draftLanding(htmlLanding());

        LandingServer::actingAs($this->user)->tool(HtmlModositas::class, ['id' => $landing->id, 'csere' => [['regi' => 'balatoni hetetek', 'uj' => 'balatoni napjaitok']]])
            ->assertOk()
            ->assertSee('1 csere');
        expect($landing->fresh()->workingCopy()['html']['hu'])->toContain('balatoni napjaitok');

        LandingServer::actingAs($this->user)->tool(HtmlModositas::class, ['id' => $landing->id, 'csere' => [['regi' => 'napjaitok', 'uj' => 'x'], ['regi' => 'nincs ilyen', 'uj' => 'y']]])
            ->assertHasErrors(['nem található']);
        expect($landing->fresh()->workingCopy()['html']['hu'])->toContain('balatoni napjaitok');
    });

    it('a szabályok leírják a saját HTML-t és a beküldést', function () {
        LandingServer::actingAs($this->user)->tool(Szabalyok::class)
            ->assertOk()
            ->assertSee(['window.mbh.submit', 'consent_privacy', 'html_modositas']);
    });
});
