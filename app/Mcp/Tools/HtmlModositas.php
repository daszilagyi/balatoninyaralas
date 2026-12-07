<?php

namespace App\Mcp\Tools;

use App\Actions\SaveDraft;
use App\Mcp\LandingPresenter;
use App\Mcp\McpError;
use App\Models\User;
use App\Support\Actor;
use App\Support\Site;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('html_modositas')]
#[Description('Saját HTML-es landing kisebb módosítása szövegcserével, a teljes HTML újraküldése nélkül (pl. egy kérdés, egy ár, egy cím átírása). A cserék sorban hajtódnak végre a munkapéldány HTML-jén; mindegyik „regi” szövegnek pontosan egyszer kell szerepelnie. Ha bármelyik nem alkalmazható, semmi nem változik. Nagyobb átalakításnál a tartalom_mentes-sel küldd el a teljes HTML-t.')]
class HtmlModositas extends McpTool
{
    private const MAX_EDITS = 50;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('A landing azonosítója.')->required(),
            'nyelv' => $schema->string()->enum(Site::locales())->description('Melyik nyelv HTML-jét módosítod (alapból magyar).'),
            'csere' => $schema->array()->description('Cserék sorrendben: [{"regi": "pontos szövegrész", "uj": "új szövegrész"}]; legfeljebb '.self::MAX_EDITS.'.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $this->landing($request);
        $locale = (string) ($request->get('nyelv') ?? Site::defaultLocale());
        $edits = $request->get('csere');

        if (! Site::isLocale($locale)) {
            throw new McpError('Ismeretlen nyelv: „'.$locale.'”. Lehetséges: '.implode(', ', Site::locales()).'.');
        }
        if (! is_array($edits) || ! array_is_list($edits) || $edits === [] || count($edits) > self::MAX_EDITS) {
            throw new McpError('A „csere” mezőben 1–'.self::MAX_EDITS.' cserét adj meg: [{"regi": "...", "uj": "..."}].');
        }

        $data = $landing->workingCopy();
        $html = $data['html'][$locale] ?? null;
        if (! is_string($html) || $html === '') {
            throw new McpError('Ennek a landingnek nincs saját HTML-je ezen a nyelven ('.Site::localeName($locale).'). Blokkos landinget a tartalom_mentes-sel módosíts.');
        }

        foreach ($edits as $index => $edit) {
            $number = $index + 1;
            $old = is_array($edit) ? ($edit['regi'] ?? null) : null;
            $new = is_array($edit) ? ($edit['uj'] ?? null) : null;

            if (! is_string($old) || $old === '' || ! is_string($new)) {
                throw new McpError("A(z) {$number}. cseréhez kell egy nem üres „regi” és egy „uj” szöveg.");
            }

            $count = substr_count($html, $old);
            if ($count !== 1) {
                throw new McpError("A(z) {$number}. csere „regi” szövege ".($count === 0 ? 'nem található' : "{$count}-szor szerepel").' a HTML-ben (pontosan egyszer kell). Semmi nem változott; '.($count === 0 ? 'kérd le a landinget, és másold ki pontosan a részt.' : 'adj meg hosszabb, egyedi részletet.'));
            }

            $html = str_replace($old, $new, $html);
        }

        $data['html'][$locale] = $html;
        $landing = app(SaveDraft::class)->handle($landing, $data, Actor::mcp($user));
        $status = LandingPresenter::draftStatus($landing);

        return Response::json([
            'uzenet' => count($edits).' csere a munkapéldányba mentve; az élő oldal nem változott.',
            'nyelv' => $locale,
            ...$status['nyelvek'][$locale],
        ]);
    }
}
