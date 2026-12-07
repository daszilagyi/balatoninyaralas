<?php

use App\Enums\ActorType;
use App\Enums\ContentStatus;
use App\Mcp\Servers\LandingServer;
use App\Mcp\Tools\Archivalas;
use App\Mcp\Tools\ForditasMentes;
use App\Mcp\Tools\Publikalas;
use App\Mcp\Tools\Szabalyok;
use App\Mcp\Tools\TartalomLekeres;
use App\Mcp\Tools\TartalomLista;
use App\Mcp\Tools\TartalomMentes;
use App\Mcp\Tools\VerziokLista;
use App\Mcp\Tools\Visszaallitas;
use App\Models\Landing;
use App\Models\LandingSubmission;
use App\Models\McpLog;
use App\Models\User;

beforeEach(function () {
    config(['site.admin_emails' => ['tulajdonos@example.com']]);
    $this->owner = User::factory()->create(['email' => 'tulajdonos@example.com', 'name' => 'Tulajdonos']);
});

/**
 * Magyar-angol landing az MCP-hez (a teszt-segéd tartalmával).
 *
 * @return array<string, mixed>
 */
function mcpLanding(): array
{
    return bilingualLanding();
}

describe('hozzáférés', function () {
    it('az ADMIN_EMAILS-en kívüli fiók nem használhatja, és ez naplózódik', function () {
        $stranger = User::factory()->create(['email' => 'idegen@example.com']);

        LandingServer::actingAs($stranger)->tool(TartalomLista::class)
            ->assertHasErrors(['Ehhez a fiókhoz nincs hozzáférés.']);

        expect(McpLog::sole())->ok->toBeFalse()->tool->toBe('tartalom_lista')->user_id->toBe($stranger->id);
    });

    it('token nélkül a /mcp 401-et ad, és megmutatja, hol lehet belépni', function () {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');

        // JSON-t kifejezetten nem kérő kliensnek sem irányít a belépőoldalra.
        $this->post('/mcp', [], ['Accept' => 'text/event-stream'])->assertUnauthorized();

        $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->assertJsonStructure(['resource', 'authorization_servers']);
        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJsonPath('code_challenge_methods_supported', ['S256']);
    });

    it('kliensregisztráció csak a claude.ai és a localhost visszatérési címére', function () {
        $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])
            ->assertSuccessful()
            ->assertJsonStructure(['client_id']);

        $this->postJson('/oauth/register', ['client_name' => 'Gonosz', 'redirect_uris' => ['https://evil.example.com/callback']])
            ->assertStatus(400);
    });

    it('a belépés az admin belépőoldalára visz', function () {
        $this->get('/login')->assertRedirect('/admin/login');
    });

    it('az engedélyező oldal magyar, és megmondja, mit tud a Claude', function () {
        $this->owner->forceFill(['mcp_can_publish' => true])->save();
        $html = view('mcp.authorize', [
            'client' => (object) ['id' => 'abc', 'name' => 'Claude'],
            'user' => $this->owner,
            'authToken' => 'token',
            'request' => request(),
            'scopes' => [],
        ])->render();

        expect($html)->toContain('Hozzáférés engedélyezése')
            ->toContain('publikálhat')
            ->toContain('Engedélyezem')
            ->not->toContain('fonts.bunny.net');
    });
});

describe('szabályok', function () {
    it('a teljes sémát a blokkosztályokból adja', function () {
        LandingServer::actingAs($this->owner)->tool(Szabalyok::class)
            ->assertOk()
            ->assertSee(['"type":"quiz"', '"type":"gallery"', '"lead_recipients"', 'Nincs nyelvi visszaesés', 'tavasz']);
    });
});

describe('tartalom', function () {
    it('új landinget munkapéldányba ment, Claude nevében, előnézeti linkkel', function () {
        LandingServer::actingAs($this->owner)->tool(TartalomMentes::class, ['tartalom' => mcpLanding()])
            ->assertOk()
            ->assertSee(['A landing létrejött', '/elonezet/', '"teljes":true']);

        $landing = Landing::sole();
        expect($landing->status)->toBe(ContentStatus::Draft)
            ->and($landing->revisions()->sole()->actor_type)->toBe(ActorType::Mcp)
            ->and($landing->revisions()->sole()->actor_id)->toBe($this->owner->id)
            ->and(McpLog::sole()->ok)->toBeTrue()
            ->and(McpLog::sole()->params)->toContain('tartalom={title,slug,blocks}');
    });

    it('hibás tartalomnál mezőpontos, magyar, javítható hibalistát ad', function () {
        $data = mcpLanding();
        $data['blocks'][0]['text']['hu']['title'] = str_repeat('x', 200);
        $data['blocks'][] = ['type' => 'video'];

        LandingServer::actingAs($this->owner)->tool(TartalomMentes::class, ['tartalom' => $data])
            ->assertHasErrors(['blocks.0.text.hu.title', 'A mentés nem sikerült']);

        expect(Landing::count())->toBe(0)->and(McpLog::sole()->ok)->toBeFalse();
    });

    it('módosításnál elég a változó részt megadni, a többi marad', function () {
        $landing = draftLanding(mcpLanding());

        LandingServer::actingAs($this->owner)->tool(TartalomMentes::class, [
            'id' => $landing->id,
            'tartalom' => ['theme' => ['preset' => 'tavasz']],
        ])->assertOk();

        $copy = $landing->fresh()->workingCopy();
        expect($copy['theme']['preset'])->toBe('tavasz')
            ->and($copy['blocks'])->toHaveCount(count(mcpLanding()['blocks']));
    });

    it('ismeretlen felső szintű részt és nem létező landinget elutasít', function () {
        LandingServer::actingAs($this->owner)->tool(TartalomMentes::class, ['tartalom' => ['css' => 'body{}']])
            ->assertHasErrors(['Ismeretlen rész a tartalomban: css']);
        LandingServer::actingAs($this->owner)->tool(TartalomMentes::class, ['tartalom' => ['html' => '<script>']])
            ->assertHasErrors(['nyelvenként']);

        LandingServer::actingAs($this->owner)->tool(TartalomLekeres::class, ['id' => 999])
            ->assertHasErrors(['Nincs ilyen landing (azonosító: 999)']);
    });

    it('a lekérés a munkapéldányt és nyelvenként a hiányzó elemeket adja', function () {
        $data = mcpLanding();
        unset($data['blocks'][0]['text']['en']['title']);
        $landing = draftLanding($data);

        LandingServer::actingAs($this->owner)->tool(TartalomLekeres::class, ['id' => $landing->id])
            ->assertOk()
            ->assertSee(['"munkapeldany"', '"teljes":false', 'angol']);
    });

    it('a lista nem tartalmaz személyes adatot', function () {
        $landing = publishedLanding(quizLanding());
        LandingSubmission::factory()->create(['landing_id' => $landing->id, 'email' => 'titkos@example.com', 'name' => 'Titkos Anna']);

        LandingServer::actingAs($this->owner)->tool(TartalomLista::class)
            ->assertOk()
            ->assertSee(['Nyaralástervező', 'Publikált'])
            ->assertDontSee(['titkos@example.com', 'Titkos Anna']);

        LandingServer::actingAs($this->owner)->tool(TartalomLekeres::class, ['id' => $landing->id])
            ->assertDontSee(['titkos@example.com', 'Titkos Anna']);
    });
});

describe('fordítás', function () {
    it('egy nyelv szövegeit menti a szerkezet és a többi nyelv érintése nélkül', function () {
        $data = mcpLanding();
        foreach ($data['blocks'] as $index => $block) {
            unset($data['blocks'][$index]['text']['en']);
        }
        unset($data['title']['en'], $data['slug']['en']);
        $landing = draftLanding($data);
        $english = mcpLanding();

        LandingServer::actingAs($this->owner)->tool(ForditasMentes::class, [
            'id' => $landing->id,
            'nyelv' => 'en',
            'szovegek' => [
                'title' => 'Holiday planner',
                'slug' => 'holiday-planner',
                'blocks' => array_map(fn (array $block) => $block['text']['en'], $english['blocks']),
            ],
        ])->assertOk()->assertSee('"teljes":true');

        $copy = $landing->fresh()->workingCopy();
        expect($copy['blocks'][0]['text']['en']['title'])->toBe('Let us plan your holiday')
            ->and($copy['blocks'][0]['text']['hu']['title'])->toBe('Tervezzük meg együtt a nyaralást');
    });

    it('a blokkok számának egyeznie kell', function () {
        $landing = draftLanding(mcpLanding());

        LandingServer::actingAs($this->owner)->tool(ForditasMentes::class, [
            'id' => $landing->id, 'nyelv' => 'en', 'szovegek' => ['blocks' => [null]],
        ])->assertHasErrors(['elemű kell legyen']);
    });
});

describe('publikálás, archiválás, verziók', function () {
    it('publikálási jog nélkül nem publikál', function () {
        $landing = draftLanding(mcpLanding());

        LandingServer::actingAs($this->owner)->tool(Publikalas::class, ['id' => $landing->id])
            ->assertHasErrors(['nincs publikálási jog']);

        expect($landing->fresh()->status)->toBe(ContentStatus::Draft);
    });

    it('joggal publikál, élő linket ad, és a statikus oldal elkészül', function () {
        $this->owner->forceFill(['mcp_can_publish' => true])->save();
        $landing = draftLanding(mcpLanding());

        LandingServer::actingAs($this->owner)->tool(Publikalas::class, ['id' => $landing->id])
            ->assertOk()
            ->assertSee(['A landing él', '/ajanlat/nyaralastervezo']);

        expect($landing->fresh()->status)->toBe(ContentStatus::Published)
            ->and(staticFile('ajanlat/nyaralastervezo/index.html'))->toBeFile()
            ->and($landing->revisions()->latest('id')->first()->actor_type)->toBe(ActorType::Mcp);
    });

    it('magyar változat nélkül nem publikál, és megmondja, mi hiányzik', function () {
        $this->owner->forceFill(['mcp_can_publish' => true])->save();
        $data = mcpLanding();
        unset($data['blocks'][0]['text']['hu']['title']);
        $landing = draftLanding($data);

        LandingServer::actingAs($this->owner)->tool(Publikalas::class, ['id' => $landing->id])
            ->assertHasErrors(['A mentés nem sikerült']);
    });

    it('archivál, és újrapublikálással visszahozható', function () {
        $this->owner->forceFill(['mcp_can_publish' => true])->save();
        $landing = publishedLanding(mcpLanding());

        LandingServer::actingAs($this->owner)->tool(Archivalas::class, ['id' => $landing->id])->assertOk();
        expect($landing->fresh()->status)->toBe(ContentStatus::Archived);

        LandingServer::actingAs($this->owner)->tool(Publikalas::class, ['id' => $landing->id])->assertOk();
        expect($landing->fresh()->status)->toBe(ContentStatus::Published);
    });

    it('a változatok listázhatók, és egy korábbi visszatölthető a munkapéldányba', function () {
        $landing = publishedLanding(mcpLanding());
        $data = mcpLanding();
        $data['title']['hu'] = 'Átírt cím';
        draftLanding($data, $landing);

        LandingServer::actingAs($this->owner)->tool(VerziokLista::class, ['id' => $landing->id])
            ->assertOk()
            ->assertSee(['Publikálás', 'Mentés', 'Átírt cím']);

        $published = $landing->revisions()->where('event', 'published')->sole();
        LandingServer::actingAs($this->owner)->tool(Visszaallitas::class, ['verzio_id' => $published->id])
            ->assertOk()
            ->assertSee('munkapéldányba töltve');

        expect($landing->fresh()->workingCopy()['title']['hu'])->toBe('Nyaralástervező')
            ->and($landing->fresh()->title['hu'])->toBe('Nyaralástervező');

        LandingServer::actingAs($this->owner)->tool(Visszaallitas::class, ['verzio_id' => 12345])
            ->assertHasErrors(['Nincs ilyen változat']);
    });
});

describe('publikálási jog parancsa', function () {
    it('be- és kikapcsolja a jogot', function () {
        $this->artisan('user:mcp-publish', ['email' => 'Tulajdonos@Example.com'])->assertSuccessful();
        expect($this->owner->fresh()->mcp_can_publish)->toBeTrue();

        $this->artisan('user:mcp-publish', ['email' => 'tulajdonos@example.com', '--off' => true])->assertSuccessful();
        expect($this->owner->fresh()->mcp_can_publish)->toBeFalse();

        $this->artisan('user:mcp-publish', ['email' => 'nincs@example.com'])->assertFailed();
    });
});
