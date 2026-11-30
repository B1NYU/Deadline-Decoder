<?php

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Models\AnalysisRun;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalysisRun>
 */
class AnalysisRunFactory extends Factory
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
            'prompt_version' => 'analysis_v1',
        ];
    }

    /**
     * Indicate that the run finished successfully.
     */
    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => ['status' => AnalysisStatus::Succeeded]);
    }

    /**
     * Indicate that the run is in progress.
     */
    public function running(): static
    {
        return $this->state(fn (array $attributes) => ['status' => AnalysisStatus::Running]);
    }
}
