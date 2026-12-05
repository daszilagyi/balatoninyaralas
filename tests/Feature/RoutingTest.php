<?php

use App\Actions\ArchiveContent;
use App\Support\Actor;

it('kiszolgálja a magyar és angol főoldalt', function () {
    publishedPage([
        'is_home' => true,
        'title' => ['hu' => 'Üdvözlünk a Balatonnál', 'en' => 'Welcome to Lake Balaton'],
        'body' => ['hu' => '<p>Szia</p>', 'en' => '<p>Hello</p>'],
    ]);

    $this->get('/')->assertOk()->assertSee('<html lang="hu">', false)->assertSee('Üdvözlünk a Balatonnál');
    $this->get('/en')->assertOk()->assertSee('<html lang="en">', false)->assertSee('Welcome to Lake Balaton');
});

it('404 főoldal nélkül', function () {
    $this->get('/')->assertNotFound();
    $this->get('/en')->assertNotFound();
});

it('nyelvenkénti útvonalakat old fel', function () {
    publishedPage(bilingualPage());

    $this->get('/rolunk')->assertOk()->assertSee('Magyar szöveg.');
    $this->get('/en/about-us')->assertOk()->assertSee('English text.');
});

it('a slug csak a saját nyelvén érvényes', function () {
    publishedPage(bilingualPage());

    $this->get('/about-us')->assertNotFound();
    $this->get('/en/rolunk')->assertNotFound();
});

it('404 hiányzó vagy hiányos fordításnál – nincs nyelvi visszaesés', function () {
    publishedPage(bilingualPage(['body' => ['en' => '']]));

    $this->get('/rolunk')->assertOk();
    $this->get('/en/about-us')->assertNotFound();
});

it('a piszkozat nem látszik élőben', function () {
    draftPage(bilingualPage());

    $this->get('/rolunk')->assertNotFound();
    $this->get('/en/about-us')->assertNotFound();
});

it('ismeretlen út 404', function () {
    $this->get('/nincs-ilyen')->assertNotFound();
    $this->get('/en/nothing-here')->assertNotFound();
});

it('régi slugról 301-gyel átirányít az aktuálisra', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['slug' => ['hu' => 'rolunk-uj', 'en' => 'about']], $page);

    $this->get('/rolunk')->assertStatus(301)->assertRedirect('https://mybalatonholiday.test/rolunk-uj');
    $this->get('/en/about-us')->assertStatus(301)->assertRedirect('https://mybalatonholiday.test/en/about');
    $this->get('/rolunk-uj')->assertOk();
});

it('régi slug 404, ha az oldal már nem élő', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['slug' => ['hu' => 'rolunk-uj']], $page);
    app(ArchiveContent::class)->handle($page->fresh(), Actor::system());

    $this->get('/rolunk')->assertNotFound();
});

it('hreflang csak a publikált fordításokra, x-default a magyarra', function () {
    publishedPage(bilingualPage());

    $this->get('/rolunk')
        ->assertSee('<link rel="alternate" hreflang="hu" href="https://mybalatonholiday.test/rolunk">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="https://mybalatonholiday.test/en/about-us">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="https://mybalatonholiday.test/rolunk">', false);
});

it('nincs hreflang a hiányzó fordításra', function () {
    publishedPage(bilingualPage(['title' => ['en' => '']]));

    $this->get('/rolunk')
        ->assertSee('hreflang="hu"', false)
        ->assertDontSee('<link rel="alternate" hreflang="en"', false);
});

it('a nyelvváltó a fordításra visz, ha van', function () {
    publishedPage(bilingualPage());

    $this->get('/rolunk')
        ->assertSee('href="https://mybalatonholiday.test/en/about-us"', false)
        ->assertSee('aria-current="true"', false);
});

it('a nyelvváltó fordítás híján az adott nyelv főoldalára visz', function () {
    publishedPage(bilingualPage(['title' => ['en' => '']]));

    $html = $this->get('/rolunk')->assertOk()->getContent();

    expect($html)->toContain('href="https://mybalatonholiday.test/en"')
        ->and(substr_count($html, 'aria-current="true"'))->toBe(1);
});

it('noindex, amíg az oldal nem indexelhető', function () {
    publishedPage(bilingualPage());

    $this->get('/rolunk')->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    config(['site.indexable' => true]);
    $this->get('/rolunk')->assertDontSee('noindex', false);
});

it('a meta leírást és a canonicalt kiírja', function () {
    publishedPage(bilingualPage(['meta_description' => ['hu' => 'Rövid leírás rólunk.']]));

    $this->get('/rolunk')
        ->assertSee('<meta name="description" content="Rövid leírás rólunk.">', false)
        ->assertSee('<link rel="canonical" href="https://mybalatonholiday.test/rolunk">', false);
});

it('a látogatói oldalon nincs session-süti és CSRF-token', function () {
    publishedPage(bilingualPage());

    $response = $this->get('/rolunk');

    expect($response->getContent())->not->toContain('csrf')
        ->and($response->headers->getCookies())->toBeEmpty();
});

it('a főoldallá vált oldal régi slugja a főoldalra irányít', function () {
    $page = publishedPage(bilingualPage());
    publishedPage(['is_home' => true], $page);

    $this->get('/rolunk')->assertStatus(301)->assertRedirect('https://mybalatonholiday.test/');
});

it('az admin és a Filament útvonalai nem ütköznek a slugokkal', function () {
    $this->get('/admin/login')->assertOk();
});
