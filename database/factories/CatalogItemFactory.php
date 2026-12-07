<?php

namespace Database\Factories;

use App\Catalog\CatalogType;
use App\Models\CatalogItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogItem>
 */
class CatalogItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => CatalogType::Program,
            'key' => 'program_'.fake()->unique()->numberBetween(1, 99999),
            'data' => [
                'place' => 'Alsóörs',
                'distance_km' => 2,
                'slots' => ['delelott', 'delutan'],
                'audiences' => ['kisgyerek', 'iskolas'],
                'interests' => ['viz', 'pihenes'],
                'indoor' => false,
                'dogs' => true,
                'season' => 'medenceszezon',
                'repeatable' => true,
                'price_level' => 'ingyenes',
            ],
            'text' => [
                'hu' => ['name' => 'Strandolás a kemping partján', 'description' => 'Fürdés, homokozás és napozás a saját partszakaszon.'],
                'en' => ['name' => 'Beach time at the campsite', 'description' => 'Swimming, sandcastles and sunbathing on our own beach.'],
            ],
            'active' => true,
            'verified_at' => now(),
        ];
    }

    public function accommodation(): static
    {
        return $this->state([
            'type' => CatalogType::Accommodation,
            'key' => 'mobilhaz_'.fake()->unique()->numberBetween(1, 99999),
            'data' => [
                'kind' => 'mobilhaz',
                'capacity_min' => 2,
                'capacity_max' => 6,
                'bedrooms' => 2,
                'area_m2' => 32,
                'audiences' => ['kisgyerek', 'nagycsalad'],
                'features' => ['vizpart', 'klima'],
                'booking_url' => 'https://pelsocamping.hu/booking_new/?lang=hu',
            ],
            'text' => [
                'hu' => ['name' => 'Beachview mobilház', 'summary' => 'Közvetlenül a vízparton, nagy terasszal.'],
                'en' => ['name' => 'Beachview mobile home', 'summary' => 'Right on the waterfront, with a large terrace.'],
            ],
        ]);
    }

    public function unverified(): static
    {
        return $this->state(['verified_at' => null]);
    }
}
