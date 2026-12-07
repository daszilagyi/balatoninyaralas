<?php

namespace App\Mcp\Tools;

use App\Enums\ActorType;
use App\Models\Revision;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('verziok_lista')]
#[Description('Egy landing korábbi változatai, a legújabbal kezdve: mikor, ki (ember vagy Claude), mi történt (mentés, publikálás, archiválás, visszaállítás). Bármelyik visszatölthető a visszaallitas eszközzel.')]
#[IsReadOnly]
class VerziokLista extends McpTool
{
    public const LIMIT = 50;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('A landing azonosítója.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $landing = $this->landing($request);
        $revisions = $landing->revisions()->with('actor')->latest('id')->limit(self::LIMIT)->get();

        return Response::json([
            'landing' => $landing->adminTitle(),
            'valtozatok' => $revisions->map(fn (Revision $revision) => [
                'verzio_id' => $revision->getKey(),
                'ido' => $revision->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                'esemeny' => $revision->event->getLabel(),
                'ki' => ($revision->actor?->name ?? 'rendszer').($revision->actor_type === ActorType::Mcp ? ' (Claude-dal)' : ''),
                'cim' => $revision->data['title']['hu'] ?? null,
                'blokkok' => count($revision->data['blocks'] ?? []),
            ])->all(),
        ]);
    }
}
