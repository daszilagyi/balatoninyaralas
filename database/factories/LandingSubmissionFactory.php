<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Models\LandingSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LandingSubmission>
 */
class LandingSubmissionFactory extends Factory
{
    protected $model = LandingSubmission::class;

    public function definition(): array
    {
        return [
            'locale' => 'hu',
            'name' => fake()->firstName(),
            'email' => fake()->safeEmail(),
            'answers' => [],
            'consents' => [
                'privacy' => ['at' => now()->toIso8601String(), 'version' => config('site.consent_version')],
                'marketing' => null,
            ],
            'status' => LeadStatus::New,
            'is_test' => false,
        ];
    }

    public function test(): static
    {
        return $this->state(['is_test' => true]);
    }
}
