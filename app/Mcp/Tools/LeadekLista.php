<?php

namespace App\Mcp\Tools;

use App\Actions\ListLeads;
use App\Mcp\McpError;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('leadek_lista')]
#[Description('Egy landing kitöltőinek listája személyes adatokkal: dátum, név, e-mail, telefon, nyelv, létszám, érkezés, a kvízválaszok (magyar kérdés → válasz), eredmény, szegmens, visszahívás- és hírlevélkérés, állapot, forrás. Arra való, hogy a felhasználó kérésére táblázatot (Excel) és elemzést, grafikont készíts belőle. A landing megadható a bemásolt címével („cim”) vagy azonosítóval. Alapból az összes megőrzött kitöltés (12 hónap), tesztkitöltések nélkül. Csak külön jogosultságú adminisztrátornak működik. Az adatok személyesek: ne kerüljenek oldalra vagy nyilvános helyre, a grafikonokon csak összesített számok legyenek.')]
#[IsReadOnly]
class LeadekLista extends McpTool
{
    private const MAX_DAYS = 400;

    public function schema(JsonSchema $schema): array
    {
        return [
            'cim' => $schema->string()->description('A landing címe, ahogy a felhasználó bemásolta (pl. https://mybalatonholiday.com/ajanlat/nyaralastervezo; az előnézeti link is jó).'),
            'id' => $schema->integer()->description('A landing azonosítója, ha nincs cím.'),
            'napok' => $schema->integer()->description('Csak az utolsó ennyi nap (1–'.self::MAX_DAYS.'); alapból mind. A „tol” megadásakor nem számít.'),
            'tol' => $schema->string()->description('Kezdőnap ÉÉÉÉ-HH-NN alakban.'),
            'ig' => $schema->string()->description('Utolsó nap ÉÉÉÉ-HH-NN alakban (azt a napot is beleértve; alapból ma).'),
            'tesztek' => $schema->boolean()->description('true: az előnézetből jött tesztkitöltések is (a „teszt” oszloppal jelölve).'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        if (! $user->canReadLeadsViaMcp()) {
            throw new McpError('A vendégek személyes adatait (név, e-mail, telefon) ez a fiók Claude-on keresztül nem kérheti le. Ezt a fejlesztő kapcsolhatja be egy adminisztrátori fióknál. Addig a kampany_osszesito adja a számokat személyes adat nélkül, a vendégek listája pedig az admin felület Leadek menüjében érhető el.');
        }
        if ($request->get('id') === null && blank($request->get('cim'))) {
            throw new McpError('Add meg, melyik landing kitöltései kellenek: a címét („cim”, pl. a bemásolt link) vagy az azonosítóját („id”).');
        }

        $landing = $this->landingByIdOrUrl($request);
        [$from, $end] = $this->period($request, self::MAX_DAYS, self::MAX_DAYS);

        $result = app(ListLeads::class)->handle($landing, $from->utc(), $end->copy()->utc(), (bool) $request->get('tesztek', false));
        $this->logNote = "{$result['db']} lead adata lekérve (landing {$landing->getKey()})";

        return Response::json($result);
    }
}
