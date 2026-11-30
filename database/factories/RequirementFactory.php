<?php

namespace Database\Factories;

use App\Enums\DataOrigin;
use App\Enums\RequirementKind;
use App\Enums\RequirementStatus;
use App\Models\Project;
use App\Models\Requirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Requirement>
 */
class RequirementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'description' => fake()->sentence(),
            'kind' => RequirementKind::Requirement,
            'status' => RequirementStatus::NotStarted,
            'origin' => DataOrigin::Document,
            'evidence_quote' => fake()->sentence(),
            'evidence_verified' => true,
            'confidence' => 'high',
        ];
    }

    /**
     * Indicate that the user added the requirement manually.
     */
    public function byUser(): static
    {
        return $this->state(fn (array $attributes) => ['origin' => DataOrigin::User, 'evidence_verified' => false]);
    }

    /**
     * Indicate that the user started working on the requirement.
     */
    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => ['status' => RequirementStatus::InProgress]);
    }
}
