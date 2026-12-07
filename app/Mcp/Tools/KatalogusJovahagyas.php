<?php

namespace App\Mcp\Tools;

use App\Enums\RevisionEvent;
use App\Mcp\CatalogPresenter;
use App\Mcp\McpError;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\Actor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('katalogus_jovahagyas')]
#[Description('Jóváhagyásra váró katalógustételek jóváhagyása – ezután a látogató elé kerülhetnek (pl. a nyaralástervbe). Csak akkor hívd, ha a felhasználó ebben a beszélgetésben látta a tételek adatait (név, helyszín, nyitvatartás, ár), és kifejezetten jóváhagyta őket.')]
class KatalogusJovahagyas extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'kulcsok' => $schema->array()->items($schema->string())->description('A jóváhagyandó tételek kulcsai.')->required(),
        ];
    }

    protected function run(Request $request, User $user): Response
    {
        $keys = $request->get('kulcsok');
        $keys = is_array($keys) ? array_values(array_unique(array_filter($keys, 'is_string'))) : [];
        if ($keys === []) {
            throw new McpError('Add meg a jóváhagyandó tételek kulcsait (katalogus_lista).');
        }

        $items = CatalogItem::query()->whereIn('key', $keys)->get();
        $unknown = array_diff($keys, $items->pluck('key')->all());
        if ($unknown !== []) {
            throw new McpError('Nincs ilyen tétel: '.implode(', ', $unknown).'. A meglévőket a katalogus_lista mutatja.');
        }

        $actor = Actor::mcp($user);
        DB::transaction(function () use ($items, $actor) {
            foreach ($items as $item) {
                $item->verified_at ??= now();
                $item->verified_by ??= $actor->user?->getKey();
                $item->checked_at ??= now();
                $item->save();
                $item->revisions()->create([
                    'data' => $item->snapshot(),
                    'event' => RevisionEvent::Saved,
                    'actor_type' => $actor->type,
                    'actor_id' => $actor->user?->getKey(),
                ]);
            }
        });

        return Response::json([
            'uzenet' => $items->count().' tétel jóváhagyva.',
            'tetelek' => $items->map(fn (CatalogItem $item) => CatalogPresenter::summary($item))->all(),
        ]);
    }
}
