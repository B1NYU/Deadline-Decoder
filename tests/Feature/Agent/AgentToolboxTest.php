<?php

use App\Models\Project;
use App\Models\Requirement;
use App\Models\Task;
use App\Services\Agent\AgentToolbox;
use App\Services\Agent\AgentToolException;
use App\Services\Retrieval\FulltextRetriever;
use App\Services\Retrieval\RetrievedChunk;

use function Pest\Laravel\mock;

function toolboxProject(): Project
{
    $project = Project::factory()->create();
    Requirement::factory()->for($project)->create(['description' => 'Rancang ERD']);
    Requirement::factory()->for($project)->create(['description' => 'Kumpulkan laporan']);

    return $project;
}

test('it lists the requirements of the project with short references', function () {
    $result = app(AgentToolbox::class)->run('get_requirements', [], toolboxProject());

    expect($result['count'])->toBe(2);
    expect(array_column($result['requirements'], 'ref'))->toBe(['r1', 'r2']);
    expect($result['requirements'][0]['description'])->toBe('Rancang ERD');
});

test('it never lists requirements of another project', function () {
    Requirement::factory()->create(['description' => 'Milik proyek lain']);

    $result = app(AgentToolbox::class)->run('get_requirements', [], toolboxProject());

    expect(array_column($result['requirements'], 'description'))->not->toContain('Milik proyek lain');
});

test('it returns excerpts of the chunks the search finds', function () {
    mock(FulltextRetriever::class, fn ($mock) => $mock->shouldReceive('retrieve')->once()->andReturn([
        new RetrievedChunk(1, 1, 3, '2. Ketentuan', "Rancang ERD\ndengan minimal 8 entitas.", 1.5),
    ]));

    $result = app(AgentToolbox::class)->run('search_document', ['query' => 'entitas'], toolboxProject());

    expect($result['results'])->toHaveCount(1);
    expect($result['results'][0]['page'])->toBe(3);
    expect($result['results'][0]['excerpt'])->toBe('Rancang ERD dengan minimal 8 entitas.');
    expect($result['note'])->toBeNull();
});

test('it says so when the search finds nothing', function () {
    mock(FulltextRetriever::class, fn ($mock) => $mock->shouldReceive('retrieve')->once()->andReturn([]));

    $result = app(AgentToolbox::class)->run('search_document', ['query' => 'entitas'], toolboxProject());

    expect($result['results'])->toBe([]);
    expect($result['note'])->toBe('Tidak ada potongan yang cocok.');
});

test('it rejects a search without usable keywords', function (mixed $query) {
    expect(fn () => app(AgentToolbox::class)->run('search_document', ['query' => $query], toolboxProject()))
        ->toThrow(AgentToolException::class);
})->with([
    'empty' => '',
    'too short' => 'ab',
    'too long' => str_repeat('a', 201),
]);

test('it reports requirements without a task as uncovered', function () {
    $project = toolboxProject();
    $covered = $project->requirements()->orderBy('id')->firstOrFail();
    Task::factory()->for($project)->create()->requirements()->attach($covered->id);

    $result = app(AgentToolbox::class)->run('check_requirement_coverage', [], $project);

    expect($result['uncovered_refs'])->toBe(['r2']);
    expect($result['total'])->toBe(2);
});

test('it counts planned references as covered', function () {
    $result = app(AgentToolbox::class)->run('check_requirement_coverage', ['planned_refs' => ['r1', 'r2']], toolboxProject());

    expect($result['uncovered_refs'])->toBe([]);
});

test('it turns a valid plan into tasks linked to requirement ids', function () {
    $project = toolboxProject();
    $first = $project->requirements()->orderBy('id')->firstOrFail();

    $result = app(AgentToolbox::class)->run('propose_task_plan', [
        'tasks' => [['title' => 'Susun ERD', 'description' => 'Gambar ERD', 'requirement_refs' => ['r1']]],
    ], $project);

    expect($result['tasks'])->toBe([['title' => 'Susun ERD', 'description' => 'Gambar ERD', 'requirement_ids' => [$first->id]]]);
    expect($result['uncovered_refs'])->toBe(['r2']);
});

test('it rejects an invalid plan', function (array $args) {
    expect(fn () => app(AgentToolbox::class)->run('propose_task_plan', $args, toolboxProject()))
        ->toThrow(AgentToolException::class);
})->with([
    'no tasks' => [['tasks' => []]],
    'title too short' => [['tasks' => [['title' => 'ab', 'requirement_refs' => ['r1']]]]],
    'no references' => [['tasks' => [['title' => 'Susun ERD', 'requirement_refs' => []]]]],
    'unknown reference' => [['tasks' => [['title' => 'Susun ERD', 'requirement_refs' => ['r9']]]]],
]);

test('it rejects more tasks than the limit', function () {
    config(['agent.max_tasks' => 1]);
    $task = ['title' => 'Susun ERD', 'requirement_refs' => ['r1']];

    expect(fn () => app(AgentToolbox::class)->run('propose_task_plan', ['tasks' => [$task, $task]], toolboxProject()))
        ->toThrow(AgentToolException::class);
});

test('it refuses a tool that is not on the list', function (string $tool) {
    expect(fn () => app(AgentToolbox::class)->run($tool, [], toolboxProject()))
        ->toThrow(AgentToolException::class, 'tidak diizinkan');
})->with(['save_approved_tasks', 'delete_project', '']);
