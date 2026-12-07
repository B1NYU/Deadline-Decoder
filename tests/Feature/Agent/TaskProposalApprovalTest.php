<?php

use App\Enums\DataOrigin;
use App\Enums\ProposalStatus;
use App\Enums\RequirementStatus;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\Task;
use App\Models\TaskProposal;
use App\Models\User;

/**
 * A project with two requirements and a pending proposal of two tasks.
 *
 * @return array{0: Project, 1: TaskProposal, 2: list<Requirement>}
 */
function proposalWithRequirements(): array
{
    $project = Project::factory()->create();
    $first = Requirement::factory()->for($project)->create();
    $second = Requirement::factory()->for($project)->create();
    $proposal = TaskProposal::factory()->for($project)->create(['payload' => [
        ['title' => 'Susun ERD', 'description' => 'Gambar ERD', 'requirement_ids' => [$first->id]],
        ['title' => 'Tulis laporan', 'description' => null, 'requirement_ids' => [$first->id, $second->id]],
    ]]);

    return [$project, $proposal, [$first, $second]];
}

test('guests cannot decide on a proposal', function () {
    [$project, $proposal] = proposalWithRequirements();

    $this->put(route('projects.task-proposals.update', [$project, $proposal]), ['tasks' => [['index' => 0, 'title' => 'Susun ERD']]])
        ->assertRedirect(route('login'));

    expect(Task::query()->count())->toBe(0);
});

test('approving saves only the selected tasks with the titles the user chose', function () {
    [$project, $proposal, $requirements] = proposalWithRequirements();

    $this->actingAs($project->user)
        ->put(route('projects.task-proposals.update', [$project, $proposal]), ['tasks' => [['index' => 1, 'title' => 'Tulis laporan akhir']]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('projects.show', $project));

    $task = Task::query()->firstOrFail();

    expect(Task::query()->count())->toBe(1);
    expect($task->title)->toBe('Tulis laporan akhir');
    expect($task->status)->toBe(RequirementStatus::NotStarted);
    expect($task->origin)->toBe(DataOrigin::AiSuggestion);
    expect($task->due_date)->toBeNull();
    expect($task->position)->toBe(1);
    expect($task->requirements()->pluck('requirements.id')->sort()->values()->all())->toBe([$requirements[0]->id, $requirements[1]->id]);
    expect($proposal->fresh()->status)->toBe(ProposalStatus::Approved);
    expect($proposal->fresh()->decided_at)->not->toBeNull();
});

test('the request cannot change the requirement links or the description of a task', function () {
    [$project, $proposal, $requirements] = proposalWithRequirements();
    $foreign = Requirement::factory()->create();

    $this->actingAs($project->user)
        ->put(route('projects.task-proposals.update', [$project, $proposal]), ['tasks' => [[
            'index' => 0,
            'title' => 'Susun ERD',
            'description' => 'Diubah diam-diam',
            'requirement_ids' => [$foreign->id],
        ]]])
        ->assertSessionHasNoErrors();

    $task = Task::query()->firstOrFail();

    expect($task->description)->toBe('Gambar ERD');
    expect($task->requirements()->pluck('requirements.id')->all())->toBe([$requirements[0]->id]);
});

test('an invalid selection is rejected and nothing is saved', function (array $payload) {
    [$project, $proposal] = proposalWithRequirements();

    $this->actingAs($project->user)
        ->put(route('projects.task-proposals.update', [$project, $proposal]), $payload)
        ->assertSessionHasErrors();

    expect(Task::query()->count())->toBe(0);
    expect($proposal->fresh()->status)->toBe(ProposalStatus::Pending);
})->with([
    'empty payload' => [[]],
    'no tasks' => [['tasks' => []]],
    'index out of range' => [['tasks' => [['index' => 5, 'title' => 'Judul sah']]]],
    'title too short' => [['tasks' => [['index' => 0, 'title' => 'ab']]]],
    'duplicate index' => [['tasks' => [['index' => 0, 'title' => 'Judul A'], ['index' => 0, 'title' => 'Judul B']]]],
]);

test('the validation message asks for at least one task', function () {
    [$project, $proposal] = proposalWithRequirements();

    $this->actingAs($project->user)
        ->put(route('projects.task-proposals.update', [$project, $proposal]), [])
        ->assertSessionHasErrors(['tasks' => 'Pilih minimal satu tugas untuk disimpan.']);
});

test('another user gets a 404 and nothing is saved', function () {
    [$project, $proposal] = proposalWithRequirements();

    $this->actingAs(User::factory()->create())
        ->put(route('projects.task-proposals.update', [$project, $proposal]), ['tasks' => [['index' => 0, 'title' => 'Susun ERD']]])
        ->assertNotFound();

    expect(Task::query()->count())->toBe(0);
});

test('a proposal cannot be reached through a different project', function () {
    [$project, $proposal] = proposalWithRequirements();
    $other = Project::factory()->for($project->user)->create();

    $this->actingAs($project->user)
        ->put(route('projects.task-proposals.update', [$other, $proposal]), ['tasks' => [['index' => 0, 'title' => 'Susun ERD']]])
        ->assertNotFound();

    expect(Task::query()->count())->toBe(0);
});

test('a proposal that was already decided cannot be approved again', function (ProposalStatus $status) {
    [$project, $proposal] = proposalWithRequirements();
    $proposal->update(['status' => $status]);

    $this->actingAs($project->user)
        ->put(route('projects.task-proposals.update', [$project, $proposal]), ['tasks' => [['index' => 0, 'title' => 'Susun ERD']]])
        ->assertSessionHasErrors(['tasks' => 'Usulan ini sudah diputuskan.']);

    expect(Task::query()->count())->toBe(0);
})->with([
    'approved' => ProposalStatus::Approved,
    'rejected' => ProposalStatus::Rejected,
]);

test('rejecting marks the proposal as rejected and saves nothing', function () {
    [$project, $proposal] = proposalWithRequirements();

    $this->actingAs($project->user)
        ->delete(route('projects.task-proposals.destroy', [$project, $proposal]))
        ->assertRedirect(route('projects.show', $project));

    expect($proposal->fresh()->status)->toBe(ProposalStatus::Rejected);
    expect(Task::query()->count())->toBe(0);
});

test('another user cannot reject a proposal', function () {
    [$project, $proposal] = proposalWithRequirements();

    $this->actingAs(User::factory()->create())
        ->delete(route('projects.task-proposals.destroy', [$project, $proposal]))
        ->assertNotFound();

    expect($proposal->fresh()->status)->toBe(ProposalStatus::Pending);
});

test('a proposal that was already decided cannot be rejected', function () {
    [$project, $proposal] = proposalWithRequirements();
    $proposal->update(['status' => ProposalStatus::Approved]);

    $this->actingAs($project->user)
        ->delete(route('projects.task-proposals.destroy', [$project, $proposal]))
        ->assertSessionHasErrors(['proposal' => 'Usulan ini sudah diputuskan.']);

    expect($proposal->fresh()->status)->toBe(ProposalStatus::Approved);
});
