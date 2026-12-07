<?php

namespace App\Mcp\Tools;

use App\Mcp\ImagePresenter;
use App\Models\Image;
use App\Models\Landing;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('kepek_listaja')]
#[Description('A médiatár képei (legújabb elöl): kep_id, megnevezés, képleírás nyelvenként, méret (fekvő/álló), kis előnézet, mely landingek használják. Landingen a kép a kep_id-vel hivatkozható (pl. a nyitókép image mezője, a galéria images listája).')]
#[IsReadOnly]
class KepekListaja extends McpTool
{
    public const LIMIT = 60;

    public function schema(JsonSchema $schema): array
    {
        return [
            'kereses' => $schema->string()->description('Szűrés a megnevezésre vagy a képleírásra (pl. „mobilház”, „strand”).'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $search = trim((string) $request->get('kereses', ''));
        $images = Image::query()->with('media')->latest('id')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('title', 'like', "%{$search}%")
                ->orWhere('alt', 'like', "%{$search}%")))
            ->limit(self::LIMIT)->get();
        $landings = Landing::query()->get();

        return Response::json([
            'kepek' => $images->map(fn (Image $image) => ImagePresenter::present($image, $landings))->all(),
            'osszesen' => $images->count(),
            'megjegyzes' => $images->isEmpty()
                ? 'Nincs (ilyen) kép. Feltöltés: kep_feltoltes (webcímről) vagy kep_feltolto_link (a felhasználó saját gépéről, telefonjáról).'
                : null,
        ]);
    }
}
