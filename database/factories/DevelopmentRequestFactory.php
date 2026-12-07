<?php

namespace Database\Factories;

use App\Models\DevelopmentRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DevelopmentRequest>
 */
class DevelopmentRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'Időjárás-előrejelzés a tervezőben',
            'description' => 'A nyaralástervező mutassa a következő napok időjárását.',
            'status' => 'new',
        ];
    }
}
