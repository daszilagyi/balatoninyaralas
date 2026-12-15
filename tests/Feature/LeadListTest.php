<?php

use App\Enums\UserRole;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\KampanyOsszesito;
use App\Mcp\Tools\LeadekLista;
use App\Models\McpLog;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['site.admin_emails' => ['tulajdonos@example.com', 'szerkeszto@example.com']]);
    $this->owner = User::factory()->admin()->create(['email' => 'tulajdonos@example.com']);
    $this->owner->forceFill(['mcp_can_read_leads' => true])->save();
    Mail::fake();

    $this->landing = publishedLanding(quizLanding());
    $this->travel(-3)->days();
    submitLead($this->landing, validSubmission(['first_name' => 'Anna', 'email' => 'anna@example.com', 'callback' => true]))->assertOk();
    $this->travelBack();
    submitLead($this->landing, validSubmission(['first_name' => 'Béla', 'email' => 'bela@example.com', 'phone' => '', 'locale' => 'en', 'answers' => ['utazok' => 'par', 'erdekel' => ['tura']], 'consent_marketing' => true, 'utm_campaign' => 'nyar']))->assertOk();
    submitLead($this->landing, validSubmission(['first_name' => 'Teszt', 'email' => 'teszt@example.com', 'test_token' => $this->landing->testToken()]))->assertOk();
});

it('a bemásolt cím alapján listázza a kitöltőket névvel, e-maillel és magyar válaszokkal', function () {
    $result = LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['cim' => $this->landing->liveUrl('hu')])
        ->assertOk()
        ->assertSee(['"db":2', 'anna@example.com', 'bela@example.com', '"nev":"Anna"', '+36 30 123 4567', '"Kik utaznak?":"Pár"', '"Mi érdekel?":"Túra"', '"kampany":"nyar"', '"visszahivast_ker":true'])
        ->assertDontSee(['teszt@example.com', '"teszt"']);

    expect(McpLog::sole())->ok->toBeTrue()->tool->toBe('leadek_lista')->message->toContain('2 lead adata');
});

it('felismeri az angol, a séma nélküli és az előnézeti címet is', function (string $variant) {
    $url = match ($variant) {
        'angol' => $this->landing->liveUrl('en'),
        'séma nélkül' => preg_replace('~^https?://~', '', $this->landing->liveUrl('hu')),
        'csak az út' => '/ajanlat/nyaralastervezo',
        'előnézet' => $this->landing->previewUrl('hu'),
    };

    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['cim' => $url])
        ->assertOk()
        ->assertSee('"db":2');
})->with(['angol', 'séma nélkül', 'csak az út', 'előnézet']);

it('más domain és ismeretlen cím esetén érthető hibát ad', function () {
    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['cim' => 'https://pelsocamping.hu/landing/tavasz'])
        ->assertHasErrors(['nem ebben a rendszerben vannak']);

    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['cim' => rtrim(config('app.url'), '/').'/ajanlat/nincs-ilyen'])
        ->assertHasErrors(['nem találok landinget']);

    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, [])
        ->assertHasErrors(['melyik landing']);
});

it('időszakra szűr, és kérésre a teszteket is jelölve adja', function () {
    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['id' => $this->landing->id, 'napok' => 1])
        ->assertOk()
        ->assertSee('"db":1')
        ->assertDontSee('anna@example.com');

    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['id' => $this->landing->id, 'tesztek' => true])
        ->assertOk()
        ->assertSee(['"db":3', 'teszt@example.com', '"teszt":true']);
});

it('külön jog nélkül, illetve szerkesztőnek nem ad ki személyes adatot', function () {
    $this->owner->forceFill(['mcp_can_read_leads' => false])->save();
    LandingServer::actingAs($this->owner)
        ->tool(LeadekLista::class, ['id' => $this->landing->id])
        ->assertHasErrors(['nem kérheti le'])
        ->assertDontSee('anna@example.com');

    $editor = User::factory()->create(['email' => 'szerkeszto@example.com', 'role' => UserRole::Editor]);
    $editor->forceFill(['mcp_can_read_leads' => true])->save();
    LandingServer::actingAs($editor)
        ->tool(LeadekLista::class, ['id' => $this->landing->id])
        ->assertHasErrors(['nem kérheti le']);
});

it('a kampány-összesítő is elfogadja a bemásolt címet, személyes adat nélkül', function () {
    LandingServer::actingAs($this->owner)
        ->tool(KampanyOsszesito::class, ['cim' => $this->landing->liveUrl('hu')])
        ->assertOk()
        ->assertSee('"kitoltesek":2')
        ->assertDontSee('anna@example.com');
});

it('a jogot parancs adja, csak adminisztrátornak', function () {
    $editor = User::factory()->create(['email' => 'szerkeszto@example.com']);

    $this->artisan('user:mcp-leads', ['email' => 'szerkeszto@example.com'])->assertFailed();
    expect($editor->fresh()->mcp_can_read_leads)->toBeFalse();

    $this->artisan('user:mcp-leads', ['email' => 'Tulajdonos@Example.com', '--off' => true])->assertSuccessful();
    expect($this->owner->fresh()->mcp_can_read_leads)->toBeFalse();

    $this->artisan('user:mcp-leads', ['email' => 'tulajdonos@example.com'])->assertSuccessful();
    expect($this->owner->fresh()->canReadLeadsViaMcp())->toBeTrue();
});
