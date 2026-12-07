<?php

namespace App\Mcp\Tools;

use App\Enums\ActorType;
use App\Mcp\McpError;
use App\Models\CatalogItem;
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
            'id' => $schema->integer()->description('A landing azonosítója.'),
            'katalogus_kulcs' => $schema->string()->description('Landing helyett egy katalógustétel kulcsa (katalogus_lista).'),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $key = $request->get('katalogus_kulcs');
        if (is_string($key) && $key !== '') {
            return $this->catalogRevisions($key);
        }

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

    private function catalogRevisions(string $key): Response
    {
        $item = CatalogItem::query()->where('key', $key)->first();
        if ($item === null) {
            throw new McpError("Nincs ilyen katalógustétel (kulcs: {$key}). A meglévőket a katalogus_lista mutatja.");
        }

        return Response::json([
            'tetel' => $item->name(),
            'valtozatok' => $item->revisions()->with('actor')->limit(self::LIMIT)->get()->map(fn (Revision $revision) => [
                'verzio_id' => $revision->getKey(),
                'ido' => $revision->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i'),
                'esemeny' => $revision->event->getLabel(),
                'ki' => ($revision->actor?->name ?? 'rendszer').($revision->actor_type === ActorType::Mcp ? ' (Claude-dal)' : ''),
                'nev' => $revision->data['text']['hu']['name'] ?? null,
                'jovahagyva' => (bool) ($revision->data['verified'] ?? false),
            ])->all(),
        ]);
    }
}
