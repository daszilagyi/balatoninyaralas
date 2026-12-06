<?php

use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\RelationManagers\RevisionsRelationManager;
use App\Models\Page;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Livewire\Livewire;

function admin(): User
{
    return User::factory()->admin()->create(['email' => 'admin@example.com']);
}

function editor(): User
{
    return User::factory()->create(['email' => 'editor@example.com']);
}

it('csak az ADMIN_EMAILS listában szereplő léphet be', function () {
    $outsider = User::factory()->admin()->create(['email' => 'valaki@example.com']);

    $this->actingAs($outsider)->get('/admin')->assertForbidden();
    $this->actingAs(editor())->get('/admin')->assertOk();
});

it('a címlista nem érzékeny a kis- és nagybetűre', function () {
    $user = User::factory()->create(['email' => 'Editor@Example.com']);

    $this->actingAs($user)->get('/admin')->assertOk();
});

it('vendég a belépésre kerül', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('a szerkesztő listázhat, létrehozhat, szerkeszthet', function () {
    $page = publishedPage(bilingualPage());
    $this->actingAs(editor());

    $this->get('/admin/pages')->assertOk()->assertSee('Rólunk');
    $this->get('/admin/pages/create')->assertOk();
    $this->get("/admin/pages/{$page->id}/edit")->assertOk();
});

it('a szerkesztő nem törölhet, az adminisztrátor igen', function () {
    $page = publishedPage(bilingualPage());

    $this->actingAs(editor());
    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertActionHidden(DeleteAction::class);

    $this->actingAs(admin());
    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->callAction(DeleteAction::class);

    expect(Page::find($page->id))->toBeNull();
});

it('létrehozáskor piszkozat készül', function () {
    $this->actingAs(editor());

    Livewire::test(CreatePage::class)
        ->fillForm([
            'title' => ['hu' => 'Kapcsolat', 'en' => 'Contact'],
            'body' => ['hu' => '<p>Írj nekünk!</p>', 'en' => '<p>Write to us!</p>'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $page = Page::sole();
    expect($page->workingCopy()['slug'])->toBe(['hu' => 'kapcsolat', 'en' => 'contact'])
        ->and($page->liveLocales())->toBe([]);

    $this->get('/kapcsolat')->assertNotFound();
});

it('az admin „Mentés” csak a munkapéldányt írja', function () {
    $page = publishedPage(bilingualPage());
    $this->actingAs(editor());

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertSchemaStateSet(['title' => ['hu' => 'Rólunk', 'en' => 'About us']])
        ->fillForm(['title' => ['hu' => 'Rólunk – új']])
        ->call('save')
        ->assertHasNoFormErrors();

    $page->refresh();
    expect($page->title['hu'])->toBe('Rólunk')
        ->and($page->draft['title']['hu'])->toBe('Rólunk – új');
});

it('foglalt slug hibája a mezőnél jelenik meg', function () {
    $page = draftPage(bilingualPage());
    $this->actingAs(editor());

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['slug' => ['en' => 'admin']])
        ->call('save')
        ->assertHasFormErrors(['slug.en']);
});

it('a „Publikálás” gomb ment és élesít', function () {
    $page = draftPage(bilingualPage());
    $this->actingAs(editor());

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->fillForm(['title' => ['en' => 'About us today']])
        ->callAction('publish')
        ->assertHasNoFormErrors();

    $page->refresh();
    expect($page->draft)->toBeNull()
        ->and($page->title['en'])->toBe('About us today')
        ->and(staticFile('en/about-us/index.html'))->toBeFile();
});

it('magyar változat nélkül a „Publikálás” hibát ad', function () {
    $page = draftPage(['title' => ['en' => 'English only'], 'body' => ['en' => '<p>x</p>']]);
    $this->actingAs(editor());

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->callAction('publish')
        ->assertHasErrors(['data.title.hu', 'data.body.hu']);

    expect($page->fresh()->status->value)->toBe('draft');
});

it('a verziólista visszatölt egy korábbi verziót', function () {
    $page = publishedPage(bilingualPage());
    draftPage(['title' => ['hu' => 'Rossz cím']], $page);
    $published = $page->revisions()->where('event', 'published')->first();
    $this->actingAs(editor());

    Livewire::test(RevisionsRelationManager::class, ['ownerRecord' => $page, 'pageClass' => EditPage::class])
        ->assertCanSeeTableRecords([$published])
        ->callTableAction('restore', $published);

    expect($page->fresh()->draft['title']['hu'])->toBe('Rólunk');
});

it('a lista mutatja az állapotot és a publikálatlan változást', function () {
    $page = publishedPage(bilingualPage());
    draftPage(['title' => ['hu' => 'Rólunk v2']], $page);
    $this->actingAs(editor());

    Livewire::test(ListPages::class)
        ->assertCanSeeTableRecords([$page])
        ->assertTableColumnStateSet('has_changes', true, $page)
        ->assertTableColumnStateSet('title_hu', 'Rólunk v2', $page)
        ->assertTableColumnStateSet('live_locales', 'HU, EN', $page);
});

it('az admin felület megkapja a Livewire-t, a látogatói oldal nem', function () {
    publishedPage(bilingualPage());

    // A Livewire szkriptjének ténylegesen be kell töltődnie, különben a belépés csak újratölti az oldalt.
    expect($this->get('/admin/login')->assertOk()->getContent())
        ->toMatch('/<script[^>]+src="[^"]*livewire[^"]*\.js/');
    $this->get('/rolunk')->assertOk()->assertDontSee('livewire', false)->assertDontSee('<script', false);
});
