<?php

use App\Actions\ArchiveContent;
use App\Actions\DeleteContent;
use App\Models\UrlSlug;
use App\Support\Actor;

it('publikálás után statikus fájl készül minden élő nyelvre', function () {
    publishedPage(bilingualPage());

    expect(staticFile('rolunk/index.html'))->toBeFile()
        ->and(staticFile('en/about-us/index.html'))->toBeFile()
        ->and(file_get_contents(staticFile('en/about-us/index.html')))->toContain('English text.')->toContain('<html lang="en">');
});

it('a statikus fájl megegyezik a dinamikus válasszal', function () {
    publishedPage(bilingualPage());

    expect(file_get_contents(staticFile('rolunk/index.html')))->toBe($this->get('/rolunk')->getContent());
});

it('a főoldal a nyelvi gyökérbe generálódik', function () {
    publishedPage(['is_home' => true, 'title' => ['hu' => 'Főoldal', 'en' => 'Home'], 'body' => ['hu' => '<p>a</p>', 'en' => '<p>b</p>']]);

    expect(staticFile('index.html'))->toBeFile()
        ->and(staticFile('en/index.html'))->toBeFile();
});

it('mentés nem módosítja a statikus fájlt', function () {
    $page = publishedPage(bilingualPage());
    draftPage(['body' => ['hu' => '<p>Piszkozat szöveg</p>']], $page);

    expect(file_get_contents(staticFile('rolunk/index.html')))->not->toContain('Piszkozat szöveg');
});

it('slugváltáskor a régi fájl törlődik, így a Laravel 301-et adhat', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['slug' => ['hu' => 'rolunk-uj']], $page);

    expect(staticFile('rolunk/index.html'))->not->toBeFile()
        ->and(staticFile('rolunk-uj/index.html'))->toBeFile();
});

it('hiányossá vált nyelv fájlja törlődik', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['body' => ['en' => '']], $page);

    expect(staticFile('en/about-us/index.html'))->not->toBeFile()
        ->and(staticFile('rolunk/index.html'))->toBeFile();
});

it('archiváláskor és törléskor a fájlok törlődnek', function () {
    $page = publishedPage(bilingualPage());
    app(ArchiveContent::class)->handle($page, Actor::system());

    expect(staticFile('rolunk/index.html'))->not->toBeFile();

    $other = publishedPage(bilingualPage(['slug' => ['hu' => 'masik', 'en' => 'other']]));
    app(DeleteContent::class)->handle($other);

    expect(staticFile('masik/index.html'))->not->toBeFile()
        ->and(UrlSlug::query()->where('path', 'masik')->exists())->toBeFalse();
});

it('a site:build mindent újragenerál és a régi fájlokat eltávolítja', function () {
    publishedPage(bilingualPage());
    publishedPage(['is_home' => true, 'title' => ['hu' => 'Főoldal'], 'body' => ['hu' => '<p>a</p>']]);
    draftPage(bilingualPage(['slug' => ['hu' => 'piszkozat', 'en' => 'draft']]));

    @mkdir(staticFile('elavult'), 0777, true);
    file_put_contents(staticFile('elavult/index.html'), 'régi');

    $this->artisan('site:build')->assertSuccessful();

    expect(staticFile('rolunk/index.html'))->toBeFile()
        ->and(staticFile('en/about-us/index.html'))->toBeFile()
        ->and(staticFile('index.html'))->toBeFile()
        ->and(staticFile('en/index.html'))->not->toBeFile()
        ->and(staticFile('piszkozat/index.html'))->not->toBeFile()
        ->and(staticFile('elavult/index.html'))->not->toBeFile();
});
