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
    private const TOP_LEVEL = ['title', 'slug', 'meta_description', 'brand', 'blocks', 'theme', 'settings', 'html', 'email'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Meglévő landing azonosítója; új landingnél hagyd üresen.'),
            'tartalom' => $schema->object()->description('A landing (vagy módosításnál a változó felső szintű részei): title, slug, meta_description, brand, blocks, theme, settings – vagy saját HTML-es landingnél html és email (lásd szabalyok → html).')->required(),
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
        $current = $landing->workingCopy();
        $data = $isNew ? $input : array_replace($current, $input);

        // A nyelvenkénti HTML és levélszöveg: a meg nem adott nyelvek megmaradnak.
        foreach (['html', 'email'] as $field) {
            if (! $isNew && is_array($input[$field] ?? null) && ! array_is_list($input[$field]) && is_array($current[$field] ?? null)) {
                $data[$field] = array_replace($current[$field], $input[$field]);
            }
        }

        $landing = app(SaveDraft::class)->handle($landing, $data, Actor::mcp($user));

        return Response::json([
            'uzenet' => $isNew ? 'A landing létrejött (munkapéldány, még nem él).' : 'A módosítás a munkapéldányba mentve; az élő oldal nem változott.',
            ...LandingPresenter::summary($landing->fresh('slugs')),
            ...LandingPresenter::draftStatus($landing),
        ]);
    }
}
