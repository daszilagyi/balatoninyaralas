<?php

namespace App\Mcp\Tools;

use App\Catalog\CatalogType;
use App\Mcp\CatalogPresenter;
use App\Models\CatalogItem;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('katalogus_lista')]
#[Description('A katalógus tételei: szállástípusok (szallas) és programok (program). Röviden: kulcs, név, aktív-e, jóváhagyott-e, mely nyelveken teljes, mi hiányzik, mikor ellenőrizték. A „kulcsok” megadásával a tételek teljes adatait is visszaadja (módosítás előtt kérd le).')]
#[IsReadOnly]
class KatalogusLista extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'tipus' => $schema->string()->enum(array_map(fn (CatalogType $type) => $type->value, CatalogType::cases()))->description('Csak ez a típus.'),
            'csak_jovahagyasra_var' => $schema->boolean()->description('Csak a még jóvá nem hagyott tételek.'),
            'kulcsok' => $schema->array()->items($schema->string())->description('Ezeknek a tételeknek a teljes adatai.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $keys = $request->get('kulcsok');
        $keys = is_array($keys) ? array_values(array_filter($keys, 'is_string')) : null;
        $type = CatalogType::tryFrom((string) $request->get('tipus'));

        $items = CatalogItem::query()
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($request->get('csak_jovahagyasra_var') === true, fn ($query) => $query->whereNull('verified_at'))
            ->when($keys !== null, fn ($query) => $query->whereIn('key', $keys))
            ->orderBy('type')->orderBy('key')
            ->get();

        return Response::json([
            'tetelek' => $items->map(fn (CatalogItem $item) => $keys !== null ? CatalogPresenter::full($item) : CatalogPresenter::summary($item))->all(),
            'osszesen' => $items->count(),
            'nem_talalhato' => $keys !== null ? array_values(array_diff($keys, $items->pluck('key')->all())) ?: null : null,
            'megjegyzes' => 'A látogató csak az aktív és jóváhagyott tételeket látja. A mezőket a szabalyok eszköz „katalogus” része írja le.',
        ]);
    }
}
