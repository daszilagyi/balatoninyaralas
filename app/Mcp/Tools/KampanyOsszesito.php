<?php

namespace App\Mcp\Tools;

use App\Actions\SummarizeCampaign;
use App\Mcp\McpError;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Name('kampany_osszesito')]
#[Description('Kitöltések összesítése egy időszakra, landingenként vagy egy landingre: darabszám és az előző, ugyanilyen hosszú időszak, napi/heti bontás, visszahívás-kérések, marketing-hozzájárulások, a hírlevéllistára (MailerLite) átadott feliratkozók száma, lead-állapotok, szegmensek, eredmények (pl. ajánlott szállás), válaszeloszlás kérdésenként, forrás (UTM), nyelv. Személyes adatot (név, e-mail, telefon) nem ad – egyes leadeket nem lehet lekérni. Alapból az utolsó 30 nap, tesztkitöltések nélkül.')]
#[IsReadOnly]
class KampanyOsszesito extends McpTool
{
    private const MAX_DAYS = 400;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Egy landing azonosítója; ha nincs megadva, minden landing.'),
            'napok' => $schema->integer()->description('Az utolsó ennyi nap (1–'.self::MAX_DAYS.'; alapból 30). A „tol” megadásakor nem számít.'),
            'tol' => $schema->string()->description('Kezdőnap ÉÉÉÉ-HH-NN alakban (pl. „a héten” → a hétfő dátuma).'),
            'ig' => $schema->string()->description('Utolsó nap ÉÉÉÉ-HH-NN alakban (azt a napot is beleértve; alapból ma).'),
            'tesztek' => $schema->boolean()->description('true: az előnézetből jött tesztkitöltések is beleszámítanak.'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $request->get('id') === null ? null : $this->landing($request);
        $timezone = (string) config('app.timezone');

        // Az időszak vége kizárólagos: az „ig” nap utáni éjfél.
        $end = ($this->date($request->get('ig'), 'ig') ?? now($timezone))->copy()->startOfDay()->addDay();
        $from = $this->date($request->get('tol'), 'tol')?->startOfDay();

        if ($from === null) {
            $days = $request->get('napok') ?? 30;
            if (! is_int($days) || $days < 1 || $days > self::MAX_DAYS) {
                throw new McpError('A „napok” 1 és '.self::MAX_DAYS.' közötti egész szám legyen.');
            }
            $from = $end->copy()->subDays($days);
        }

        if ($from->greaterThanOrEqualTo($end)) {
            throw new McpError('A kezdőnap („tol”) nem lehet későbbi, mint az utolsó nap („ig”).');
        }
        if ($from->diffInDays($end) > self::MAX_DAYS) {
            throw new McpError('Legfeljebb '.self::MAX_DAYS.' napos időszak kérhető le egyszerre.');
        }

        return Response::json(app(SummarizeCampaign::class)->handle(
            $landing,
            $from->utc(),
            $end->copy()->utc(),
            (bool) $request->get('tesztek', false),
        ));
    }

    private function date(mixed $value, string $field): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $date = is_string($value) ? Carbon::createFromFormat('!Y-m-d', $value, config('app.timezone')) : false;
        } catch (Throwable) {
            $date = false;
        }

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new McpError("A(z) „{$field}” dátumot ÉÉÉÉ-HH-NN alakban add meg (pl. 2027-05-01).");
        }

        return $date;
    }
}
