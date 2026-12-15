<?php

namespace App\Mcp\Tools;

use App\Actions\SummarizeCampaign;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('kampany_osszesito')]
#[Description('Kitöltések összesítése egy időszakra, landingenként vagy egy landingre: darabszám és az előző, ugyanilyen hosszú időszak, napi/heti bontás, visszahívás-kérések, marketing-hozzájárulások, a hírlevéllistára (MailerLite) átadott feliratkozók száma, lead-állapotok, szegmensek, eredmények (pl. ajánlott szállás), válaszeloszlás kérdésenként, forrás (UTM), nyelv. Személyes adatot (név, e-mail, telefon) nem ad – egyes leadeket nem lehet lekérni. Alapból az utolsó 30 nap, tesztkitöltések nélkül.')]
#[IsReadOnly]
class KampanyOsszesito extends McpTool
{
    private const MAX_DAYS = 400;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Egy landing azonosítója; ha sem ez, sem a „cim” nincs megadva, minden landing.'),
            'cim' => $schema->string()->description('A landing címe, ahogy a felhasználó bemásolta (pl. https://mybalatonholiday.com/ajanlat/nyaralastervezo); az „id” helyett.'),
            'napok' => $schema->integer()->description('Az utolsó ennyi nap (1–'.self::MAX_DAYS.'; alapból 30). A „tol” megadásakor nem számít.'),
            'tol' => $schema->string()->description('Kezdőnap ÉÉÉÉ-HH-NN alakban (pl. „a héten” → a hétfő dátuma).'),
            'ig' => $schema->string()->description('Utolsó nap ÉÉÉÉ-HH-NN alakban (azt a napot is beleértve; alapból ma).'),
            'tesztek' => $schema->boolean()->description('true: az előnézetből jött tesztkitöltések is beleszámítanak.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $request->get('id') === null && blank($request->get('cim')) ? null : $this->landingByIdOrUrl($request);
        [$from, $end] = $this->period($request, self::MAX_DAYS);

        return Response::json(app(SummarizeCampaign::class)->handle(
            $landing,
            $from->utc(),
            $end->copy()->utc(),
            (bool) $request->get('tesztek', false),
        ));
    }
}
