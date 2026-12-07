<?php

namespace Database\Factories;

use App\Enums\ContentStatus;
use App\Models\Landing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Csak a nyers sort hozza létre (piszkozat). Tartalmas, publikált landinget a tesztek
 * a SaveDraft + PublishContent Actionökkel készítenek, ahogy élesben.
 *
 * @extends Factory<Landing>
 */
class LandingFactory extends Factory
{
    protected $model = Landing::class;

    public function definition(): array
    {
        return [
            'status' => ContentStatus::Draft,
            'brand' => config('site.default_brand'),
        ];
    }
}
