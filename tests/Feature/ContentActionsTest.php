<?php

use App\Actions\ArchiveContent;
use App\Actions\PublishContent;
use App\Actions\RestoreRevision;
use App\Actions\SaveDraft;
use App\Enums\ActorType;
use App\Enums\ContentStatus;
use App\Enums\RevisionEvent;
use App\Models\Page;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Validation\ValidationException;

it('a mentés csak a munkapéldányt írja, az élő oldal változatlan marad', function () {
    $page = publishedPage(bilingualPage());

    draftPage(['title' => ['hu' => 'Új cím']], $page);
    $page->refresh();

    expect($page->title['hu'])->toBe('Rólunk')
        ->and($page->draft['title']['hu'])->toBe('Új cím')
        ->and($page->draft['title']['en'])->toBe('About us')
        ->and($page->hasUnpublishedChanges())->toBeTrue();

    $this->get('/rolunk')->assertOk()->assertSee('Rólunk')->assertDontSee('Új cím');
});

it('a slug a címből készül, nyelvnek megfelelő átírással', function () {
    $page = draftPage(['title' => ['hu' => 'Árvíztűrő tükörfúrógép', 'en' => 'Lake & Sun!']]);

    expect($page->draft['slug'])->toBe(['hu' => 'arvizturo-tukorfurogep', 'en' => 'lake-sun']);
});

it('a megadott slugot megtartja és normalizálja', function () {
    $page = draftPage(['title' => ['hu' => 'Valami'], 'slug' => ['hu' => 'Saját Cím']]);

    expect($page->draft['slug']['hu'])->toBe('sajat-cim');
});

it('a HTML engedélylistás tisztításon megy át', function () {
    $page = draftPage(['title' => ['hu' => 'Teszt'], 'body' => ['hu' => '<h1>Nagy</h1><p onclick="x()">Szöveg <script>alert(1)</script><img src="a.jpg"><a href="javascript:alert(1)">rossz</a> <a href="/jo">jó</a> <strong>f</strong><em>d</em></p><table><tr><td>t</td></tr></table><blockquote>idézet</blockquote>']]);

    $body = $page->draft['body']['hu'];

    expect($body)
        ->toContain('<h2>Nagy</h2>')
        ->toContain('<strong>f</strong>')
        ->toContain('<em>d</em>')
        ->toContain('<blockquote>idézet</blockquote>')
        ->toContain('href="/jo"')
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('<img')
        ->not->toContain('javascript:')
        ->not->toContain('<table');
});

it('hibás HTML-re sem dob kivételt', function () {
    $page = draftPage(['title' => ['hu' => 'Teszt'], 'body' => ['hu' => '<p>nyitott <b>félkövér</p></i></div>']]);

    expect($page->draft['body']['hu'])->toContain('félkövér');
});

it('az üres szerkesztőt hiányzó tartalomnak veszi', function () {
    $page = draftPage(['title' => ['hu' => 'Teszt'], 'body' => ['hu' => '<p></p><p><br></p>']]);

    expect($page->draft['body']['hu'])->toBeNull();
});

it('foglalt slugot nem enged', function (string $slug) {
    draftPage(['title' => ['hu' => 'Teszt'], 'slug' => ['hu' => $slug]]);
})->with(['admin', 'en', 'de', 'szallasok', 'accommodation', 'ajanlat', 'offer', 'ajanlatod', 'your-offer', 'mcp', 'static', 'storage', 'kuldes', 'elonezet'])
    ->throws(ValidationException::class);

it('foglalt slug hibája a mezőhöz tartozik', function () {
    try {
        draftPage(['title' => ['hu' => 'Teszt', 'en' => 'Test'], 'slug' => ['hu' => 'teszt', 'en' => 'admin']]);
        $this->fail('Nem dobott kivételt.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('slug.en');
    }
});

it('más tartalom által használt slugot nem enged', function () {
    publishedPage(bilingualPage());

    draftPage(bilingualPage(['title' => ['hu' => 'Másik']]));
})->throws(ValidationException::class);

it('magyar változat nélkül nem publikálható', function () {
    $page = draftPage(['title' => ['en' => 'Only English'], 'slug' => ['en' => 'only-english'], 'body' => ['en' => '<p>Text</p>']]);

    app(PublishContent::class)->handle($page, Actor::system());
})->throws(ValidationException::class);

it('publikáláskor a draft az élő oszlopokba kerül és törlődik', function () {
    $page = publishedPage(bilingualPage());

    expect($page->status)->toBe(ContentStatus::Published)
        ->and($page->draft)->toBeNull()
        ->and($page->published_at)->not->toBeNull()
        ->and($page->liveLocales())->toBe(['hu', 'en'])
        ->and($page->slugs()->where('is_current', true)->pluck('path', 'locale')->all())
        ->toEqualCanonicalizing(['hu' => 'rolunk', 'en' => 'about-us']);
});

it('a hiányos nyelv nem kerül ki publikáláskor', function () {
    $page = publishedPage(bilingualPage(['body' => ['en' => '']]));

    expect($page->liveLocales())->toBe(['hu'])
        ->and($page->slugs()->where('locale', 'en')->exists())->toBeFalse();
});

it('slugváltáskor a régi slug megmarad nem aktuálisként', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['slug' => ['hu' => 'rolunk-uj']], $page);

    $slugs = $page->slugs()->where('locale', 'hu')->orderBy('id')->get(['path', 'is_current'])->toArray();

    expect($slugs)->toBe([
        ['path' => 'rolunk', 'is_current' => false],
        ['path' => 'rolunk-uj', 'is_current' => true],
    ]);
});

it('visszaváltás egy korábbi slugra újra aktuálissá teszi', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['slug' => ['hu' => 'rolunk-uj']], $page);
    publishedPage(['slug' => ['hu' => 'rolunk']], $page);

    expect($page->slugs()->where('locale', 'hu')->where('is_current', true)->pluck('path')->all())->toBe(['rolunk'])
        ->and($page->slugs()->where('locale', 'hu')->count())->toBe(2);
});

it('egyszerre egy főoldal lehet', function () {
    $first = publishedPage(['is_home' => true, 'title' => ['hu' => 'Első'], 'body' => ['hu' => '<p>1</p>']]);
    $second = publishedPage(['is_home' => true, 'title' => ['hu' => 'Második'], 'body' => ['hu' => '<p>2</p>']]);

    expect($first->fresh()->is_home)->toBeFalse()
        ->and($second->fresh()->is_home)->toBeTrue();
});

it('verziót rögzít mentéskor és publikáláskor, a szereplővel', function () {
    $user = User::factory()->create();
    $page = app(SaveDraft::class)->handle(new Page, bilingualPage(), Actor::mcp($user));
    app(PublishContent::class)->handle($page, Actor::user($user));

    $revisions = $page->revisions()->reorder('id')->get();

    expect($revisions)->toHaveCount(2)
        ->and($revisions[0]->event)->toBe(RevisionEvent::Saved)
        ->and($revisions[0]->actor_type)->toBe(ActorType::Mcp)
        ->and($revisions[0]->actor_id)->toBe($user->id)
        ->and($revisions[1]->event)->toBe(RevisionEvent::Published)
        ->and($revisions[1]->data['slug']['hu'])->toBe('rolunk');
});

it('egy korábbi verzió visszatölthető a munkapéldányba', function () {
    $page = publishedPage(bilingualPage());
    $published = $page->revisions()->where('event', 'published')->first();

    draftPage(['title' => ['hu' => 'Elrontott cím']], $page);
    app(RestoreRevision::class)->handle($published, Actor::system());
    $page->refresh();

    expect($page->draft['title']['hu'])->toBe('Rólunk')
        ->and($page->draft)->not->toHaveKey('restored_from')
        ->and($page->title['hu'])->toBe('Rólunk')
        ->and($page->revisions()->first()->event)->toBe(RevisionEvent::Restored);
});

it('archiválás után az oldal nem látható, de újrapublikálható', function () {
    $page = publishedPage(bilingualPage());

    app(ArchiveContent::class)->handle($page, Actor::system());
    expect($page->fresh()->status)->toBe(ContentStatus::Archived);
    $this->get('/rolunk')->assertNotFound();

    app(PublishContent::class)->handle($page->fresh(), Actor::system());
    $this->get('/rolunk')->assertOk();
});
