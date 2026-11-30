<?php

use App\Enums\AnalysisStatus;
use App\Enums\ProjectStatus;
use App\Jobs\RunAnalysisJob;
use App\Models\AnalysisRun;
use App\Services\Ai\AiRequestFailedException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'ai.default' => 'gemini',
        'ai.gemini.api_key' => 'kunci-rahasia-uji',
        'ai.gemini.retry_backoff_ms' => [0, 0],
    ]);
});

test('it analyses a pending run from start to finish', function () {
    $run = AnalysisRun::factory()->for(analyzableProject())->create();
    fakeGemini(validAnalysisAnswer());

    RunAnalysisJob::dispatchSync($run->id);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Succeeded);
});

test('it ignores a run that already finished', function () {
    $run = AnalysisRun::factory()->for(analyzableProject())->succeeded()->create();
    Http::preventStrayRequests();

    RunAnalysisJob::dispatchSync($run->id);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Succeeded);
    Http::assertNothingSent();
});

test('it ignores a run that no longer exists', function () {
    Http::preventStrayRequests();

    expect(fn () => RunAnalysisJob::dispatchSync(999999))->not->toThrow(Throwable::class);
});

test('it marks the run failed with a friendly message once a temporary failure is not retried any more', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'rahasia penyedia']], 503)]);

    expect(fn () => RunAnalysisJob::dispatchSync($run->id))->toThrow(AiRequestFailedException::class);

    $run->refresh();

    expect($run->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->toContain('sibuk');
    expect($run->error_message)->not->toContain('rahasia penyedia');
    expect($project->fresh()->status)->toBe(ProjectStatus::Failed);
});

test('an unexpected exception is recorded without internal details', function () {
    $run = AnalysisRun::factory()->for(analyzableProject())->running()->create();

    (new RunAnalysisJob($run->id))->failed(new RuntimeException('rahasia internal'));

    $run->refresh();

    expect($run->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->not->toContain('rahasia internal');
});
