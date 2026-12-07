<?php

namespace App\Mcp\Tools;

use App\Actions\ArchiveContent;
use App\Enums\ContentStatus;
use App\Mcp\LandingPresenter;
use App\Mcp\McpError;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('archivalas')]
#[Description('Landing levétele az oldalról minden nyelven (a címe ezután nem elérhető). Nem törlés: a tartalom és a változatok megmaradnak, újrapublikálással visszahozható. Csak a felhasználó kifejezett kérésére használd.')]
class Archivalas extends McpTool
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
            throw new McpError('A fiókodhoz nincs publikálási (és archiválási) jog Claude-on keresztül. Ezt adminisztrátor kapcsolhatja be, vagy archiváld az adminban.');
        }
        if ($landing->status !== ContentStatus::Published) {
            throw new McpError('Ez a landing nem él, nincs mit levenni (állapota: '.$landing->status->getLabel().').');
        }

        $landing = app(ArchiveContent::class)->handle($landing, Actor::mcp($user));

        return Response::json([
            'uzenet' => 'A landing lekerült az oldalról. Újrapublikálással visszahozható.',
            ...LandingPresenter::summary($landing->fresh('slugs')),
        ]);
    }
}
