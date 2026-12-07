<?php

use App\Actions\SummarizeCampaign;
use App\Enums\DevelopmentRequestStatus;
use App\Filament\Resources\DevelopmentRequests\DevelopmentRequestResource;
use App\Mail\DevelopmentRequestCreated;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\FejlesztesiKeres;
use App\Mcp\Tools\FejlesztesiKeresek;
use App\Mcp\Tools\KampanyOsszesito;
use App\Models\DevelopmentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['site.admin_emails' => ['tulajdonos@example.com']]);
    $this->owner = User::factory()->create(['email' => 'tulajdonos@example.com', 'name' => 'Tulajdonos']);
    Mail::fake();
});

describe('kampány-összesítő', function () {
    beforeEach(function () {
        $this->landing = publishedLanding(quizLanding());

        submitLead($this->landing, validSubmission(['first_name' => 'Anna', 'email' => 'anna@example.com', 'callback' => true, 'phone' => '+36 30 123 4567', 'utm_campaign' => 'tavasz']))->assertOk();
        submitLead($this->landing, validSubmission(['email' => 'bela@example.com', 'answers' => ['utazok' => 'par', 'erdekel' => ['strand']], 'consent_marketing' => true]))->assertOk();
        submitLead($this->landing, validSubmission(['email' => 'teszt@example.com', 'test_token' => $this->landing->testToken()]))->assertOk();

        // Egy régebbi kitöltés az előző időszakba.
        $this->travel(-40)->days();
        submitLead($this->landing, validSubmission(['email' => 'regi@example.com']))->assertOk();
        $this->travelBack();
    });

    it('összesít kérdésenként a kvíz feliratai szerint, tesztek nélkül, előző időszakkal', function () {
        $response = LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class, ['id' => $this->landing->id, 'napok' => 30])
            ->assertOk()
            ->assertSee([
                '"kitoltesek":2',
                '"elozo_idoszak":1',
                '"tesztkitoltesek_kihagyva":1',
                '"visszahivast_ker":{"db":1,"arany_szazalek":50}',
                '"marketing_hozzajarulas":{"db":1,"arany_szazalek":50}',
                '"utm_campaign":{"tavasz":2}',
            ]);

        $text = json_encode($response);
        expect($text)->not->toContain('anna@example.com')->not->toContain('Anna')->not->toContain('123 4567');
    });

    it('a válaszeloszlás a kérdés és a válasz szövegével jön', function () {
        LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class, ['id' => $this->landing->id])
            ->assertOk()
            ->assertSee('"Új":2');

        $summary = app(SummarizeCampaign::class)->handle($this->landing, now()->subDays(30), now()->addMinute());
        $answers = $summary['landingek'][0]['valaszok'];

        expect($answers)->toHaveCount(2)
            ->and(array_sum(array_merge(...array_values(array_map('array_values', $answers)))))->toBe(5);
    });

    it('hibás dátumra és túl hosszú időszakra érthető hibát ad', function () {
        LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class, ['tol' => '2027-13-01'])
            ->assertHasErrors(['ÉÉÉÉ-HH-NN']);
        LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class, ['tol' => '2027-05-10', 'ig' => '2027-05-01'])
            ->assertHasErrors(['nem lehet későbbi']);
        LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class, ['napok' => 1000])
            ->assertHasErrors(['1 és 400']);
    });

    it('a hosszú szabad szöveges válasz tartalma nem jelenik meg', function () {
        $landing = publishedLanding([
            'title' => ['hu' => 'Terv'], 'slug' => ['hu' => 'terv'], 'blocks' => [],
            'html' => ['hu' => '<!DOCTYPE html><p>x</p>'],
        ]);
        submitLead($landing, ['locale' => 'hu', 'email' => 'c@example.com', 'consent_privacy' => true, 'segment' => 'csalad', 'answers' => ['megjegyzes' => str_repeat('Kovács János vagyok, ', 5)]])->assertOk();

        LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class, ['id' => $landing->id])
            ->assertOk()
            ->assertSee(['szabad szöveges válasz', '"szegmensek":{"csalad":1}'])
            ->assertDontSee('Kovács János');
    });
});

describe('fejlesztési kérés', function () {
    it('Claude rögzíti, a fejlesztő e-mailt kap, az állapot visszakérdezhető', function () {
        config(['site.developer_emails' => ['fejleszto@example.com']]);
        $landing = draftLanding(quizLanding());

        LandingServer::actingAs($this->owner)->tool(FejlesztesiKeres::class, [
            'cim' => 'Időjárás a tervezőben',
            'leiras' => 'A nyaralástervező mutassa a következő 3 nap időjárását.',
            'landing_id' => $landing->id,
        ])->assertOk()->assertSee('rögzítve');

        $request = DevelopmentRequest::sole();
        expect($request->user_id)->toBe($this->owner->id)
            ->and($request->landing_id)->toBe($landing->id)
            ->and($request->status)->toBe(DevelopmentRequestStatus::New);

        Mail::assertQueued(DevelopmentRequestCreated::class, fn (DevelopmentRequestCreated $mail) => $mail->hasTo('fejleszto@example.com')
            && str_contains($mail->render(), 'következő 3 nap időjárását'));

        $request->update(['status' => DevelopmentRequestStatus::Done, 'response' => 'Elkészült, a tervező mutatja.']);

        LandingServer::actingAs($this->owner)->tool(FejlesztesiKeresek::class)
            ->assertOk()
            ->assertSee(['Időjárás a tervezőben', 'Elkészült', 'Elkészült, a tervező mutatja.']);
    });

    it('hiányzó leírásnál mezőpontos magyar hibát ad', function () {
        LandingServer::actingAs($this->owner)->tool(FejlesztesiKeres::class, ['cim' => 'Valami', 'leiras' => ''])
            ->assertHasErrors(['Ezt meg kell adni']);

        expect(DevelopmentRequest::count())->toBe(0);
    });

    it('az adminban listázható és az állapota állítható', function () {
        $request = DevelopmentRequest::factory()->create();

        $this->actingAs($this->owner)
            ->get(DevelopmentRequestResource::getUrl('index', panel: 'admin'))
            ->assertOk()
            ->assertSee('Időjárás-előrejelzés a tervezőben');

        $this->actingAs($this->owner)
            ->get(DevelopmentRequestResource::getUrl('edit', ['record' => $request], panel: 'admin'))
            ->assertOk()
            ->assertSee('A nyaralástervező mutassa');
    });
});
