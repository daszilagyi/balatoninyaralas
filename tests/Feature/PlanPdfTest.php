<?php

use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Jobs\SendPlan;
use App\Landing\PlanDocument;
use App\Mail\LeadNotification;
use App\Mail\LeadThankYou;
use App\Mail\PlanReady;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\KampanyOsszesito;
use App\Models\CatalogItem;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\User;
use App\Support\MailerLite;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

const PLAN = [
    '1. nap – délelőtt: Érkezés és beköltözés; délután: Strandolás a kemping partján; este: Naplemente-séta',
    '2. nap – délelőtt: Utolsó csobbanás, kijelentkezés',
];

beforeEach(function () {
    Mail::fake();
    config(['site.admin_emails' => ['admin@example.com']]);
    $this->travelTo(Carbon::parse('2027-04-10 14:20', 'Europe/Budapest'));
});

/** @param  array<string, mixed>  $settings */
function planLanding(array $settings = ['plan_pdf' => true], array $email = ['subject' => 'Köszönjük!', 'body' => 'Hamarosan küldjük a tervet.']): Landing
{
    return publishedLanding([
        'title' => ['hu' => 'Nyaralástervező'],
        'slug' => ['hu' => 'nyaralastervezo'],
        'html' => ['hu' => '<!DOCTYPE html><html><head></head><body>x</body></html>'],
        'email' => ['hu' => $email],
        'blocks' => [],
        'settings' => $settings,
    ]);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function planSubmission(array $overrides = []): array
{
    return array_replace([
        'locale' => 'hu',
        'first_name' => 'Anna',
        'email' => 'anna@example.com',
        'consent_privacy' => true,
        'answers' => ['utazok' => 'kisgyerek', 'fontos' => ['pihenes']],
        'result_key' => 'beachview',
        'result_summary' => 'Nektek a Beachview mobilházat ajánljuk.',
        'plan' => PLAN,
    ], $overrides);
}

describe('időzítés', function () {
    it('azonnali küldésnél egyetlen levél megy, PDF-fel, marketing-hozzájárulás nélkül is', function () {
        submitLead(planLanding(), planSubmission())->assertOk();
        Mail::assertNotQueued(LeadThankYou::class);

        $this->artisan('plan:send')->assertSuccessful();
        $this->artisan('plan:send')->assertSuccessful();

        Mail::assertSentCount(1);
        Mail::assertSent(PlanReady::class, function (PlanReady $mail) {
            $attachment = $mail->attachments()[0];

            return $mail->hasTo('anna@example.com')
                && $mail->envelope()->subject === 'Összeállítottuk a programodat'
                && $attachment->as === 'balatoni-programterv.pdf'
                && str_starts_with($attachment->attachWith(fn () => '', fn ($data) => $data()), '%PDF-');
        });
        expect(LandingSubmission::sole())->plan_sent_at->not->toBeNull()->plan_send_at->toBeNull()->plan_sends->toBe(1);
    });

    it('késleltetve a megadott időben megy ki; addig köszönőlevél jön, a terv nélkül', function () {
        submitLead(planLanding(['plan_pdf' => true, 'plan_pdf_delay' => 180]), planSubmission())->assertOk();
        $lead = LandingSubmission::sole();

        expect($lead->plan_send_at->equalTo(now()->addHours(3)))->toBeTrue()
            ->and((new LeadThankYou($lead))->render())->toContain('Hamarosan küldjük a tervet.')->not->toContain('Naplemente-séta');
        Mail::assertQueued(LeadThankYou::class);

        $this->travel(179)->minutes();
        $this->artisan('plan:send');
        Mail::assertNotSent(PlanReady::class);

        $this->travel(2)->minutes();
        $this->artisan('plan:send');
        Mail::assertSent(PlanReady::class, 1);
    });

    it('napszaknál a várakozás utáni első ilyen időpont számít', function (int $delay, string $time, string $expected) {
        $landing = planLanding(['plan_pdf' => true, 'plan_pdf_delay' => $delay, 'plan_pdf_time' => $time]);

        expect($landing->planSendAt()->timezone('Europe/Budapest')->format('Y-m-d H:i'))->toBe($expected);
    })->with([
        'ma este' => [0, '18:00', '2027-04-10 18:00'],
        'holnap reggel' => [0, '09:00', '2027-04-11 09:00'],
        'egy nap után, másnap reggelre már nem fér bele' => [1440, '09:00', '2027-04-12 09:00'],
    ]);

    it('kikapcsolva, terv nélkül és tesztnél nincs kiküldés', function () {
        $landing = planLanding([]);
        submitLead($landing, planSubmission())->assertOk();
        Mail::assertQueued(LeadThankYou::class);
        expect((new LeadThankYou(LandingSubmission::sole()))->render())->toContain('Naplemente-séta');

        $on = publishedLanding([...$landing->workingCopy(), 'settings' => ['plan_pdf' => true]], $landing);
        submitLead($on, planSubmission(['email' => 'b@example.com', 'plan' => []]))->assertOk();
        submitLead($on, planSubmission(['email' => 'c@example.com', 'test_token' => $on->testToken()]))->assertOk();

        expect(LandingSubmission::query()->whereNotNull('plan_send_at')->count())->toBe(0);
    });

    it('a hibás beállítást érthetően elutasítja', function (array $settings, string $key, string $message) {
        try {
            planLanding($settings);
            $this->fail('El kellett volna utasítani.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toHaveKey($key)
                ->and($exception->errors()[$key][0])->toContain($message);
        }
    })->with([
        'túl hosszú' => [['plan_pdf' => true, 'plan_pdf_delay' => 99999], 'settings.plan_pdf_delay', '30 nap'],
        'rossz napszak' => [['plan_pdf' => true, 'plan_pdf_time' => '25:00'], 'settings.plan_pdf_time', '09:00'],
    ]);
});

describe('tartalom', function () {
    it('a programok adatai név szerint a katalógusból jönnek, jóváhagyatlan tétel nem', function () {
        CatalogItem::factory()->create();
        CatalogItem::factory()->create(['verified_at' => null, 'text' => ['hu' => ['name' => 'Naplemente-séta', 'description' => 'Ellenőrizetlen leírás.']]]);
        CatalogItem::factory()->create(['data' => [...CatalogItem::factory()->definition()['data'], 'indoor' => true], 'text' => ['hu' => ['name' => 'Élményfürdő', 'description' => 'Fedett medencék.']]]);
        CatalogItem::factory()->accommodation()->create();
        submitLead(planLanding(), planSubmission());

        $data = PlanDocument::data(LandingSubmission::sole());

        expect($data['days'])->toHaveCount(2)
            ->and($data['days'][0]['title'])->toBe('1. nap')
            ->and($data['days'][0]['items'][0])->toBe(['slot' => 'délelőtt', 'name' => 'Érkezés és beköltözés'])
            ->and($data['days'][0]['items'][1])->toMatchArray(['slot' => 'délután', 'place' => 'Alsóörs', 'distance' => 2, 'description' => 'Fürdés, homokozás és napozás a saját partszakaszon.'])
            ->and($data['days'][0]['items'][2])->toBe(['slot' => 'este', 'name' => 'Naplemente-séta'])
            ->and($data['days'][1]['items'][0]['name'])->toBe('Utolsó csobbanás, kijelentkezés')
            ->and(array_column($data['rainy'], 'name'))->toBe(['Élményfürdő'])
            ->and($data['accommodation']['name'])->toBe('Beachview mobilház');
    });

    it('a beküldött szöveg nem lehet kód a PDF-ben', function () {
        submitLead(planLanding(), planSubmission(['first_name' => '<b>Anna</b>', 'plan' => ['1. nap – este: <script>alert(1)</script>']]));

        $html = view('pdf.plan', PlanDocument::data(LandingSubmission::sole()))->render();

        expect($html)->not->toContain('<script>')->not->toContain('<b>Anna')->toContain('&lt;script&gt;');
    });

    it('a levél szövege a landingen átírható', function () {
        $landing = planLanding(email: ['subject' => 'Köszönjük!', 'plan_subject' => 'Itt a hetetek', 'plan_body' => 'Jó tervezgetést!']);
        submitLead($landing, planSubmission());
        $mail = new PlanReady(LandingSubmission::sole());

        expect($mail->envelope()->subject)->toBe('Itt a hetetek')
            ->and($mail->render())->toContain('Jó tervezgetést!');
    });
});

describe('ismételt küldés ugyanarról az oldalról', function () {
    it('az utólagos visszahívás-kérés a meglévő leadet egészíti ki, új terv-levél nélkül', function () {
        $landing = planLanding();
        submitLead($landing, planSubmission());
        $this->artisan('plan:send');

        submitLead($landing, planSubmission(['callback' => true, 'phone' => '+36 30 123 4567', 'message' => 'Visszahívást kért.']))->assertOk();
        $this->artisan('plan:send');

        expect(LandingSubmission::sole())->callback_requested->toBeTrue()->phone->toBe('+36 30 123 4567');
        Mail::assertSent(PlanReady::class, 1);
        Mail::assertQueued(LeadNotification::class, 2);
    });

    it('az átírt terv újra kimegy, de legfeljebb háromszor', function () {
        $landing = planLanding();
        submitLead($landing, planSubmission());
        $this->artisan('plan:send');

        foreach (range(1, 4) as $round) {
            submitLead($landing, planSubmission(['plan' => ["1. nap – este: Változat {$round}"]]))->assertOk();
            $this->artisan('plan:send');
        }

        Mail::assertSent(PlanReady::class, 3);
        expect(LandingSubmission::sole()->details['plan'])->toBe(['1. nap – este: Változat 4']);
    });

    it('más válaszok vagy más telefonszám új lead', function () {
        $landing = planLanding();
        submitLead($landing, planSubmission(['phone' => '+36 30 111 1111']));
        submitLead($landing, planSubmission(['phone' => '+36 30 222 2222']));
        submitLead($landing, planSubmission(['answers' => ['utazok' => 'par']]));

        expect(LandingSubmission::count())->toBe(3);
    });
});

describe('admin', function () {
    beforeEach(function () {
        $this->owner = User::factory()->create(['email' => 'admin@example.com']);
        $this->actingAs($this->owner);
        submitLead(planLanding(['plan_pdf' => true, 'plan_pdf_delay' => 1440]), planSubmission());
        $this->lead = LandingSubmission::sole();
    });

    it('a kiküldés átidőzíthető, leállítható, a PDF letölthető', function () {
        $page = Livewire::test(ViewLead::class, ['record' => $this->lead->getKey()])->assertSee('Időzítve – 2027. 04. 11. 14:20');

        $page->callAction('planSchedule', ['plan_send_at' => '2027-04-15 08:00'])->assertHasNoFormErrors();
        expect($this->lead->fresh()->plan_send_at->timezone('Europe/Budapest')->format('Y-m-d H:i'))->toBe('2027-04-15 08:00');

        $page->callAction('planPdf')->assertFileDownloaded('balatoni-programterv.pdf');

        $page->callAction('planCancel');
        expect($this->lead->fresh()->plan_send_at)->toBeNull();
    });

    it('a végleg sikertelen küldés oka látszik a leaden, az összesítő számol', function () {
        (new SendPlan($this->lead))->failed(null);

        Livewire::test(ViewLead::class, ['record' => $this->lead->getKey()])->assertSee('többszöri próbálkozásra sem sikerült');
        LandingServer::actingAs($this->owner)->tool(KampanyOsszesito::class)->assertOk()->assertSee('"programterv_pdf":{"elkuldve":0,"idozitve":1}');
    });
});

describe('a levelet a MailerLite küldi', function () {
    beforeEach(function () {
        config(['site.brands.pelso.mailerlite' => ['api_key' => 'teszt-kulcs', 'group_id' => '1001', 'webhook_secret' => 'titok']]);
        $this->landing = planLanding(['plan_pdf' => true, 'plan_newsletter' => true]);
    });

    /** A MailerLite válaszai: a feliratkozó állapota, és hogy a fiókban megvan-e a link mezője. */
    function fakePlanHandOver(string $status = 'active', bool $fieldExists = true, int $updateStatus = 200): void
    {
        Http::fake([
            MailerLite::BASE_URL.'/groups?*' => Http::response(['data' => []]),
            MailerLite::BASE_URL.'/groups' => Http::response(['data' => ['id' => '2002', 'name' => 'Kampány']], 201),
            MailerLite::BASE_URL.'/subscribers' => Http::response(['data' => ['id' => '1']]),
            MailerLite::BASE_URL.'/subscribers/*' => fn (Request $request) => $request->method() === 'PUT'
                ? Http::response(['data' => ['fields' => $fieldExists ? $request['fields'] : ['name' => 'Anna']]], $updateStatus)
                : Http::response(['data' => ['id' => '1', 'status' => $status]]),
        ]);
    }

    it('a hozzájárulást adó vendég linkje a MailerLite-ba kerül, saját levél nem megy, a link a PDF-et nyitja', function () {
        fakePlanHandOver();
        submitLead($this->landing, planSubmission(['consent_marketing' => true]))->assertOk();
        $this->artisan('plan:send');

        $lead = LandingSubmission::sole();
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->data() === ['fields' => ['programterv_link' => $lead->planUrl().'?v=1']]);
        Mail::assertNotSent(PlanReady::class);
        expect($lead)->plan_channel->toBe('mailerlite')->plan_sends->toBe(1);

        // A MailerLite mérési paramétereket fűzhet a linkhez.
        $response = $this->get($lead->planUrl().'?v=1&utm_source=mailerlite')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        expect($response->getContent())->toStartWith('%PDF-');
        $this->get('/programterv/'.str_repeat('a', 40))->assertNotFound();
    });

    it('az átírt tervnél a mező értéke is változik, hogy a levél újra elinduljon', function () {
        fakePlanHandOver();
        submitLead($this->landing, planSubmission(['consent_marketing' => true]));
        $this->artisan('plan:send');
        submitLead($this->landing, planSubmission(['consent_marketing' => true, 'plan' => ['1. nap – este: Új program']]));
        $this->artisan('plan:send');

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && str_ends_with($request['fields']['programterv_link'], '?v=2'));
    });

    it('hozzájárulás nélkül semmi nem megy a MailerLite-ba, a saját levelünk viszi a PDF-et', function () {
        Http::fake();
        submitLead($this->landing, planSubmission());
        $this->artisan('plan:send');

        Http::assertNothingSent();
        Mail::assertSent(PlanReady::class, 1);
        expect(LandingSubmission::sole()->plan_channel)->toBe('email');
    });

    it('ha a MailerLite nem tudja kiküldeni, a saját levelünk megy', function (string $status, bool $fieldExists, int $updateStatus) {
        fakePlanHandOver($status, $fieldExists, $updateStatus);
        submitLead($this->landing, planSubmission(['consent_marketing' => true]));
        $this->artisan('plan:send');

        Mail::assertSent(PlanReady::class, 1);
        expect(LandingSubmission::sole()->plan_channel)->toBe('email');
    })->with([
        'megerősítésre vár' => ['unconfirmed', true, 200],
        'visszapattanó cím' => ['bounced', true, 200],
        'hiányzik a mező' => ['active', false, 200],
        'hibát jelez' => ['active', true, 500],
    ]);

    it('a beállítás nélkül a hozzájárulást adónak is a saját levelünk megy', function () {
        fakePlanHandOver();
        $landing = publishedLanding([...$this->landing->workingCopy(), 'settings' => ['plan_pdf' => true]], $this->landing);
        submitLead($landing, planSubmission(['consent_marketing' => true]));
        $this->artisan('plan:send');

        Http::assertNotSent(fn (Request $request) => $request->method() === 'PUT');
        Mail::assertSent(PlanReady::class, 1);
    });
});
