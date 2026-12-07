<?php

use App\Actions\PublishContent;
use App\Actions\SaveDraft;
use App\Models\Landing;
use App\Models\Page;
use App\Support\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // A Livewire injektálási jelzői statikusak: tesztenként nullázzuk, mint élesben kérésenként.
    ->beforeEach(fn () => Livewire::flushState())
    ->in('Feature');

/*
| Segédfüggvények: a tartalmat ugyanazokkal az Actionökkel hozzuk létre, mint élesben.
*/

/**
 * @param  array<string, mixed>  $data
 */
function draftPage(array $data, ?Page $page = null): Page
{
    return app(SaveDraft::class)->handle($page ?? new Page, $data, Actor::system());
}

/**
 * @param  array<string, mixed>  $data
 */
function publishedPage(array $data, ?Page $page = null): Page
{
    return app(PublishContent::class)->handle(draftPage($data, $page), Actor::system());
}

/**
 * Teljes kétnyelvű oldal (hu + en).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bilingualPage(array $overrides = []): array
{
    return array_replace_recursive([
        'title' => ['hu' => 'Rólunk', 'en' => 'About us'],
        'slug' => ['hu' => 'rolunk', 'en' => 'about-us'],
        'body' => ['hu' => '<p>Magyar szöveg.</p>', 'en' => '<p>English text.</p>'],
    ], $overrides);
}

/**
 * @param  array<string, mixed>  $data
 */
function draftLanding(array $data, ?Landing $landing = null): Landing
{
    return app(SaveDraft::class)->handle($landing ?? new Landing, $data, Actor::system());
}

/**
 * @param  array<string, mixed>  $data
 */
function publishedLanding(array $data, ?Landing $landing = null): Landing
{
    return app(PublishContent::class)->handle(draftLanding($data, $landing), Actor::system());
}

/**
 * Teljes kétnyelvű landing (hu + en) a nem interaktív blokkokkal.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bilingualLanding(array $overrides = []): array
{
    return array_replace_recursive([
        'title' => ['hu' => 'Nyaralástervező', 'en' => 'Holiday planner'],
        'slug' => ['hu' => 'nyaralastervezo', 'en' => 'holiday-planner'],
        'blocks' => [
            [
                'type' => 'hero',
                'data' => ['button_target' => '#offer'],
                'text' => [
                    'hu' => ['title' => 'Tervezzük meg együtt a nyaralást', 'subtitle' => 'Ingyenes, személyre szabott terv.', 'button_label' => 'Mutasd az ajánlatot'],
                    'en' => ['title' => 'Let us plan your holiday', 'subtitle' => 'Free, personalised plan.', 'button_label' => 'Show the offer'],
                ],
            ],
            [
                'type' => 'benefits',
                'text' => [
                    'hu' => ['title' => 'Miért jó?', 'items' => [['icon' => 'water', 'title' => '50 m a strand'], ['icon' => 'family', 'title' => 'Családbarát']]],
                    'en' => ['title' => 'Why?', 'items' => [['icon' => 'water', 'title' => 'Beach 50 m away'], ['icon' => 'family', 'title' => 'Family friendly']]],
                ],
            ],
            [
                'type' => 'offer',
                'data' => ['button_target' => 'https://pelsocamping.hu/booking_new/?lang=hu'],
                'text' => [
                    'hu' => ['badge' => 'Előfoglalás', 'title' => 'Mobilház 10% kedvezménnyel', 'button_label' => 'Foglalok'],
                    'en' => ['badge' => 'Early booking', 'title' => 'Mobile home with 10% off', 'button_label' => 'Book now'],
                ],
            ],
        ],
    ], $overrides);
}

/**
 * Kétnyelvű landing kvízzel (2 kérdés, a második többválasztós, max. 2) és lead-űrlappal.
 *
 * @return array<string, mixed>
 */
function quizLanding(): array
{
    $data = bilingualLanding();
    $data['blocks'][] = [
        'type' => 'quiz',
        'data' => ['steps' => [
            ['key' => 'utazok', 'options' => [['key' => 'par'], ['key' => 'csalad']]],
            ['key' => 'erdekel', 'multi' => true, 'max' => 2, 'options' => [['key' => 'strand'], ['key' => 'tura'], ['key' => 'gasztro']]],
        ]],
        'text' => [
            'hu' => ['title' => 'Kik utaztok?', 'steps' => [
                ['question' => 'Kik utaznak?', 'options' => [['label' => 'Pár'], ['label' => 'Család']]],
                ['question' => 'Mi érdekel?', 'options' => [['label' => 'Strand'], ['label' => 'Túra'], ['label' => 'Gasztro']]],
            ]],
            'en' => ['title' => 'Who is travelling?', 'steps' => [
                ['question' => 'Who is travelling?', 'options' => [['label' => 'Couple'], ['label' => 'Family']]],
                ['question' => 'What are you into?', 'options' => [['label' => 'Beach'], ['label' => 'Hiking'], ['label' => 'Food']]],
            ]],
        ],
    ];
    $data['blocks'][] = [
        'type' => 'form',
        'data' => [
            'fields' => [['name' => 'first_name', 'required' => true], ['name' => 'email'], ['name' => 'phone'], ['name' => 'party_size']],
            'callback' => true,
        ],
        'text' => [
            'hu' => ['title' => 'Kérem a tervet', 'submit_label' => 'Küldés', 'success_title' => 'Köszönjük!'],
            'en' => ['title' => 'Send me the plan', 'submit_label' => 'Send', 'success_title' => 'Thank you!'],
        ],
    ];

    return $data;
}

/**
 * Érvényes kitöltés a quizLanding()-hez.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function validSubmission(array $overrides = []): array
{
    return array_replace([
        'locale' => 'hu',
        'first_name' => 'Anna',
        'email' => 'Anna@Example.com',
        'phone' => '+36 30 123 4567',
        'party_size' => '4',
        'consent_privacy' => '1',
        'answers' => ['utazok' => 'csalad', 'erdekel' => ['strand', 'gasztro']],
        'utm_source' => 'facebook',
        'utm_campaign' => 'tavasz',
    ], $overrides);
}

/**
 * Kitöltés beküldése a landingre, alapból a saját Originnel, JSON-választ kérve.
 *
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

function staticFile(string $relative): string
{
    return config('site.static_path').'/'.ltrim($relative, '/');
}
