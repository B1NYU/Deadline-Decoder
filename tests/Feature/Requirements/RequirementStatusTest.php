<?php

use App\Enums\DataOrigin;
use App\Enums\RequirementStatus;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\User;

test('guests cannot change a requirement status', function () {
    $requirement = Requirement::factory()->create();

    $this->patch(route('projects.requirements.update', [$requirement->project, $requirement]), ['status' => 'completed'])
        ->assertRedirect(route('login'));

    expect($requirement->fresh()->status)->toBe(RequirementStatus::NotStarted);
});

test('the owner can set the status of a requirement', function (RequirementStatus $status) {
    $requirement = Requirement::factory()->create();

    $this->actingAs($requirement->project->user)
        ->patch(route('projects.requirements.update', [$requirement->project, $requirement]), ['status' => $status->value])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('projects.show', $requirement->project));

    expect($requirement->fresh()->status)->toBe($status);
})->with([
    'in progress' => RequirementStatus::InProgress,
    'completed' => RequirementStatus::Completed,
    'not started' => RequirementStatus::NotStarted,
]);

test('an invalid status is rejected with a clear message', function (array $payload, string $message) {
    $requirement = Requirement::factory()->inProgress()->create();

    $this->actingAs($requirement->project->user)
        ->patch(route('projects.requirements.update', [$requirement->project, $requirement]), $payload)
        ->assertSessionHasErrors(['status' => $message]);

    expect($requirement->fresh()->status)->toBe(RequirementStatus::InProgress);
})->with([
    'unknown value' => [['status' => 'selesai'], 'Status persyaratan tidak dikenal.'],
    'empty value' => [['status' => ''], 'Pilih status persyaratan.'],
    'missing value' => [[], 'Pilih status persyaratan.'],
]);

test('another user gets a 404 and the status stays the same', function (array $payload) {
    $requirement = Requirement::factory()->create();

    $this->actingAs(User::factory()->create())
        ->patch(route('projects.requirements.update', [$requirement->project, $requirement]), $payload)
        ->assertNotFound();

    expect($requirement->fresh()->status)->toBe(RequirementStatus::NotStarted);
})->with([
    'valid payload' => [['status' => 'completed']],
    'invalid payload' => [[]],
]);

test('a requirement cannot be changed through a different project of the same user', function () {
    $user = User::factory()->create();
    $ownProject = Project::factory()->for($user)->create();
    $requirement = Requirement::factory()->for(Project::factory()->for($user))->create();

    $this->actingAs($user)
        ->patch(route('projects.requirements.update', [$ownProject, $requirement]), ['status' => 'completed'])
        ->assertNotFound();

    expect($requirement->fresh()->status)->toBe(RequirementStatus::NotStarted);
});

test('only the status can be changed through this endpoint', function () {
    $other = Project::factory()->create();
    $requirement = Requirement::factory()->create(['description' => 'Asli']);

    $this->actingAs($requirement->project->user)
        ->patch(route('projects.requirements.update', [$requirement->project, $requirement]), [
            'status' => 'completed',
            'description' => 'Diubah',
            'origin' => 'user',
            'project_id' => $other->id,
        ])
        ->assertSessionHasNoErrors();

    $fresh = $requirement->fresh();

    expect($fresh->description)->toBe('Asli');
    expect($fresh->origin)->toBe(DataOrigin::Document);
    expect($fresh->project_id)->toBe($requirement->project_id);
    expect($fresh->status)->toBe(RequirementStatus::Completed);
});
