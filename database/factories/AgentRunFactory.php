<?php

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Models\AgentRun;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AgentRun>
 */
class AgentRunFactory extends Factory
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
            'status' => AnalysisStatus::Pending,
            'prompt_version' => 'agent_v1',
        ];
    }
}
