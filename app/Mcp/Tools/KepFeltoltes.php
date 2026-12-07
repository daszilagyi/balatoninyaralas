<?php

namespace App\Mcp\Tools;

use App\Actions\StoreImage;
use App\Mcp\ImagePresenter;
use App\Models\User;
use App\Support\RemoteImage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('kep_feltoltes')]
#[Description('Kép felvétele a médiatárba egy nyilvános https-képlinkről (JPG, PNG vagy WebP, legfeljebb 10 MB). Csak a felhasználó saját képét (pl. a pelsocamping.hu képeit) vagy általa megadott, felhasználható képet tölts fel. Adj rövid megnevezést és képleírást (mit ábrázol) legalább magyarul, lehetőleg a landing minden nyelvén. A válasz kep_id-je hivatkozható a landingen. A felhasználó gépén vagy telefonján lévő képhez a kep_feltolto_link eszközt használd.')]
class KepFeltoltes extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->description('Közvetlen, nyilvános https-képlink.')->required(),
            'megnevezes' => $schema->string()->description('Rövid megnevezés az adminhoz (pl. „Beachview mobilház – terasz”).')->required(),
            'kepleiras' => $schema->object()->description('Mit ábrázol a kép, nyelvenként: {"hu": "...", "en": "...", "de": "..."}.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $alt = $request->get('kepleiras');
        $path = app(RemoteImage::class)->download((string) $request->get('url'));

        try {
            $image = app(StoreImage::class)->handle($path, (string) $request->get('megnevezes'), is_array($alt) ? $alt : [], $user, 'url');
        } finally {
            @unlink($path);
        }

        return Response::json([
            'uzenet' => 'A kép bekerült a médiatárba. A landingen a kep_id-vel hivatkozz rá, majd mentsd a landinget.',
            ...ImagePresenter::present($image),
        ]);
    }
}
