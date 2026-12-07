<?php

namespace App\Mcp\Tools;

use App\Mcp\LandingPresenter;
use App\Models\Landing;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('tartalom_lista')]
#[Description('A landingek listája: azonosító, cím, állapot (piszkozat / publikált / archivált), mely nyelveken élnek, élő linkek, van-e publikálatlan módosítás.')]
#[IsReadOnly]
class TartalomLista extends McpTool
{
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, User $user): Response
    {
        $landings = Landing::query()->with('slugs')->latest('updated_at')->get();

        return Response::json([
            'landingek' => $landings->map(fn (Landing $landing) => LandingPresenter::summary($landing))->all(),
            'osszesen' => $landings->count(),
        ]);
    }
}
