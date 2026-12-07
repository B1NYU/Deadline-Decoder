<?php

namespace Database\Factories;

use App\Enums\ProposalStatus;
use App\Models\Project;
use App\Models\TaskProposal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaskProposal>
 */
class TaskProposalFactory extends Factory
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
            'status' => ProposalStatus::Pending,
            'payload' => [['title' => fake()->sentence(3), 'description' => null, 'requirement_ids' => []]],
        ];
    }
}
