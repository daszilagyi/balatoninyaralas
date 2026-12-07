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
        $email = fake()->unique()->safeEmail();

        return [
            'locale' => 'hu',
            'name' => fake()->firstName(),
            'email' => $email,
            'email_hash' => LandingSubmission::emailHash($email),
            'answers' => [],
            'consents' => [
                'privacy' => ['at' => now()->toIso8601String(), 'version' => config('site.consent_version')],
                'marketing' => null,
            ],
            'status' => LeadStatus::New,
            'is_test' => false,
        ];
    }

    /** Marketing-hozzájárulással, a megadott címmel (a hash is ehhez készül). */
    public function marketing(?string $email = null): static
    {
        return $this->state(function (array $attributes) use ($email) {
            $email ??= $attributes['email'];

            return [
                'email' => $email,
                'email_hash' => LandingSubmission::emailHash($email),
                'consents' => ['privacy' => $attributes['consents']['privacy'], 'marketing' => ['at' => now()->toIso8601String(), 'version' => config('site.consent_version')]],
            ];
        });
    }

    public function test(): static
    {
        return $this->state(['is_test' => true]);
    }
}
