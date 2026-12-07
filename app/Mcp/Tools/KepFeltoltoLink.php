<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\ImageUploadController;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('kep_feltolto_link')]
#[Description('Egyszerű feltöltőoldal linkje a felhasználónak, ha a képei a saját gépén vagy telefonján vannak (a chatbe csatolt kép nem jut el a weboldalra). A linken bejelentkezés nélkül, behúzással vagy a telefon galériájából tölthet fel egyszerre több képet; a link 24 óráig él és csak az ő nevében működik. Ha végzett, a kepek_listaja eszközzel látod az új képeket; a hiányzó képleírásokat a kep_modositas eszközzel pótold.')]
class KepFeltoltoLink extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, User $user): Response
    {
        return Response::json([
            'link' => ImageUploadController::signedUrl($user),
            'ervenyes' => ImageUploadController::LINK_HOURS.' óráig',
            'mondd_a_felhasznalonak' => 'Nyisd meg ezt a linket, húzd be (telefonon: válaszd ki) a képeket, majd írd vissza, hogy kész. A linket ne add tovább.',
        ]);
    }
}
