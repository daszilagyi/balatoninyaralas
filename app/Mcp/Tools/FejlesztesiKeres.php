<?php

namespace App\Mcp\Tools;

use App\Actions\StoreDevelopmentRequest;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('fejlesztesi_keres')]
#[Description('Fejlesztési kérés rögzítése, ha a felhasználó olyat kér, amit a rendszer (blokkok, saját HTML, eszközök) nem tud – például új adatforrás, külső rendszerrel való kapcsolat, új levéltípus. A fejlesztő e-mailt kap; az állapotot a fejlesztesi_keresek mutatja. Rögzítés előtt foglald össze a felhasználónak, mit küldesz, és kérd a jóváhagyását.')]
class FejlesztesiKeres extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'cim' => $schema->string()->description('Rövid cím (legfeljebb '.StoreDevelopmentRequest::MAX_TITLE.' karakter), pl. „Időjárás a nyaralástervezőben”.')->required(),
            'leiras' => $schema->string()->description('Mit szeretne a felhasználó, miért, melyik oldalon, és mi lenne a jó eredmény – a felhasználó szavaival, üzleti nyelven.')->required(),
            'landing_id' => $schema->integer()->description('Ha egy landinghez kapcsolódik, annak azonosítója.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $request->get('landing_id') === null ? null : $this->landing($request, 'landing_id');

        $created = app(StoreDevelopmentRequest::class)->handle([
            'title' => $request->get('cim'),
            'description' => $request->get('leiras'),
        ], $user, $landing);

        return Response::json([
            'uzenet' => 'A fejlesztési kérés rögzítve, a fejlesztő e-mailt kapott róla.',
            'azonosito' => $created->getKey(),
            'allapot' => $created->status->getLabel(),
        ]);
    }
}
