<?php

use App\Filament\Resources\Landings\LandingFormState;
use App\Filament\Resources\Landings\LandingResource;
use App\Filament\Resources\Landings\Pages\CreateLanding;
use App\Filament\Resources\Landings\Pages\EditLanding;
use App\Filament\Resources\Pages\RelationManagers\RevisionsRelationManager;
use App\Landing\RichText;
use App\Models\Landing;
use App\Models\User;
use Livewire\Livewire;

function landingEditor(): User
{
    return User::factory()->create(['email' => 'editor@example.com']);
}

/**
 * A Livewire-állapotban a Builder és a Repeater elemei uuid-kulcsosak: az n-edik kulcs.
 */
function nthKey(array $items, int $index): string
{
    return array_keys($items)[$index];
}

describe('admin', function () {
    it('a szerkesztő listázhat, létrehozhat és szerkeszthet landinget', function () {
        $landing = draftLanding(bilingualLanding());
        $this->actingAs(landingEditor());

        $this->get(LandingResource::getUrl('index'))->assertOk()->assertSee('Nyaralástervező');
        $this->get(LandingResource::getUrl('create'))->assertOk();
        $this->get(LandingResource::getUrl('edit', ['record' => $landing]))->assertOk()->assertSee('Nyaralástervező');

        Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()])
            ->assertSchemaStateSet(fn (array $state) => expect(array_values($state['blocks'])[0]['data']['text']['hu']['title'])->toBe('Tervezzük meg együtt a nyaralást'));
    });

    it('a szerkesztő nem törölhet, az adminisztrátor igen', function () {
        $landing = draftLanding(bilingualLanding());

        expect(landingEditor()->can('delete', $landing))->toBeFalse()
            ->and(User::factory()->admin()->create(['email' => 'admin@example.com'])->can('delete', $landing))->toBeTrue();
    });

    it('létrehozáskor piszkozat készül, az alapértékekkel', function () {
        $this->actingAs(landingEditor());

        Livewire::test(CreateLanding::class)
            ->fillForm(['title' => ['hu' => 'Tavaszi ajánlat']])
            ->call('create')
            ->assertHasNoFormErrors();

        $landing = Landing::sole();
        expect($landing->draft['slug']['hu'])->toBe('tavaszi-ajanlat')
            ->and($landing->draft['theme']['preset'])->toBe('alap')
            ->and($landing->draft['settings'])->toEqual(['noindex' => true, 'language_switcher' => true, 'plan_pdf' => false, 'plan_newsletter' => false])
            ->and($landing->draft['brand'])->toBe('pelso');
    });

    it('a mentés a blokkokat változatlanul megőrzi (űrlap ↔ munkapéldány oda-vissza)', function () {
        $data = bilingualLanding();
        $data['blocks'][] = ['type' => 'text', 'text' => [
            'hu' => ['body' => 'Első <strong>bekezdés</strong>.<br><br>Második, <a href="https://pelsocamping.hu">linkkel</a>.'],
            'en' => ['body' => 'English.'],
        ]];
        $landing = draftLanding($data);
        $before = $landing->draft['blocks'];
        $this->actingAs(landingEditor());

        Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()])
            ->fillForm(['title' => ['en' => 'Holiday planner 2027']])
            ->call('save')
            ->assertHasNoFormErrors();

        $landing->refresh();
        expect($landing->draft['title']['en'])->toBe('Holiday planner 2027')
            ->and($landing->draft['blocks'])->toEqual($before);
    });

    it('a blokk beállításának hibája a mezőnél jelenik meg', function () {
        $landing = draftLanding(bilingualLanding());
        $this->actingAs(landingEditor());

        $component = Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()]);
        $hero = nthKey($component->get('data.blocks'), 0);

        $component->set("data.blocks.{$hero}.data.data.button_target", 'https://example.com')
            ->call('save')
            ->assertHasErrors(["data.blocks.{$hero}.data.data.button_target"]);
    });

    it('a listaelem hibája az elem mezőjénél jelenik meg', function () {
        $landing = draftLanding(bilingualLanding());
        $this->actingAs(landingEditor());

        $component = Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()]);
        $benefits = nthKey($component->get('data.blocks'), 1);
        $item = nthKey($component->get("data.blocks.{$benefits}.data.text.hu.items"), 1);
        $path = "data.blocks.{$benefits}.data.text.hu.items.{$item}.title";

        $component->set($path, 'Szia <b>te</b>')
            ->call('save')
            ->assertHasErrors([$path]);
    });

    it('a túl világos kiemelőszín hibája a színválasztónál jelenik meg', function () {
        $landing = draftLanding(bilingualLanding());
        $this->actingAs(landingEditor());

        Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()])
            ->fillForm(['theme' => ['accent' => '#ffee00']])
            ->call('save')
            ->assertHasErrors(['data.theme.accent']);
    });

    it('a „Publikálás” gomb ment és élesít', function () {
        $landing = draftLanding(bilingualLanding());
        $this->actingAs(landingEditor());

        Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()])
            ->callAction('publish')
            ->assertHasNoFormErrors();

        expect($landing->fresh()->draft)->toBeNull()
            ->and(staticFile('ajanlat/nyaralastervezo/index.html'))->toBeFile();
    });

    it('hiányos magyar változatnál a „Publikálás” a blokkmezőnél jelez', function () {
        $data = bilingualLanding();
        $data['blocks'][2]['text']['hu']['title'] = null;
        $landing = draftLanding($data);
        $this->actingAs(landingEditor());

        $component = Livewire::test(EditLanding::class, ['record' => $landing->getRouteKey()]);
        $offer = nthKey($component->get('data.blocks'), 2);

        $component->callAction('publish')
            ->assertHasErrors(["data.blocks.{$offer}.data.text.hu.title"]);

        expect($landing->fresh()->status->value)->toBe('draft');
    });

    it('a verziólista visszatölt egy korábbi landing-verziót', function () {
        $landing = publishedLanding(bilingualLanding());
        draftLanding(['title' => ['hu' => 'Rossz cím']], $landing);
        $published = $landing->revisions()->where('event', 'published')->first();
        $this->actingAs(landingEditor());

        Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $landing, 'pageClass' => EditLanding::class])
            ->callTableAction('restore', $published)
            ->assertRedirect(LandingResource::getUrl('edit', ['record' => $landing]));

        expect($landing->fresh()->draft['title']['hu'])->toBe('Nyaralástervező');
    });
});

describe('formázott szöveg a szerkesztőben', function () {
    it('a szerkesztő HTML-jét a tárolt szűk alakra hozza', function () {
        expect(RichText::fromEditor('<p>Első <b>félkövér</b> és <i>dőlt</i></p><p><a href="https://pelsocamping.hu" target="_blank" rel="noopener noreferrer nofollow">link</a><br></p>'))
            ->toBe('Első <strong>félkövér</strong> és <em>dőlt</em><br><br><a href="https://pelsocamping.hu">link</a>')
            ->and(RichText::fromEditor('<p></p>'))->toBeNull();
    });

    it('a tárolt alakot bekezdésekre bontja a szerkesztőnek', function () {
        expect(RichText::toEditor("Első<br><br>Második<br>sor\n\nHarmadik"))
            ->toBe('<p>Első</p><p>Második<br>sor</p><p>Harmadik</p>');
    });

    it('a hibakulcsot az űrlap uuid-kulcsos útjára képezi', function () {
        $state = ['blocks' => ['u1' => ['type' => 'hero', 'data' => []], 'u2' => ['type' => 'faq', 'data' => ['text' => ['hu' => ['items' => ['i1' => [], 'i2' => []]]]]]]];

        expect(LandingFormState::errorPath('blocks.1.text.hu.items.1.question', $state))->toBe('blocks.u2.data.text.hu.items.i2.question')
            ->and(LandingFormState::errorPath('blocks.0.data.button_target', $state))->toBe('blocks.u1.data.data.button_target')
            ->and(LandingFormState::errorPath('theme.accent', $state))->toBe('theme.accent');
    });
});

describe('előnézet', function () {
    it('az aláírt link a munkapéldányt mutatja, előnézeti sávval és noindexszel', function () {
        $landing = publishedLanding(bilingualLanding());
        $data = bilingualLanding();
        $data['blocks'][0]['text']['hu']['title'] = 'Még nem élő cím';
        draftLanding($data, $landing);

        $this->get($landing->previewUrl('hu'))
            ->assertOk()
            ->assertSee('Még nem élő cím')
            ->assertSee('Előnézet')
            ->assertSee('noindex', false)
            ->assertDontSee('rel="canonical"', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $this->get('/ajanlat/nyaralastervezo')->assertDontSee('Még nem élő cím');
    });

    it('soha nem publikált piszkozat is előnézhető', function () {
        $landing = draftLanding(bilingualLanding());

        $this->get($landing->previewUrl('en'))->assertOk()->assertSee('Let us plan your holiday');
    });

    it('hiányos nyelven a hiányzó mezőket sorolja fel', function () {
        $data = bilingualLanding();
        $data['blocks'][2]['text']['en']['title'] = null;
        $landing = draftLanding($data);

        $this->get($landing->previewUrl('en'))
            ->assertOk()
            ->assertSee('3. blokk (Ajánlatdoboz), angol szöveg, „Cím”: hiányzik.');
    });

    it('aláírás nélkül, módosítva vagy lejárt linkkel nem nyílik meg', function () {
        $landing = draftLanding(bilingualLanding());

        $this->get("/elonezet/{$landing->id}/hu")->assertForbidden();
        $this->get(str_replace('/hu?', '/en?', $landing->previewUrl('hu')))->assertForbidden();
        $this->get($landing->previewUrl('hu', now()->subMinute()))->assertForbidden();
    });
});
