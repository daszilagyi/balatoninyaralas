<?php

namespace App\Mcp\Tools;

use App\Actions\StoreImage;
use App\Mcp\ImagePresenter;
use App\Mcp\McpError;
use App\Models\Image;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('kep_modositas')]
#[Description('Egy médiatárbeli kép megnevezésének vagy képleírásának (alt szöveg) módosítása, pótlása vagy fordítása. A megadott nyelvek felülíródnak, a többi marad. A képet használó élő oldalak automatikusan frissülnek.')]
class KepModositas extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'kep_id' => $schema->integer()->description('A kép azonosítója (kepek_listaja).')->required(),
            'megnevezes' => $schema->string()->description('Új megnevezés (ha változik).'),
            'kepleiras' => $schema->object()->description('Képleírás nyelvenként, pl. {"en": "...", "de": "..."}; üres szöveg törli az adott nyelvet.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $id = $request->get('kep_id');
        $image = is_numeric($id) ? Image::query()->find((int) $id) : null;
        if ($image === null) {
            throw new McpError("Nincs ilyen kép (kep_id: {$id}). A meglévőket a kepek_listaja eszköz mutatja.");
        }

        $alt = $request->get('kepleiras');
        if ($alt !== null) {
            if (! is_array($alt)) {
                throw new McpError('A „kepleiras” nyelvenkénti szövegek legyen: {"hu": "...", "en": "..."}.');
            }
            $merged = array_merge($image->alt ?? [], array_map(fn ($text) => $text ?? '', $alt));
            $image->alt = app(StoreImage::class)->cleanAlt($merged, 'kepleiras');
        }

        $title = $request->get('megnevezes');
        if ($title !== null) {
            $title = trim((string) $title);
            if ($title === '' || mb_strlen($title) > 120) {
                throw new McpError('A megnevezés nem lehet üres, legfeljebb 120 karakter.');
            }
            $image->title = $title;
        }

        $image->save();

        return Response::json([
            'uzenet' => 'A kép adatai mentve.',
            ...ImagePresenter::present($image->refresh()),
        ]);
    }
}
