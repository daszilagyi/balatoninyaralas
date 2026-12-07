<?php

namespace App\Mcp\Tools;

use App\Actions\RestoreRevision;
use App\Mcp\LandingPresenter;
use App\Mcp\McpError;
use App\Models\Landing;
use App\Models\Revision;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('visszaallitas')]
#[Description('Egy korábbi változat visszatöltése a munkapéldányba (verzio_id a verziok_lista eszközből). Az élő oldal nem változik, amíg nem publikálod; a jelenlegi munkapéldány is megmarad a változatok között.')]
class Visszaallitas extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'verzio_id' => $schema->integer()->description('A visszaállítandó változat azonosítója.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $id = $request->get('verzio_id');
        $revision = is_numeric($id) ? Revision::query()->find((int) $id) : null;

        if ($revision === null || ! $revision->revisionable instanceof Landing) {
            throw new McpError("Nincs ilyen változat (verzio_id: {$id}). A verziok_lista eszköz mutatja a landing változatait.");
        }

        /** @var Landing $landing */
        $landing = app(RestoreRevision::class)->handle($revision, Actor::mcp($user));

        return Response::json([
            'uzenet' => 'A '.$revision->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i').'-i változat a munkapéldányba töltve. Élesben csak publikálás után látszik.',
            ...LandingPresenter::summary($landing->fresh('slugs')),
            ...LandingPresenter::draftStatus($landing),
        ]);
    }
}
