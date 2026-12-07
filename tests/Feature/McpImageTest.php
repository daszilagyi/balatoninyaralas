<?php

use App\Http\Controllers\ImageUploadController;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\KepekListaja;
use App\Mcp\Tools\KepFeltoltes;
use App\Mcp\Tools\KepFeltoltoLink;
use App\Mcp\Tools\KepModositas;
use App\Mcp\Tools\TartalomMentes;
use App\Models\Image;
use App\Models\User;
use App\Support\RemoteImage;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    config(['site.admin_emails' => ['tulajdonos@example.com']]);
    $this->owner = User::factory()->create(['email' => 'tulajdonos@example.com']);

    // Hálózat nélkül: a „pelsocamping.hu” nyilvános IP-re old fel, és egy valódi JPG-t ad.
    RemoteImage::$resolver = fn (string $host) => match ($host) {
        'belso.example.com' => ['10.0.0.5'],
        'localhost' => ['127.0.0.1'],
        default => ['93.184.216.34'],
    };
    $fake = UploadedFile::fake()->image('kep.jpg', 1800, 1200);
    $this->jpeg = file_get_contents($fake->getRealPath());
    $this->requests = [];
    RemoteImage::$fetcher = function (string $url, string $ip) {
        $this->requests[] = [$url, $ip];

        return match (true) {
            str_contains($url, '/atiranyit') => ['status' => 302, 'location' => 'https://belso.example.com/titok.jpg', 'body' => ''],
            str_contains($url, '/nincs') => ['status' => 404, 'location' => null, 'body' => ''],
            str_contains($url, '/szoveg') => ['status' => 200, 'location' => null, 'body' => '<html>nem kép</html>'],
            default => ['status' => 200, 'location' => null, 'body' => $this->jpeg],
        };
    };
});

afterEach(function () {
    RemoteImage::$resolver = null;
    RemoteImage::$fetcher = null;
});

describe('kép feltöltése webcímről', function () {
    it('felveszi a médiatárba, méretváltozatokkal és képleírással', function () {
        LandingServer::actingAs($this->owner)->tool(KepFeltoltes::class, [
            'url' => 'https://pelsocamping.hu/kepek/beachview.jpg',
            'megnevezes' => 'Beachview mobilház',
            'kepleiras' => ['hu' => 'Mobilház terasszal a tóparton', 'en' => 'Mobile home with a terrace by the lake'],
        ])->assertOk()->assertSee(['"kep_id"', '1800×1200 px (fekvő)', '"hianyzo_kepleiras":[]']);

        $image = Image::sole();
        expect($image->title)->toBe('Beachview mobilház')
            ->and($image->uploaded_by)->toBe($this->owner->id)
            ->and($image->sources())->not->toBeNull()
            ->and($this->requests[0][1])->toBe('93.184.216.34');
    });

    it('a belső hálózatot, a nem https címet és az átirányítást belső címre elutasítja', function (string $url, string $message) {
        LandingServer::actingAs($this->owner)->tool(KepFeltoltes::class, [
            'url' => $url, 'megnevezes' => 'x', 'kepleiras' => ['hu' => 'x'],
        ])->assertHasErrors([$message]);

        expect(Image::count())->toBe(0);
    })->with([
        'http' => ['http://pelsocamping.hu/kep.jpg', 'Csak nyilvános https://'],
        'localhost' => ['https://localhost/kep.jpg', 'nem nyilvános'],
        'belső IP' => ['https://belso.example.com/kep.jpg', 'nem nyilvános'],
        'más port' => ['https://pelsocamping.hu:8443/kep.jpg', 'Csak nyilvános https://'],
        'átirányítás belső címre' => ['https://pelsocamping.hu/atiranyit', 'nem nyilvános'],
        'nem létező' => ['https://pelsocamping.hu/nincs.jpg', '404'],
        'nem kép' => ['https://pelsocamping.hu/szoveg', 'nem JPG, PNG vagy WebP'],
    ]);

    it('HTML-t tartalmazó vagy ismeretlen nyelvű képleírást elutasít', function () {
        LandingServer::actingAs($this->owner)->tool(KepFeltoltes::class, [
            'url' => 'https://pelsocamping.hu/kep.jpg', 'megnevezes' => 'x', 'kepleiras' => ['hu' => '<b>x</b>'],
        ])->assertHasErrors(['HTML nélkül']);

        LandingServer::actingAs($this->owner)->tool(KepFeltoltes::class, [
            'url' => 'https://pelsocamping.hu/kep.jpg', 'megnevezes' => 'x', 'kepleiras' => ['xx' => 'x'],
        ])->assertHasErrors(['Ismeretlen nyelv']);

        expect(Image::count())->toBe(0);
    });
});

describe('képek listája és módosítása', function () {
    it('listázza a képeket keresővel, és mutatja, mely landing használja', function () {
        $image = Image::factory()->withFile()->create(['title' => 'Strand naplementében']);
        Image::factory()->withFile()->create(['title' => 'Mobilház']);
        $data = bilingualLanding();
        $data['blocks'][0]['data']['image'] = $image->id;
        draftLanding($data);

        LandingServer::actingAs($this->owner)->tool(KepekListaja::class, ['kereses' => 'strand'])
            ->assertOk()
            ->assertSee(['Strand naplementében', 'Nyaralástervező', '"osszesen":1'])
            ->assertDontSee('Mobilház"');
    });

    it('pótolja és fordítja a képleírást, a többi nyelv marad', function () {
        $image = Image::factory()->hungarianOnly()->create();

        LandingServer::actingAs($this->owner)->tool(KepModositas::class, [
            'kep_id' => $image->id, 'kepleiras' => ['en' => 'Mobile home among the trees'],
        ])->assertOk()->assertSee('"hianyzo_kepleiras":[]');

        // A MySQL a JSON-kulcsokat átrendezheti: a sorrend nem számít.
        expect($image->fresh()->alt)->toEqual(['hu' => 'Mobilház a fák között', 'en' => 'Mobile home among the trees']);

        LandingServer::actingAs($this->owner)->tool(KepModositas::class, ['kep_id' => 999])
            ->assertHasErrors(['Nincs ilyen kép']);
    });

    it('a feltöltött kép a landing nyitóképe lehet', function () {
        $image = Image::factory()->withFile()->create();
        $data = bilingualLanding();
        $data['blocks'][0]['data']['image'] = $image->id;

        LandingServer::actingAs($this->owner)->tool(TartalomMentes::class, ['tartalom' => $data])
            ->assertOk()->assertSee('"teljes":true');
    });
});

describe('feltöltőoldal', function () {
    it('Claude aláírt, lejáró linket ad', function () {
        LandingServer::actingAs($this->owner)->tool(KepFeltoltoLink::class)
            ->assertOk()->assertSee(['/kepfeltoltes/'.$this->owner->id, 'signature=', '24 óráig']);
    });

    it('a linkkel bejelentkezés nélkül több kép feltölthető a felhasználó nevében', function () {
        $url = ImageUploadController::signedUrl($this->owner);

        $this->get($url)->assertOk()->assertSee('Képek feltöltése')->assertHeader('Content-Type', 'text/html; charset=utf-8');

        $this->post($url, ['kepek' => [
            UploadedFile::fake()->image('strand.jpg', 1600, 1000),
            UploadedFile::fake()->image('terasz.png', 1200, 900),
            UploadedFile::fake()->createWithContent('szamla.pdf', '%PDF-1.4 nem kep'),
        ]])->assertOk()->assertSee(['2 kép feltöltve', 'szamla.pdf', 'nem JPG, PNG vagy WebP']);

        expect(Image::pluck('title')->all())->toBe(['strand', 'terasz'])
            ->and(Image::pluck('uploaded_by')->unique()->all())->toBe([$this->owner->id]);
    });

    it('aláírás nélkül, lejárt linkkel vagy jogosulatlan felhasználóval nem működik', function () {
        $this->get('/kepfeltoltes/'.$this->owner->id)->assertForbidden();

        $expired = ImageUploadController::signedUrl($this->owner);
        $this->travel(ImageUploadController::LINK_HOURS + 1)->hours();
        $this->get($expired)->assertForbidden();
        $this->travelBack();

        $stranger = User::factory()->create(['email' => 'idegen@example.com']);
        $this->get(ImageUploadController::signedUrl($stranger))->assertForbidden();
        $this->post(ImageUploadController::signedUrl($stranger), ['kepek' => [UploadedFile::fake()->image('x.jpg', 800, 600)]])->assertForbidden();

        expect(Image::count())->toBe(0);
    });
});
