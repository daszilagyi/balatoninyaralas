<?php

namespace App\Mcp\Tools;

use App\Actions\SaveDraft;
use App\Mcp\LandingPresenter;
use App\Mcp\McpError;
use App\Models\User;
use App\Support\Actor;
use App\Support\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('forditas_mentes')]
#[Description('Egy nyelv szövegeinek mentése egy meglévő landing munkapéldányába: cím, webcím, keresőleírás és a blokkok szövegei (a blokkok sorrendjében, ugyanannyi elemmel; amelyik blokknál null, ott nem változik). A blokkok szerkezete és a többi nyelv nem változik.')]
class ForditasMentes extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('A landing azonosítója.')->required(),
            'nyelv' => $schema->string()->enum(Site::locales())->description('A nyelv kódja.')->required(),
            'szovegek' => $schema->object()->description('{"title": "...", "slug": "...", "meta_description": "...", "blocks": [ {a 0. blokk text-mezői}, null, ... ]}')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $this->landing($request);
        $locale = (string) $request->get('nyelv');
        $texts = $request->get('szovegek');

        if (! Site::isLocale($locale)) {
            throw new McpError('Ismeretlen nyelv: „'.$locale.'”. Lehetséges: '.implode(', ', Site::locales()).'.');
        }
        if (! is_array($texts)) {
            throw new McpError('A „szovegek” mezőben add meg a fordítást (title, slug, meta_description, blocks).');
        }

        $data = $landing->workingCopy();
        foreach (['title', 'slug', 'meta_description'] as $field) {
            if (array_key_exists($field, $texts)) {
                $data[$field][$locale] = $texts[$field];
            }
        }

        if (array_key_exists('blocks', $texts)) {
            $blocks = $texts['blocks'];
            if (! is_array($blocks) || ! array_is_list($blocks) || count($blocks) !== count($data['blocks'])) {
                throw new McpError('A „blocks” lista '.count($data['blocks']).' elemű kell legyen, a landing blokkjainak sorrendjében (amelyiket nem fordítod, ott null).');
            }
            foreach ($blocks as $index => $blockText) {
                if ($blockText !== null) {
                    $data['blocks'][$index]['text'][$locale] = $blockText;
                }
            }
        }

        $landing = app(SaveDraft::class)->handle($landing, $data, Actor::mcp($user));
        $status = LandingPresenter::draftStatus($landing);

        return Response::json([
            'uzenet' => 'A(z) '.Site::localeName($locale).' szövegek a munkapéldányba mentve.',
            'nyelv' => $locale,
            ...$status['nyelvek'][$locale],
        ]);
    }
}
