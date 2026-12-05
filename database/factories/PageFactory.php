<?php

namespace Database\Factories;

use App\Enums\ContentStatus;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Csak a nyers sort hozza létre (piszkozat). Publikált oldalt a tesztek
 * a SaveDraft + PublishContent Actionökkel készítenek, ahogy élesben.
 *
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    protected $model = Page::class;

    public function definition(): array
    {
        return [
            'status' => ContentStatus::Draft,
            'is_home' => false,
        ];
    }
}
