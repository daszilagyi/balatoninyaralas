<?php

use App\Mail\LeadNotification;
use App\Mail\LeadThankYou;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Support\Site;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Mail::fake();
    config([
        'site.admin_emails' => ['admin@example.com'],
        'site.brands.pelso.lead_recipients' => [],
        'site.brands.pelso.controller' => 'Pelso Kft.',
    ]);
});

/**
 * @param  array<string, mixed>  $settings
 */
function mailLanding(array $settings = [], ?string $emailBody = null): Landing
{
    $data = quizLanding();
    $data['settings'] = $settings;
    $data['blocks'][4]['text']['hu']['success_body'] = 'Hamarosan küldjük a tervet.';
    if ($emailBody !== null) {
        $data['blocks'][4]['text']['hu']['email_body'] = $emailBody;
    }

    return publishedLanding($data);
}

/**
 * @param  array<string, mixed>  $settings
 * @return array<string, string>
 */
function settingsErrors(array $settings): array
{
    $data = quizLanding();
    $data['settings'] = $settings;
    try {
        draftLanding($data);
    } catch (ValidationException $e) {
        return array_map(fn (array $messages) => $messages[0], $e->errors());
    }

    return [];
}

describe('levelek a kitöltés után', function () {
    it('köszönő levelet küld a látogatónak a nyelvén, és értesítőt a címzetteknek', function () {
        $landing = mailLanding(['lead_recipients' => ['Ertekesites@Example.com', 'iroda@example.com']]);

        submitLead($landing, validSubmission(['locale' => 'en']))->assertOk();

        Mail::assertQueued(LeadThankYou::class, fn (LeadThankYou $mail) => $mail->hasTo('anna@example.com') && $mail->locale === 'en');
        Mail::assertQueued(LeadNotification::class, fn (LeadNotification $mail) => $mail->hasTo('ertekesites@example.com') && $mail->hasTo('iroda@example.com'));
        Mail::assertQueuedCount(2);
    });

    it('az előnézetből érkező tesztkitöltés nem küld levelet', function () {
        $landing = draftLanding(quizLanding());

        submitLead($landing, validSubmission(['test_token' => $landing->testToken()]))->assertOk();

        expect(LandingSubmission::sole()->is_test)->toBeTrue();
        Mail::assertNothingQueued();
    });

    it('csapdamezős vagy hibás kitöltés nem küld levelet', function () {
        $landing = mailLanding();

        submitLead($landing, validSubmission(['website' => 'x']))->assertOk();
        submitLead($landing, validSubmission(['consent_privacy' => null]))->assertUnprocessable();

        Mail::assertNothingQueued();
    });

    it('saját címzett nélkül a márka címzettjei, végül az adminisztrátorok kapják', function () {
        $landing = mailLanding();
        submitLead($landing, validSubmission());
        Mail::assertQueued(LeadNotification::class, fn ($mail) => $mail->hasTo('admin@example.com'));

        config(['site.brands.pelso.lead_recipients' => ['pelso@example.com']]);
        expect($landing->fresh()->leadRecipients())->toBe(['pelso@example.com']);
    });

    it('az értesítőben nincs név, e-mail-cím, telefonszám és üzenet, csak összefoglaló és link', function () {
        $landing = mailLanding();
        submitLead($landing, validSubmission(['callback' => '1', 'message' => 'Titkos megjegyzés']));
        $lead = LandingSubmission::sole();

        $mail = new LeadNotification($lead);
        $html = $mail->render();

        expect($mail->envelope()->subject)->toContain('visszahívást kér')
            ->and($html)->toContain('Kik utaznak?')
            ->and($html)->toContain('Strand, Gasztro')
            ->and($html)->toContain('facebook / tavasz')
            ->and($html)->toContain('/admin/leadek/'.$lead->id)
            ->and($html)->not->toContain('Anna')
            ->and($html)->not->toContain('anna@example.com')
            ->and($html)->not->toContain('123 4567')
            ->and($html)->not->toContain('Titkos megjegyzés');
    });

    it('a köszönő levél a landing szövegét és a válaszokat mutatja', function () {
        $landing = mailLanding(emailBody: "Köszönjük!\nA terv & a szállás hamarosan érkezik.");
        submitLead($landing, validSubmission());

        $mail = new LeadThankYou(LandingSubmission::sole());
        $html = $mail->render();

        expect($mail->envelope()->subject)->toBe('Köszönjük!')
            ->and($mail->envelope()->from->name)->toBe('Pelso Camping')
            ->and($html)->toContain('Kedves Anna!')
            ->and($html)->toContain('Köszönjük!<br />')
            ->and($html)->toContain('A terv &amp; a szállás')
            ->and($html)->toContain('Mi érdekel?')
            ->and($html)->toContain('Adatkezelő: Pelso Kft.')
            ->and($html)->not->toContain('Hamarosan küldjük a tervet.');
    });

    it('a levél e-mail-szöveg nélkül a sikerüzenetet használja, és a szöveget nem értelmezi HTML-ként', function () {
        $data = quizLanding();
        $data['blocks'][4]['text']['hu']['email_body'] = '<b>vastag</b>';
        expect(fn () => draftLanding($data))->toThrow(ValidationException::class);

        $landing = mailLanding();
        submitLead($landing, validSubmission());
        expect((new LeadThankYou(LandingSubmission::sole()))->render())->toContain('Hamarosan küldjük a tervet.');
    });

    it('leiratkozó link és fejléc csak marketing-hozzájárulásnál van', function () {
        $landing = mailLanding();
        submitLead($landing, validSubmission(['consent_marketing' => '1']));
        $withConsent = new LeadThankYou(LandingSubmission::sole());

        expect($withConsent->render())->toContain('/leiratkozas/')
            ->and($withConsent->headers()->text)->toHaveKeys(['List-Unsubscribe', 'List-Unsubscribe-Post']);

        LandingSubmission::query()->delete();
        submitLead($landing, validSubmission());
        $without = new LeadThankYou(LandingSubmission::sole());

        expect($without->render())->not->toContain('/leiratkozas/')
            ->and($without->headers()->text)->toBe([]);
    });
});

describe('lead-címzettek beállítása', function () {
    it('a címeket kisbetűsíti, az ismétlést és az üres listát elhagyja', function () {
        $data = quizLanding();
        $data['settings'] = ['lead_recipients' => [' Iroda@Example.com', 'iroda@example.com', '']];
        expect(draftLanding($data)->workingCopy()['settings']['lead_recipients'])->toBe(['iroda@example.com']);

        $data['settings'] = ['lead_recipients' => []];
        expect(draftLanding($data)->workingCopy()['settings'])->not->toHaveKey('lead_recipients');
    });

    it('érvénytelen címet és túl sok címzettet mezőpontosan elutasít', function () {
        expect(settingsErrors(['lead_recipients' => ['jo@example.com', 'rossz-cim']]))
            ->toHaveKey('settings.lead_recipients.1')
            ->and(settingsErrors(['lead_recipients' => ['jo@example.com', 'rossz-cim']])['settings.lead_recipients.1'])->toContain('2. lead-címzett')
            ->and(settingsErrors(['lead_recipients' => array_map(fn ($i) => "c{$i}@example.com", range(1, 6))]))->toHaveKey('settings.lead_recipients')
            ->and(settingsErrors(['lead_recipients' => ['nev' => 'a@example.com']]))->toHaveKey('settings.lead_recipients');
    });

    it('a címzetteket az élő változatból veszi, nem a munkapéldányból', function () {
        $landing = mailLanding(['lead_recipients' => ['elo@example.com']]);
        $data = quizLanding();
        $data['settings'] = ['lead_recipients' => ['uj@example.com']];
        draftLanding($data, $landing);

        expect($landing->fresh()->leadRecipients())->toBe(['elo@example.com']);
    });
});

describe('leiratkozás', function () {
    it('a link megnyitása csak megerősítést kér, a gomb iratkoztat le – a cím minden leadjén', function () {
        $lead = LandingSubmission::factory()->marketing('anna@example.com')->create();
        $other = LandingSubmission::factory()->marketing('anna@example.com')->create();
        $stranger = LandingSubmission::factory()->marketing('mas@example.com')->create();

        $this->get($lead->unsubscribeUrl())->assertOk()->assertSee('Igen, leiratkozom');
        expect($lead->fresh()->hasMarketingConsent())->toBeTrue();

        $this->post($lead->unsubscribeUrl())->assertOk()->assertSee('Leiratkoztál');

        expect($lead->fresh()->hasMarketingConsent())->toBeFalse()
            ->and($other->fresh()->hasMarketingConsent())->toBeFalse()
            ->and($stranger->fresh()->hasMarketingConsent())->toBeTrue()
            ->and($lead->fresh()->consents['marketing'])->not->toBeNull();
    });

    it('a levelezőprogram egy kattintásos kérése CSRF-token nélkül is működik', function () {
        $lead = LandingSubmission::factory()->marketing()->create();

        $this->post($lead->unsubscribeUrl(), ['List-Unsubscribe' => 'One-Click'])->assertOk();

        expect($lead->fresh()->marketing_withdrawn_at)->not->toBeNull();
    });

    it('aláírás nélkül vagy hamisított azonosítóval nem működik', function () {
        $lead = LandingSubmission::factory()->marketing()->create();
        $victim = LandingSubmission::factory()->marketing()->create();

        $this->get("/leiratkozas/{$lead->id}")->assertForbidden();
        $this->post(str_replace("/leiratkozas/{$lead->id}", "/leiratkozas/{$victim->id}", $lead->unsubscribeUrl()))->assertForbidden();

        expect($victim->fresh()->hasMarketingConsent())->toBeTrue();
    });

    it('az oldal a lead nyelvén szól', function () {
        $lead = LandingSubmission::factory()->marketing()->create(['locale' => 'en']);

        $this->get($lead->unsubscribeUrl())->assertOk()->assertSee('Yes, unsubscribe me');
    });

    it('a leiratkozás foglalt webcím', function () {
        expect(Site::isReservedSlug('leiratkozas'))->toBeTrue();
    });
});
