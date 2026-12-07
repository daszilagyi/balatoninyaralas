<?php

use App\Filament\Resources\Images\ImageResource;
use App\Filament\Resources\Images\Pages\EditImage;
use App\Models\Image;
use App\Models\Landing;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
});

/**
 * @param  array<string, mixed>  $data
 * @return array<string, string>
 */
function imageErrors(array $data): array
{
    try {
        draftLanding($data);
    } catch (ValidationException $e) {
        return array_map(fn (array $messages) => $messages[0], $e->errors());
    }

    return [];
}

/**
 * @return array<string, mixed>
 */
function landingWithImages(Image $hero, Image ...$gallery): array
{
    $data = bilingualLanding();
    $data['blocks'][0]['data']['image'] = $hero->id;
    if ($gallery !== []) {
        $data['blocks'][] = [
            'type' => 'gallery',
            'data' => ['images' => array_map(fn (Image $image) => ['image' => $image->id], $gallery)],
            'text' => ['hu' => ['title' => 'Képek'], 'en' => ['title' => 'Photos']],
        ];
    }

    return $data;
}

describe('képfájl és méretváltozatok', function () {
    it('feltöltéskor WebP-változatok és valódi méret készül', function () {
        $image = Image::factory()->withFile(2000, 1500)->create()->fresh();

        $sources = $image->sources();

        expect($image->width)->toBe(2000)
            ->and($image->height)->toBe(1500)
            ->and($image->file()->hasGeneratedConversion('thumb'))->toBeTrue()
            ->and($sources['srcset'])->toContain(' 480w')->toContain(' 960w')->toContain(' 1600w')
            ->and($sources['srcset'])->toContain('.webp')
            ->and($sources['src'])->toContain('w960');
    });

    it('kis képből nem készül nagyított változat a srcset-ben', function () {
        $image = Image::factory()->withFile(700, 500)->create()->fresh();

        expect($image->sources()['srcset'])->toContain(' 480w')->toContain(' 700w')->not->toContain('960w')->not->toContain('1600w');
    });

    it('fájl nélküli képhez nincs forrás', function () {
        expect(Image::factory()->create()->sources())->toBeNull();
    });
});

describe('képek a landingen', function () {
    it('a nyitókép és a galéria srcset-tel, mérettel, nyelvenkénti alt szöveggel jelenik meg', function () {
        $hero = Image::factory()->withFile()->create(['alt' => ['hu' => 'Strand naplementében', 'en' => 'Beach at sunset']]);
        $first = Image::factory()->withFile()->create();
        $second = Image::factory()->withFile()->create();
        publishedLanding(landingWithImages($hero, $first, $second));

        $hu = $this->get('/ajanlat/nyaralastervezo')->assertOk();
        $hu->assertSee('alt="Strand naplementében"', false)
            ->assertSee('fetchpriority="high"', false)
            ->assertSee('width="2000"', false)
            ->assertSee('height="1500"', false)
            ->assertSee('srcset="', false)
            ->assertSee('loading="lazy"', false);

        $this->get('/en/offer/holiday-planner')->assertOk()->assertSee('alt="Beach at sunset"', false);

        expect(substr_count($hu->getContent(), '<img '))->toBe(3);
    });

    it('nem létező képre hivatkozó landinget mezőpontosan elutasít', function () {
        $data = bilingualLanding();
        $data['blocks'][0]['data']['image'] = 999;

        expect(imageErrors($data)['blocks.0.data.image'])->toContain('nincs 999 azonosítójú kép');
    });

    it('az admin szövegként küldött azonosítóját számmá alakítja', function () {
        $image = Image::factory()->create();
        $data = bilingualLanding();
        $data['blocks'][0]['data']['image'] = (string) $image->id;

        expect(draftLanding($data)->workingCopy()['blocks'][0]['data']['image'])->toBe($image->id);
    });

    it('a galériában legalább 2 kép kell', function () {
        $data = landingWithImages(Image::factory()->create(), Image::factory()->create());

        expect(Landing::missingMessages($data, 'hu'))->toHaveKey('blocks.3.data.images');
    });

    it('hiányzó angol képleírásnál csak a magyar változat él', function () {
        $hero = Image::factory()->hungarianOnly()->create(['title' => 'Terasz']);
        $data = landingWithImages($hero);

        $landing = publishedLanding($data);

        expect($landing->liveLocales())->toBe(['hu'])
            ->and(Landing::missingMessages($data, 'en')['blocks.0.data.image'])->toContain('„Terasz” kép leírása (alt szöveg) hiányzik (angol)');
    });

    it('a képleírás módosítása frissíti az élő statikus oldalt', function () {
        $hero = Image::factory()->withFile()->create();
        publishedLanding(landingWithImages($hero));

        $hero->update(['alt' => ['hu' => 'Új leírás', 'en' => 'New description']]);

        expect(file_get_contents(staticFile('ajanlat/nyaralastervezo/index.html')))->toContain('alt="Új leírás"');
    });

    it('tudja, mely landingek használják (munkapéldányban is)', function () {
        $used = Image::factory()->create();
        $unused = Image::factory()->create();
        draftLanding(landingWithImages($used));

        expect($used->landings())->toHaveCount(1)->and($unused->landings())->toBeEmpty();
    });
});

describe('médiatár az adminban', function () {
    it('a szerkesztő látja és szerkeszti a képeket', function () {
        $image = Image::factory()->withFile()->create();
        $this->actingAs(User::factory()->create(['email' => 'editor@example.com']));

        $this->get(ImageResource::getUrl('index'))->assertOk()->assertSee($image->title);
        $this->get(ImageResource::getUrl('create'))->assertOk();

        Livewire::test(EditImage::class, ['record' => $image->getRouteKey()])
            ->fillForm(['alt' => ['hu' => 'Kilátás a tóra', 'en' => '']])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($image->fresh()->alt)->toBe(['hu' => 'Kilátás a tóra']);
    });

    it('magyar képleírás nélkül nem menthető', function () {
        $image = Image::factory()->withFile()->create();
        $this->actingAs(User::factory()->create(['email' => 'editor@example.com']));

        Livewire::test(EditImage::class, ['record' => $image->getRouteKey()])
            ->fillForm(['alt' => ['hu' => '']])
            ->call('save')
            ->assertHasFormErrors(['alt.hu' => 'required']);
    });

    it('használt képet senki, nem használtat csak adminisztrátor törölhet', function () {
        $used = Image::factory()->create();
        $unused = Image::factory()->create();
        draftLanding(landingWithImages($used));
        $admin = User::factory()->create(['email' => 'admin@example.com', 'role' => 'admin']);
        $editor = User::factory()->create(['email' => 'editor@example.com']);

        expect($admin->can('delete', $used))->toBeFalse()
            ->and($admin->can('delete', $unused))->toBeTrue()
            ->and($editor->can('delete', $unused))->toBeFalse();
    });
});
