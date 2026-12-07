<?php

namespace App\Mcp\Tools;

use App\Actions\SaveCatalogItems;
use App\Mcp\CatalogPresenter;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('katalogus_mentes')]
#[Description('Szállástípusok és programok felvétele vagy módosítása kulcs alapján, egyszerre legfeljebb 30 (mind vagy egyik sem). Módosításnál csak a megadott részek változnak (data mezőnként, text nyelvenként és mezőnként; null törli). A mezőket a szabalyok „katalogus” része írja le. „jovahagyva”: true csak akkor, ha az adatot a felhasználó adta meg vagy kifejezetten jóváhagyta; az általad (pl. a webről) gyűjtött adat false – az ilyen tétel nem kerül a látogató elé, amíg a felhasználó jóvá nem hagyja. Árat, nyitvatartást, kedvezményt ne találj ki. Minden mentés visszaállítható (verziok_lista).')]
class KatalogusMentes extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'tetelek' => $schema->array()->items($schema->object())->description('[{"kulcs": "tihanyi_apatsag", "tipus": "program", "data": {...}, "text": {"hu": {...}, "en": {...}}, "aktiv": true, "forras": "https://…", "ellenorizve": "2026-12-07"}]')->required(),
            'jovahagyva' => $schema->boolean()->description('A felhasználó adta meg vagy hagyta jóvá az adatokat?')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $items = $request->get('tetelek');
        $verified = $request->get('jovahagyva') === true;

        $saved = app(SaveCatalogItems::class)->handle(is_array($items) ? $items : [], $verified, Actor::mcp($user));

        return Response::json([
            'uzenet' => count($saved).' tétel mentve'.($verified ? ', jóváhagyva.' : '. Jóváhagyásra vár: mutasd meg a felhasználónak, és ha rendben van, hívd a katalogus_jovahagyas eszközt.'),
            'tetelek' => array_map(fn (CatalogItem $item) => CatalogPresenter::summary($item), $saved),
        ]);
    }
}
