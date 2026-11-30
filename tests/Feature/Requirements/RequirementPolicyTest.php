<?php

use App\Models\Requirement;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('the owner may update their requirement', function () {
    $requirement = Requirement::factory()->create();

    expect(Gate::forUser($requirement->project->user)->allows('update', $requirement))->toBeTrue();
});

test('other users receive a not found response', function () {
    $requirement = Requirement::factory()->create();

    $response = Gate::forUser(User::factory()->create())->inspect('update', $requirement);

    expect($response->status())->toBe(404);
});
