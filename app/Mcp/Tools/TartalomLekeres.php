<?php

namespace App\Mcp\Tools;

use App\Mcp\LandingPresenter;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tartalom_lekeres')]
#[Description('Egy landing teljes tartalma minden nyelven: a munkapéldány (amit szerkesztesz) és az élő változat, nyelvenként előnézeti linkkel és a hiányzó elemek listájával. Módosítás előtt kérd le.')]
#[IsReadOnly]
class TartalomLekeres extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('A landing azonosítója (tartalom_lista).')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $this->landing($request);

        return Response::json([
            ...LandingPresenter::summary($landing),
            'munkapeldany' => $landing->workingCopy(),
            'elo_valtozat' => $landing->status->value === 'draft' ? null : $landing->liveData(),
            ...LandingPresenter::draftStatus($landing),
        ]);
    }
}
