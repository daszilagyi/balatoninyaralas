<?php

namespace App\Mcp\Tools;

use App\Actions\SaveDraft;
use App\Mcp\LandingPresenter;
use App\Mcp\McpError;
use App\Models\Landing;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('tartalom_mentes')]
#[Description('Landing létrehozása (id nélkül) vagy módosítása (id-vel), mindig a munkapéldányba – az élő oldal nem változik. Módosításnál elég a változó felső szintű részeket megadni (pl. csak a blocks-ot): a többi marad. Hiba esetén mezőpontos, javítható hibalistát kapsz; siker esetén nyelvenként az előnézeti linket és a még hiányzó elemeket. A szerkezetet a szabalyok eszköz írja le.')]
class TartalomMentes extends McpTool
{
    /** @var list<string> */
    private const TOP_LEVEL = ['title', 'slug', 'meta_description', 'brand', 'blocks', 'theme', 'settings'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Meglévő landing azonosítója; új landingnél hagyd üresen.'),
            'tartalom' => $schema->object()->description('A landing (vagy módosításnál a változó felső szintű részei): title, slug, meta_description, brand, blocks, theme, settings.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $input = $request->get('tartalom');
        if (! is_array($input) || $input === []) {
            throw new McpError('A „tartalom” mezőben add meg a landinget (vagy a módosítandó részeit), lásd: szabalyok.');
        }

        $unknown = array_diff(array_keys($input), self::TOP_LEVEL);
        if ($unknown !== []) {
            throw new McpError('Ismeretlen rész a tartalomban: '.implode(', ', $unknown).'. Lehetséges: '.implode(', ', self::TOP_LEVEL).'.');
        }

        $isNew = $request->get('id') === null;
        $landing = $isNew ? new Landing : $this->landing($request);
        $data = $isNew ? $input : array_replace($landing->workingCopy(), $input);

        $landing = app(SaveDraft::class)->handle($landing, $data, Actor::mcp($user));

        return Response::json([
            'uzenet' => $isNew ? 'A landing létrejött (munkapéldány, még nem él).' : 'A módosítás a munkapéldányba mentve; az élő oldal nem változott.',
            ...LandingPresenter::summary($landing->fresh('slugs')),
            ...LandingPresenter::draftStatus($landing),
        ]);
    }
}
