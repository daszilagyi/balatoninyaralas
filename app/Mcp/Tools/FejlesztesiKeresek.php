<?php

namespace App\Mcp\Tools;

use App\Models\DevelopmentRequest;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('fejlesztesi_keresek')]
#[Description('A rögzített fejlesztési kérések és állapotuk (beérkezett, folyamatban, elkészült, nem valósul meg), a fejlesztő válaszával. Legújabbak elöl.')]
#[IsReadOnly]
class FejlesztesiKeresek extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, User $user): Response
    {
        $items = DevelopmentRequest::query()
            ->with('landing')
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (DevelopmentRequest $item) => array_filter([
                'azonosito' => $item->getKey(),
                'cim' => $item->title,
                'allapot' => $item->status->getLabel(),
                'valasz' => $item->response,
                'landing' => $item->landing?->adminTitle(),
                'rogzitve' => $item->created_at->timezone(config('app.timezone'))->format('Y-m-d'),
                'modositva' => $item->updated_at->timezone(config('app.timezone'))->format('Y-m-d'),
            ], fn (mixed $value) => $value !== null))
            ->all();

        return Response::json([
            'keresek' => $items,
            'megjegyzes' => $items === [] ? 'Még nincs rögzített fejlesztési kérés.' : null,
        ]);
    }
}
