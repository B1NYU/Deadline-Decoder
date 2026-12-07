<?php

namespace App\Services\Agent;

use App\Enums\DataOrigin;
use App\Enums\ProposalStatus;
use App\Enums\RequirementStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskProposal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place where proposed tasks become real tasks. It is never reachable by the agent:
 * it runs only after the user approved the proposal.
 */
class SaveApprovedTasks
{
    /**
     * @param  list<array{index: int, title: string}>  $selection  the tasks the user approved, with their edited titles
     * @return list<Task>
     */
    public function save(Project $project, TaskProposal $proposal, array $selection): array
    {
        return DB::transaction(function () use ($project, $proposal, $selection): array {
            $fresh = TaskProposal::query()->lockForUpdate()->findOrFail($proposal->id);

            if ($fresh->project_id !== $project->id || $fresh->status !== ProposalStatus::Pending) {
                throw ValidationException::withMessages(['tasks' => 'Usulan ini sudah diputuskan.']);
            }

            $validRequirementIds = array_map('intval', $project->requirements()->pluck('id')->all());
            $position = (int) $project->tasks()->max('position');
            $saved = [];

            foreach ($selection as $item) {
                $proposed = $fresh->payload[$item['index']] ?? null;

                if ($proposed === null) {
                    continue;
                }

                $task = $project->tasks()->create([
                    'title' => $item['title'],
                    'description' => $proposed['description'],
                    'status' => RequirementStatus::NotStarted,
                    'position' => ++$position,
                    'origin' => DataOrigin::AiSuggestion,
                ]);

                $task->requirements()->attach(array_values(array_intersect($proposed['requirement_ids'], $validRequirementIds)));
                $saved[] = $task;
            }

            $fresh->update(['status' => ProposalStatus::Approved, 'decided_at' => now()]);

            return $saved;
        });
    }
}
