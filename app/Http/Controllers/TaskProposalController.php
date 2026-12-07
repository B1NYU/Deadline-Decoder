<?php

namespace App\Http\Controllers;

use App\Enums\ProposalStatus;
use App\Http\Requests\TaskProposals\ApproveTaskProposalRequest;
use App\Models\Project;
use App\Models\TaskProposal;
use App\Services\Agent\SaveApprovedTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TaskProposalController extends Controller
{
    /**
     * Approve a proposal: only the tasks the user selected are saved, with the titles the user chose.
     */
    public function update(ApproveTaskProposalRequest $request, Project $project, TaskProposal $taskProposal, SaveApprovedTasks $save): RedirectResponse
    {
        $selection = [];

        foreach ((array) $request->validated('tasks') as $task) {
            $selection[] = ['index' => (int) $task['index'], 'title' => trim((string) $task['title'])];
        }

        $save->save($project, $taskProposal, $selection);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tugas yang dipilih disimpan.')]);

        return to_route('projects.show', $project);
    }

    /**
     * Reject a proposal. Nothing is saved.
     */
    public function destroy(Project $project, TaskProposal $taskProposal): RedirectResponse
    {
        Gate::authorize('update', $project);

        if ($taskProposal->status !== ProposalStatus::Pending) {
            throw ValidationException::withMessages(['proposal' => 'Usulan ini sudah diputuskan.']);
        }

        $taskProposal->update(['status' => ProposalStatus::Rejected, 'decided_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Usulan ditolak.')]);

        return to_route('projects.show', $project);
    }
}
