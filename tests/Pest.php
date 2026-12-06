<?php

use App\Actions\PublishContent;
use App\Actions\SaveDraft;
use App\Models\Page;
use App\Support\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // A Livewire injektálási jelzői statikusak: tesztenként nullázzuk, mint élesben kérésenként.
    ->beforeEach(fn () => Livewire::flushState())
    ->in('Feature');

/*
| Segédfüggvények: a tartalmat ugyanazokkal az Actionökkel hozzuk létre, mint élesben.
*/

/**
 * @param  array<string, mixed>  $data
 */
function draftPage(array $data, ?Page $page = null): Page
{
    return app(SaveDraft::class)->handle($page ?? new Page, $data, Actor::system());
}

/**
 * @param  array<string, mixed>  $data
 */
function publishedPage(array $data, ?Page $page = null): Page
{
    return app(PublishContent::class)->handle(draftPage($data, $page), Actor::system());
}

/**
 * Teljes kétnyelvű oldal (hu + en).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function bilingualPage(array $overrides = []): array
{
    return array_replace_recursive([
        'title' => ['hu' => 'Rólunk', 'en' => 'About us'],
        'slug' => ['hu' => 'rolunk', 'en' => 'about-us'],
        'body' => ['hu' => '<p>Magyar szöveg.</p>', 'en' => '<p>English text.</p>'],
    ], $overrides);
}

function staticFile(string $relative): string
{
    return config('site.static_path').'/'.ltrim($relative, '/');
}
