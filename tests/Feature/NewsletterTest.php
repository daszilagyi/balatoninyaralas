<?php

use App\Enums\NewsletterStatus;
use App\Filament\Resources\Leads\LeadResource;
use App\Jobs\SubscribeToNewsletter;
use App\Jobs\UnsubscribeFromNewsletter;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\KampanyOsszesito;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\User;
use App\Support\MailerLite;
use App\Support\Site;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

const ML = 'https://connect.mailerlite.com/api';

beforeEach(function () {
    Mail::fake();
    Http::preventStrayRequests();
    config([
        'site.admin_emails' => ['admin@example.com'],
        'site.brands.pelso.mailerlite' => ['api_key' => 'titkos-kulcs', 'group_id' => '42', 'webhook_secret' => 'webhook-titok'],
    ]);
});

/** Hozzájárulást adó, még át nem adott lead egy publikált landingen. */
function newsletterLead(string $email = 'anna@example.com', array $attributes = []): LandingSubmission
{
    $landing = Landing::query()->first() ?? publishedLanding(quizLanding());

    return LandingSubmission::factory()->marketing($email)->create(['landing_id' => $landing->id, 'name' => 'Anna', ...$attributes]);
}

/** @param  array<string, mixed>|null  $existing  a MailerLite-ban már meglévő feliratkozó */
function fakeMailerLite(?array $existing = null): void
{
    Http::fake([
        ML.'/subscribers/*' => fn (Request $request) => $request->method() === 'GET' && $existing === null
            ? Http::response(['message' => 'Resource not found.'], 404)
            : Http::response(['data' => $existing]),
        ML.'/subscribers' => Http::response(['data' => ['id' => '1']], 201),
    ]);
}

/** @param  array<string, mixed>  $payload */
function mailerLiteWebhook(array $payload, string $secret = 'webhook-titok'): TestResponse
{
    $body = json_encode($payload);

    return test()->call('POST', '/mailerlite/webhook/pelso', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_SIGNATURE' => hash_hmac('sha256', $body, $secret),
    ], content: $body);
}

describe('átadás a MailerLite-nak', function () {
    it('a hozzájárulást adó kitöltő átkerül: csak név, cím, nyelv, landing és a hozzájárulás ideje', function () {
        fakeMailerLite();

        submitLead(publishedLanding(quizLanding()), validSubmission(['consent_marketing' => '1', 'message' => 'Titkos']))->assertOk();

        $lead = LandingSubmission::sole();
        expect($lead->newsletter_status)->toBe(NewsletterStatus::Synced);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer titkos-kulcs')
            && $request->data() === [
                'email' => 'anna@example.com',
                'fields' => ['name' => 'Anna', 'nyelv' => 'hu', 'landing' => 'Nyaralástervező'],
                'groups' => ['42'],
                'opted_in_at' => now()->parse($lead->consents['marketing']['at'])->utc()->format('Y-m-d H:i:s'),
            ]);
    });

    it('hozzájárulás nélkül, tesztkitöltésnél és kikapcsolt kapcsolatnál semmi nem megy ki', function () {
        Http::fake();
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission())->assertOk();
        submitLead($landing, validSubmission(['consent_marketing' => '1', 'test_token' => $landing->testToken()]))->assertOk();
        config(['site.brands.pelso.mailerlite.api_key' => null]);
        submitLead($landing, validSubmission(['consent_marketing' => '1']))->assertOk();
        $this->artisan('newsletter:sync')->assertSuccessful();

        Http::assertNothingSent();
    });

    it('a MailerLite hibája nem akasztja meg a kitöltést, és az ütemező pótolja', function () {
        Http::fake([ML.'/*' => Http::sequence()
            ->push(['message' => 'Server Error'], 500)
            ->push(['message' => 'Resource not found.'], 404)
            ->push(['data' => ['id' => '1']], 201)]);

        submitLead(publishedLanding(quizLanding()), validSubmission(['consent_marketing' => '1']))->assertOk();
        expect(LandingSubmission::sole()->newsletter_status)->toBe(NewsletterStatus::Failed);

        $this->artisan('newsletter:sync')->assertSuccessful();
        expect(LandingSubmission::sole())
            ->newsletter_status->toBe(NewsletterStatus::Synced)
            ->newsletter_note->toBeNull();
    });

    it('a hálózati hiba is újrapróbálható', function () {
        Http::fake([ML.'/*' => Http::failedConnection()]);
        $lead = newsletterLead();
        SubscribeToNewsletter::dispatch($lead);
        expect($lead->fresh()->newsletter_status)->toBe(NewsletterStatus::Failed)
            ->and(LandingSubmission::query()->awaitingNewsletter()->count())->toBe(1);
    });

    it('a hibás címet nem próbálja újra, a beállítási hibát igen', function (string $field, NewsletterStatus $status, int $waiting) {
        Http::fake([
            ML.'/subscribers/*' => Http::response([], 404),
            ML.'/subscribers' => Http::response(['message' => 'The given data was invalid.', 'errors' => [$field => ['invalid']]], 422),
        ]);
        $lead = newsletterLead();
        SubscribeToNewsletter::dispatch($lead);

        expect($lead->fresh()->newsletter_status)->toBe($status)
            ->and(LandingSubmission::query()->awaitingNewsletter()->count())->toBe($waiting);
    })->with([
        'cím' => ['email', NewsletterStatus::Rejected, 0],
        'csoport' => ['groups.0', NewsletterStatus::Failed, 1],
    ]);

    it('a pótlás csak az élő hozzájárulást adó, át nem adott leadeket veszi', function () {
        Queue::fake();
        $waiting = newsletterLead();
        newsletterLead('b@example.com', ['marketing_withdrawn_at' => now()]);
        newsletterLead('c@example.com', ['newsletter_status' => NewsletterStatus::Synced]);
        newsletterLead('d@example.com', ['is_test' => true]);
        LandingSubmission::factory()->create(['landing_id' => $waiting->landing_id]);

        $this->artisan('newsletter:sync')->assertSuccessful();

        Queue::assertPushed(SubscribeToNewsletter::class, 1);
        Queue::assertPushed(SubscribeToNewsletter::class, fn ($job) => $job->submission->is($waiting));
    });

    it('a sorban várakozás közben leiratkozott lead nem megy át', function () {
        Http::fake();
        $lead = newsletterLead();
        $job = new SubscribeToNewsletter($lead);
        $lead->withdrawMarketing();

        dispatch(unserialize(serialize($job)));

        Http::assertNothingSent();
    });
});

describe('korábban leiratkozott feliratkozó', function () {
    it('az új, későbbi hozzájárulás visszahozza', function () {
        fakeMailerLite(['id' => '1', 'status' => 'unsubscribed', 'unsubscribed_at' => now()->subMonth()->utc()->format('Y-m-d H:i:s')]);
        $lead = newsletterLead();

        SubscribeToNewsletter::dispatch($lead);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['resubscribe'] === true);
        expect($lead->fresh()->newsletter_status)->toBe(NewsletterStatus::Synced);
    });

    it('a hozzájárulás után leiratkozottat nem iratja vissza, hanem itt is leiratkoztatja', function (?string $unsubscribedAt) {
        $unsubscribedAt = $unsubscribedAt === null ? null : now()->utc()->modify($unsubscribedAt)->format('Y-m-d H:i:s');
        fakeMailerLite(['id' => '1', 'status' => 'unsubscribed', 'unsubscribed_at' => $unsubscribedAt]);
        $lead = newsletterLead();

        SubscribeToNewsletter::dispatch($lead);

        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
        expect($lead->fresh()->hasMarketingConsent())->toBeFalse();
    })->with(['később' => '+1 hour', 'ismeretlen időpont' => null]);

    it('a visszapattanó és a spamnek jelölt címet nem aktiválja újra', function (string $status) {
        fakeMailerLite(['id' => '1', 'status' => $status, 'unsubscribed_at' => null]);
        $lead = newsletterLead();

        SubscribeToNewsletter::dispatch($lead);

        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
        expect($lead->fresh()->newsletter_status)->toBe(NewsletterStatus::Rejected);
    })->with(['bounced', 'junk']);
});

describe('leiratkozás mindkét irányban', function () {
    it('a saját leiratkozó link a MailerLite-ban is leiratkoztat', function () {
        fakeMailerLite(['id' => '77', 'status' => 'active']);
        $lead = newsletterLead();

        $this->post($lead->unsubscribeUrl())->assertOk();

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === ML.'/subscribers/77'
            && $request->data() === ['status' => 'unsubscribed']);
    });

    it('nem iratkoztat le, ha közben új hozzájárulás érkezett, és hibánál újrapróbálja', function () {
        Http::fake([ML.'/*' => Http::response([], 500)]);
        newsletterLead('uj@example.com');

        (new UnsubscribeFromNewsletter('pelso', 'uj@example.com'))->handle();
        Http::assertNothingSent();

        expect(fn () => (new UnsubscribeFromNewsletter('pelso', 'mas@example.com'))->handle())->toThrow(RequestException::class);
    });

    it('a MailerLite-ban történt leiratkozás itt is visszavonja a hozzájárulást', function (array $payload) {
        $lead = newsletterLead();
        $stranger = newsletterLead('mas@example.com');

        mailerLiteWebhook($payload)->assertNoContent();

        expect($lead->fresh()->hasMarketingConsent())->toBeFalse()
            ->and($stranger->fresh()->hasMarketingConsent())->toBeTrue();
    })->with([
        'egyszerű' => [['event' => 'subscriber.unsubscribed', 'email' => 'Anna@example.com', 'status' => 'unsubscribed']],
        'spamjelölés, kötegelt' => [['events' => [['type' => 'subscriber.spam_reported', 'subscriber' => ['email' => 'anna@example.com']]], 'total' => 1]],
    ]);

    it('hamis aláírást elutasít, más eseményre nem tesz semmit', function () {
        $lead = newsletterLead();
        $payload = ['event' => 'subscriber.unsubscribed', 'email' => 'anna@example.com'];

        mailerLiteWebhook($payload, 'rossz-titok')->assertForbidden();
        $this->postJson('/mailerlite/webhook/pelso', $payload)->assertForbidden();
        mailerLiteWebhook(['event' => 'subscriber.updated', 'email' => 'anna@example.com'])->assertNoContent();

        expect($lead->fresh()->hasMarketingConsent())->toBeTrue();

        config(['site.brands.pelso.mailerlite.webhook_secret' => null]);
        mailerLiteWebhook($payload, '')->assertNotFound();
        expect(Site::isReservedSlug('mailerlite'))->toBeTrue();
    });
});

describe('áttekintés és beállítás', function () {
    it('az összesítő az átadott feliratkozókat számolja, személyes adat nélkül', function () {
        $owner = User::factory()->create(['email' => 'admin@example.com']);
        newsletterLead('a@example.com', ['newsletter_status' => NewsletterStatus::Synced]);
        newsletterLead('b@example.com');
        newsletterLead('c@example.com', ['newsletter_status' => NewsletterStatus::Rejected]);

        LandingServer::actingAs($owner)->tool(KampanyOsszesito::class)
            ->assertOk()
            ->assertSee('"hirlevel_lista":{"atadva":1,"varakozik":1,"nem_adhato_at":1}')
            ->assertDontSee('a@example.com');
    });

    it('a lead adatlapja mutatja az átadás állapotát és a hiba okát', function () {
        $owner = User::factory()->create(['email' => 'admin@example.com']);
        $lead = newsletterLead(attributes: ['newsletter_status' => NewsletterStatus::Failed, 'newsletter_status_at' => now(), 'newsletter_note' => 'A MailerLite nem érhető el.']);

        $this->actingAs($owner)
            ->get(LeadResource::getUrl('view', ['record' => $lead], panel: 'admin'))
            ->assertOk()
            ->assertSee('Sikertelen, újrapróbáljuk')
            ->assertSee('A MailerLite nem érhető el.');
    });

    it('a beállító parancs csak a hiányzót hozza létre, és kiírja a .env sorait', function () {
        config(['site.brands.pelso.mailerlite' => ['api_key' => 'titkos-kulcs', 'group_id' => null, 'webhook_secret' => null]]);
        expect(MailerLite::brands())->toBe([]);

        Http::fake([
            ML.'/fields?*' => Http::response(['data' => [['key' => 'name'], ['key' => 'nyelv']]]),
            ML.'/fields' => Http::response(['data' => ['key' => 'landing']], 201),
            ML.'/groups?*' => Http::response(['data' => []]),
            ML.'/groups' => Http::response(['data' => ['id' => '99', 'name' => 'Weboldal – Pelso Camping']], 201),
            ML.'/webhooks' => fn (Request $request) => $request->method() === 'GET'
                ? Http::response(['data' => []])
                : Http::response(['data' => ['id' => '5', 'secret' => 'uj-titok']]),
        ]);

        $this->artisan('mailerlite:setup')
            ->expectsOutputToContain('BRAND_PELSO_MAILERLITE_GROUP_ID=99')
            ->expectsOutputToContain('BRAND_PELSO_MAILERLITE_WEBHOOK_SECRET=uj-titok')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->url() === ML.'/webhooks' && $request->method() === 'POST'
            && str_ends_with($request['url'], '/mailerlite/webhook/pelso')
            && $request['events'] === ['subscriber.unsubscribed', 'subscriber.spam_reported']);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST' && $request['name'] === 'Nyelv');
    });

    it('a beállító parancs kulcs nélkül vagy hibás kulccsal érthetően leáll', function () {
        Http::fake([ML.'/*' => Http::response(['message' => 'Unauthenticated.'], 401)]);
        $this->artisan('mailerlite:setup')->expectsOutputToContain('401')->assertFailed();

        config(['site.brands.pelso.mailerlite.api_key' => null]);
        $this->artisan('mailerlite:setup')->expectsOutputToContain('Nincs API-kulcs')->assertFailed();
    });
});
