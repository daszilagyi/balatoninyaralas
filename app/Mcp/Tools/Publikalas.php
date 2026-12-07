<?php

namespace App\Mcp\Tools;

use App\Actions\PublishContent;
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

#[Name('publikalas')]
#[Description('A munkapéldány élesítése: a landing a teljes nyelveken megjelenik (a magyar kötelező). Csak akkor hívd, ha a felhasználó kifejezetten kérte („mehet”, „publikáld”), és előtte látta az előnézetet. A válaszban az élő linkek.')]
class Publikalas extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('A landing azonosítója.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $this->landing($request);

        if (! $user->mcp_can_publish) {
            throw new McpError('A fiókodhoz nincs publikálási jog Claude-on keresztül. Ezt adminisztrátor kapcsolhatja be, vagy publikáld az adminban (Landingek → a landing → Publikálás).');
        }

        $landing = app(PublishContent::class)->handle($landing, Actor::mcp($user))->fresh('slugs');

        return Response::json([
            'uzenet' => 'A landing él. Ahol egy nyelv nem teljes, ott még nem jelenik meg.',
            ...LandingPresenter::summary($landing),
            'nem_teljes_nyelvek' => array_values(array_diff(Site::locales(), $landing->liveLocales())),
        ]);
    }
}
