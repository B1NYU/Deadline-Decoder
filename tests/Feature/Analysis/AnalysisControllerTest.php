<?php

use App\Enums\AnalysisStatus;
use App\Enums\ProjectStatus;
use App\Jobs\RunAnalysisJob;
use App\Models\AnalysisRun;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

test('guests cannot start an analysis', function () {
    $project = analyzableProject();

    $this->post(route('projects.analyses.store', $project))->assertRedirect(route('login'));

    expect(AnalysisRun::query()->count())->toBe(0);
});

test('another user gets a 404 and nothing is queued', function () {
    Queue::fake([RunAnalysisJob::class]);
    $project = analyzableProject();

    $this->actingAs(User::factory()->create())
        ->post(route('projects.analyses.store', $project))
        ->assertNotFound();

    expect(AnalysisRun::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('the owner queues an analysis and the project becomes analyzing', function () {
    Queue::fake([RunAnalysisJob::class]);
    $project = analyzableProject();

    $this->actingAs($project->user)
        ->post(route('projects.analyses.store', $project))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('projects.show', $project));

    $run = AnalysisRun::query()->firstOrFail();

    expect($run->status)->toBe(AnalysisStatus::Pending);
    expect($run->project_id)->toBe($project->id);
    expect($project->fresh()->status)->toBe(ProjectStatus::Analyzing);
    Queue::assertPushed(RunAnalysisJob::class, fn (RunAnalysisJob $job): bool => $job->analysisRunId === $run->id);
});

test('an analysis cannot start without a processed document', function () {
    Queue::fake([RunAnalysisJob::class]);
    $project = Project::factory()->create();

    $this->actingAs($project->user)
        ->post(route('projects.analyses.store', $project))
        ->assertSessionHasErrors(['analysis' => 'Tambahkan dokumen dan tunggu sampai selesai diproses sebelum menganalisis.']);

    expect(AnalysisRun::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('an analysis cannot start while another one is running', function () {
    Queue::fake([RunAnalysisJob::class]);
    $project = analyzableProject();
    AnalysisRun::factory()->for($project)->running()->create();

    $this->actingAs($project->user)
        ->post(route('projects.analyses.store', $project))
        ->assertSessionHasErrors(['analysis' => 'Analisis untuk proyek ini sedang berjalan.']);

    expect(AnalysisRun::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

test('an analysis cannot start once the user began working on the results', function () {
    Queue::fake([RunAnalysisJob::class]);
    $project = analyzableProject();
    Requirement::factory()->for($project)->inProgress()->create();

    $this->actingAs($project->user)
        ->post(route('projects.analyses.store', $project))
        ->assertSessionHasErrors(['analysis' => 'Sebagian persyaratan sudah mulai dikerjakan. Analisis ulang akan menghapus kemajuan itu, jadi belum diizinkan.']);

    expect(AnalysisRun::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});
