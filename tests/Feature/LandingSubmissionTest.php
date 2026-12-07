<?php

use App\Enums\LeadStatus;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $data
 * @return array<string, string>
 */
function quizErrors(array $data): array
{
    try {
        draftLanding($data);
    } catch (ValidationException $e) {
        return array_map(fn (array $messages) => $messages[0], $e->errors());
    }

    return [];
}

/**
 * @param  array<string, mixed>  $payload
 */
function submitLead(Landing $landing, array $payload, bool $json = true, ?string $origin = 'default'): TestResponse
{
    $test = test();
    if ($origin !== null) {
        $test->withHeader('Origin', $origin === 'default' ? rtrim(config('app.url'), '/') : $origin);
    }

    return $json
        ? $test->postJson("/kuldes/{$landing->id}", $payload)
        : $test->post("/kuldes/{$landing->id}", $payload);
}

describe('kvíz és űrlap a sémában', function () {
    it('a kvízes, űrlapos landing menthető és publikálható', function () {
        expect(quizErrors(quizLanding()))->toBe([]);

        publishedLanding(quizLanding());
        $this->get('/ajanlat/nyaralastervezo')->assertOk()
            ->assertSee('data-quiz', false)
            ->assertSee('name="answers[erdekel][]"', false)
            ->assertSee('form="lead-form"', false)
            ->assertSee('id="lead-form"', false)
            ->assertSee('action="'.rtrim(config('app.url'), '/').'/kuldes/', false)
            ->assertSee('name="website"', false)
            ->assertDontSee('name="test_token"', false);
    });

    it('űrlap nélkül a kvízes landing nem publikálható', function () {
        $data = quizLanding();
        array_pop($data['blocks']);

        expect(quizErrors($data))->toBe([])
            ->and(Landing::missingMessages($data, 'hu')['blocks'])->toContain('Lead-űrlap');
    });

    it('legfeljebb egy kvíz és egy űrlap lehet', function () {
        $data = quizLanding();
        $data['blocks'][] = $data['blocks'][3];

        expect(quizErrors($data)['blocks'])->toContain('legfeljebb egy „Kvíz”');
    });

    it('a kérdés- és válaszkulcsoknak egyedinek és gépi alakúnak kell lennie', function () {
        $data = quizLanding();
        $data['blocks'][3]['data']['steps'][1]['key'] = 'utazok';
        $data['blocks'][3]['data']['steps'][0]['options'][1]['key'] = 'par';
        $data['blocks'][3]['data']['steps'][1]['options'][2]['key'] = 'Gasztró!';

        $errors = quizErrors($data);

        expect($errors)->toHaveKeys([
            'blocks.3.data.steps.1.key',
            'blocks.3.data.steps.0.options.1.key',
            'blocks.3.data.steps.1.options.2.key',
        ])->and($errors['blocks.3.data.steps.1.key'])->toContain('kétszer');
    });

    it('a fordítás nem tartalmazhat több kérdést, mint a szerkezet', function () {
        $data = quizLanding();
        $data['blocks'][3]['text']['en']['steps'][] = ['question' => 'Extra?', 'options' => [['label' => 'a'], ['label' => 'b']]];

        expect(quizErrors($data)['blocks.3.text.en.steps'])->toContain('több kérdés szövege');
    });

    it('hiányzó angol válaszszövegnél csak a magyar változat él', function () {
        $data = quizLanding();
        array_pop($data['blocks'][3]['text']['en']['steps'][1]['options']);
        $landing = publishedLanding($data);

        expect($landing->liveLocales())->toBe(['hu'])
            ->and(Landing::missingMessages($data, 'en'))->toHaveKey('blocks.3.text.en.steps.1.options');
    });

    it('az űrlapon mindig kell e-mail-cím, és egy mező nem ismétlődhet', function () {
        $data = quizLanding();
        $data['blocks'][4]['data']['fields'] = [['name' => 'first_name'], ['name' => 'first_name']];

        $errors = quizErrors($data);

        expect($errors)->toHaveKeys(['blocks.4.data.fields', 'blocks.4.data.fields.1.name']);
    });

    it('a „legfeljebb” csak többválasztós kérdésnél adható meg', function () {
        $data = quizLanding();
        $data['blocks'][3]['data']['steps'][0]['max'] = 2;

        expect(quizErrors($data))->toHaveKey('blocks.3.data.steps.0.max');
    });

    it('az előnézet űrlapja tesztjelzőt kap', function () {
        $landing = draftLanding(quizLanding());

        $this->get($landing->previewUrl('hu'))->assertOk()
            ->assertSee('name="test_token" value="'.$landing->testToken().'"', false);
    });
});

describe('beküldés', function () {
    it('érvényes kitöltést tárol: titkosított kapcsolat, válaszok, hozzájárulás, UTM, élő változat', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(['consent_marketing' => '1', 'callback' => '1']))->assertOk()->assertJson(['ok' => true]);

        $lead = LandingSubmission::sole();
        expect($lead->email)->toBe('anna@example.com')
            ->and($lead->name)->toBe('Anna')
            ->and($lead->phone)->toBe('+36 30 123 4567')
            ->and($lead->details)->toBe(['party_size' => 4])
            ->and($lead->answers)->toBe(['utazok' => 'csalad', 'erdekel' => ['strand', 'gasztro']])
            ->and($lead->consents['privacy']['version'])->toBe(config('site.consent_version'))
            ->and($lead->hasMarketingConsent())->toBeTrue()
            ->and($lead->callback_requested)->toBeTrue()
            ->and($lead->utm)->toBe(['utm_source' => 'facebook', 'utm_campaign' => 'tavasz'])
            ->and($lead->landing_revision_id)->toBe($landing->revisions()->where('event', 'published')->value('id'))
            ->and($lead->status)->toBe(LeadStatus::New)
            ->and($lead->is_test)->toBeFalse();

        $raw = (array) DB::table('landing_submissions')->first();
        expect(implode(' ', array_filter($raw, 'is_string')))
            ->not->toContain('anna@example.com')
            ->not->toContain('Anna')
            ->not->toContain('123 4567');
    });

    it('marketing-hozzájárulás és visszahívás nélkül nem jelöli őket', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission())->assertOk();

        $lead = LandingSubmission::sole();
        expect($lead->hasMarketingConsent())->toBeFalse()->and($lead->callback_requested)->toBeFalse();
    });

    it('idegen vagy hiányzó Origin esetén elutasít', function (?string $origin) {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(), origin: $origin)->assertForbidden();
        expect(LandingSubmission::count())->toBe(0);
    })->with(['idegen' => 'https://evil.example.com', 'http' => 'http://mybalatonholiday.test', 'hiányzó' => null, 'null' => 'null']);

    it('kitöltött csapdamezőnél sikert mutat, de nem tárol', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(['website' => 'http://spam.example']))->assertOk();
        expect(LandingSubmission::count())->toBe(0);
    });

    it('hozzájárulás nélkül elutasít, a látogató nyelvén', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(['consent_privacy' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.consent_privacy.0', 'A küldéshez el kell fogadnod az adatkezelést.');

        submitLead($landing, validSubmission(['locale' => 'en', 'consent_privacy' => null, 'email' => 'rossz']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.consent_privacy.0', 'Please accept the data processing to send the form.')
            ->assertJsonPath('errors.email.0', 'Please enter a valid email address.');

        expect(LandingSubmission::count())->toBe(0);
    });

    it('a kötelező mezőket az űrlap beállítása szerint ellenőrzi', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(['first_name' => '', 'email' => '', 'phone' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'email'])
            ->assertJsonMissingValidationErrors(['phone']);
    });

    it('ismeretlen kérdéskulcsot elutasít', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(['answers' => ['utazok' => 'par', 'erdekel' => ['tura'], 'hack' => 'x']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['answers']);
    });

    it('hibás vagy hiányzó választ a kérdésnél jelez', function (array $answers, string $key) {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(['answers' => $answers]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["answers.{$key}"]);
    })->with([
        'hiányzó kérdés' => [['utazok' => 'par'], 'erdekel'],
        'ismeretlen válasz' => [['utazok' => 'egyedul', 'erdekel' => ['tura']], 'utazok'],
        'több válasz egyválasztósnál' => [['utazok' => ['par', 'csalad'], 'erdekel' => ['tura']], 'utazok'],
        'túl sok jelölés' => [['utazok' => 'par', 'erdekel' => ['strand', 'tura', 'gasztro']], 'erdekel'],
        'ismétlődő jelölés' => [['utazok' => 'par', 'erdekel' => ['tura', 'tura']], 'erdekel'],
        'tömb a válaszban' => [['utazok' => 'par', 'erdekel' => [['x']]], 'erdekel'],
    ]);

    it('a hiányzó kérdés üzenete a kérdést is megnevezi', function () {
        $landing = publishedLanding(quizLanding());

        $errors = submitLead($landing, validSubmission(['answers' => ['utazok' => 'par']]))->json('errors');

        expect($errors['answers.erdekel'][0])->toBe('Válaszolj erre a kérdésre: Mi érdekel?');
    });

    it('az élő kvíz szerint ellenőriz, nem a munkapéldány szerint', function () {
        $landing = publishedLanding(quizLanding());
        $data = quizLanding();
        $data['blocks'][3]['data']['steps'][] = ['key' => 'uj', 'options' => [['key' => 'a'], ['key' => 'b']]];
        draftLanding($data, $landing);

        submitLead($landing, validSubmission())->assertOk();
        submitLead($landing, validSubmission(['answers' => validSubmission()['answers'] + ['uj' => 'a']]))
            ->assertJsonValidationErrors(['answers']);
    });

    it('piszkozatra és nem élő nyelvre nem fogad kitöltést', function () {
        $draft = draftLanding(quizLanding());
        submitLead($draft, validSubmission())->assertNotFound();

        $data = quizLanding();
        $data['blocks'][4]['text']['en']['submit_label'] = null;
        $landing = publishedLanding(array_replace($data, ['slug' => ['hu' => 'masik', 'en' => 'other']]));
        submitLead($landing, validSubmission(['locale' => 'en']))->assertNotFound();
        submitLead($landing, validSubmission(['locale' => 'xx']))->assertNotFound();
    });

    it('űrlap nélküli landingre nem fogad kitöltést', function () {
        $landing = publishedLanding(bilingualLanding());

        submitLead($landing, validSubmission(['answers' => []]))->assertNotFound();
    });

    it('az előnézetből érkező kitöltés tesztként tárolódik, a munkapéldány szerint', function () {
        $landing = draftLanding(quizLanding());

        submitLead($landing, validSubmission(['test_token' => $landing->testToken()]))->assertOk();
        submitLead($landing, validSubmission(['test_token' => 'hamis']))->assertNotFound();

        $lead = LandingSubmission::sole();
        expect($lead->is_test)->toBeTrue()->and($lead->landing_revision_id)->toBeNull();
    });

    it('JavaScript nélkül egyszerű köszönő- vagy hibaoldalt ad', function () {
        $landing = publishedLanding(quizLanding());

        submitLead($landing, validSubmission(), json: false)->assertOk()->assertSee('Köszönjük, megkaptuk!');
        submitLead($landing, validSubmission(['locale' => 'en', 'consent_privacy' => null]), json: false)
            ->assertUnprocessable()
            ->assertSee('Please accept the data processing to send the form.');
    });

    it('percenként legfeljebb 5 beküldést enged egy címről', function () {
        $landing = publishedLanding(quizLanding());

        foreach (range(1, 5) as $i) {
            submitLead($landing, validSubmission())->assertOk();
        }

        submitLead($landing, validSubmission())->assertTooManyRequests();
        expect(LandingSubmission::count())->toBe(5);
    });
});

describe('megőrzés', function () {
    it('a 12 hónapnál régebbi leadek és a 30 napnál régebbi tesztek törlődnek', function () {
        $old = LandingSubmission::factory()->create(['created_at' => now()->subMonths(12)->subDay()]);
        $recent = LandingSubmission::factory()->create(['created_at' => now()->subMonths(11)]);
        $oldTest = LandingSubmission::factory()->test()->create(['created_at' => now()->subDays(31)]);
        $recentTest = LandingSubmission::factory()->test()->create(['created_at' => now()->subDays(5)]);

        $this->artisan('model:prune', ['--model' => [LandingSubmission::class]])->assertSuccessful();

        expect(LandingSubmission::pluck('id')->sort()->values()->all())->toBe([$recent->id, $recentTest->id]);
    });

    it('a napi törlés be van ütemezve', function () {
        $events = collect(app(Schedule::class)->events());

        expect($events->contains(fn ($event) => str_contains((string) $event->command, 'model:prune')))->toBeTrue();
    });
});

describe('leadek az adminban', function () {
    it('a szerkesztő látja a leadeket, a tesztkitöltés alapból rejtve', function () {
        $landing = publishedLanding(quizLanding());
        submitLead($landing, validSubmission());
        $test = LandingSubmission::factory()->test()->create(['landing_id' => $landing->id, 'email' => 'teszt@example.com']);
        $lead = LandingSubmission::where('is_test', false)->sole();
        $this->actingAs(User::factory()->create(['email' => 'editor@example.com']));

        $this->get(LeadResource::getUrl('index'))->assertOk();
        Livewire::test(ListLeads::class)
            ->assertCanSeeTableRecords([$lead])
            ->assertCanNotSeeTableRecords([$test]);

        $this->get(LeadResource::getUrl('view', ['record' => $lead]))
            ->assertOk()
            ->assertSee('anna@example.com')
            ->assertSee('Kik utaznak?')
            ->assertSee('Strand, Gasztro')
            ->assertSee('facebook');
    });

    it('a szerkesztő állíthat státuszt, de nem törölhet', function () {
        $lead = LandingSubmission::factory()->create();
        $editor = User::factory()->create(['email' => 'editor@example.com']);
        $this->actingAs($editor);

        Livewire::test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->callAction('status', data: ['status' => LeadStatus::Callback->value])
            ->assertHasNoActionErrors();

        expect($lead->fresh()->status)->toBe(LeadStatus::Callback)
            ->and($editor->can('delete', $lead))->toBeFalse()
            ->and($editor->can('create', LandingSubmission::class))->toBeFalse();
    });
});
