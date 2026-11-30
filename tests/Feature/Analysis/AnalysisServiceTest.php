<?php

use App\Enums\AnalysisStatus;
use App\Enums\DataOrigin;
use App\Enums\ProjectStatus;
use App\Enums\RequirementKind;
use App\Enums\RequirementStatus;
use App\Models\AnalysisRun;
use App\Models\Requirement;
use App\Services\Ai\AiRequestFailedException;
use App\Services\Analysis\AnalysisService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'ai.default' => 'gemini',
        'ai.gemini.api_key' => 'kunci-rahasia-uji',
        'ai.gemini.retry_backoff_ms' => [0, 0],
    ]);
});

test('it stores verified requirements and deadlines and marks the project ready', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    fakeGemini(validAnalysisAnswer());

    app(AnalysisService::class)->run($run);

    $run->refresh();
    $requirement = $project->requirements()->firstOrFail();
    $deadline = $project->deadlines()->firstOrFail();

    expect($run->status)->toBe(AnalysisStatus::Succeeded);
    expect($run->suggested_title)->toBe('Tugas Besar Basis Data');
    expect($run->uncertainties)->toBe(['Durasi demo tidak disebutkan.']);
    expect($run->repair_attempts)->toBe(0);
    expect($run->input_tokens)->toBe(1000);
    expect($run->output_tokens)->toBe(200);
    expect($run->thinking_tokens)->toBe(50);
    expect($run->prompt_version)->toBe('analysis_v1');

    expect($requirement->kind)->toBe(RequirementKind::Requirement);
    expect($requirement->origin)->toBe(DataOrigin::Document);
    expect($requirement->status)->toBe(RequirementStatus::NotStarted);
    expect($requirement->evidence_verified)->toBeTrue();
    expect($requirement->source_page)->toBe(2);
    expect($requirement->source_section)->toBe('1. Ketentuan');

    expect($deadline->due_date?->toDateString())->toBe('2026-12-11');
    expect($deadline->is_ambiguous)->toBeFalse();
    expect($deadline->origin)->toBe(DataOrigin::Document);

    expect($project->fresh()->status)->toBe(ProjectStatus::Ready);
});

test('it stores a requirement with unverified evidence as an ai suggestion', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    $answer = validAnalysisAnswer();
    $answer['requirements'][0]['evidence_quote'] = 'Wajib memakai framework Laravel';
    fakeGemini($answer);

    app(AnalysisService::class)->run($run);

    $requirement = $project->requirements()->firstOrFail();

    expect($requirement->origin)->toBe(DataOrigin::AiSuggestion);
    expect($requirement->evidence_verified)->toBeFalse();
    expect($run->refresh()->warnings)->toHaveCount(1);
});

test('it asks the model to repair an invalid answer and adds up the token usage', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    $broken = validAnalysisAnswer();
    unset($broken['title']);
    fakeGemini($broken, validAnalysisAnswer());

    app(AnalysisService::class)->run($run);

    $run->refresh();

    expect($run->status)->toBe(AnalysisStatus::Succeeded);
    expect($run->repair_attempts)->toBe(1);
    expect($run->input_tokens)->toBe(2000);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], '<errors>'));
});

test('it fails the run after the repair limit and stores nothing', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    fakeGemini('bukan json', 'masih bukan json', 'tetap bukan json');

    app(AnalysisService::class)->run($run);

    $run->refresh();

    expect($run->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->toContain('3 percobaan');
    expect($run->validation_errors)->not->toBeEmpty();
    expect($project->requirements()->count())->toBe(0);
    expect($project->deadlines()->count())->toBe(0);
    expect($project->fresh()->status)->toBe(ProjectStatus::Failed);
    Http::assertSentCount(3);
});

test('it stops repairing when the time budget is spent', function () {
    config(['analysis.repair_deadline_seconds' => -1]);
    $run = AnalysisRun::factory()->for(analyzableProject())->create();
    fakeGemini('bukan json');

    app(AnalysisService::class)->run($run);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Failed);
    Http::assertSentCount(1);
});

test('it fails the run without retrying when the provider rejects the request', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'schema ditolak']], 400)]);

    app(AnalysisService::class)->run($run);

    $run->refresh();

    expect($run->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->toContain('menolak permintaan');
    expect($run->error_message)->not->toContain('schema ditolak');
    expect($project->fresh()->status)->toBe(ProjectStatus::Failed);
    Http::assertSentCount(1);
});

test('it rethrows a temporary provider failure so the queue can retry', function () {
    $run = AnalysisRun::factory()->for(analyzableProject())->create();
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'sibuk']], 503)]);

    expect(fn () => app(AnalysisService::class)->run($run))->toThrow(AiRequestFailedException::class);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Running);
});

test('it fails without calling the model when the project has no processed documents', function () {
    $run = AnalysisRun::factory()->create();
    Http::preventStrayRequests();

    app(AnalysisService::class)->run($run);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->toContain('Belum ada dokumen');
    Http::assertNothingSent();
});

test('it keeps the project ready and its earlier results when a rerun fails', function () {
    $project = analyzableProject();
    $project->forceFill(['status' => ProjectStatus::Ready])->save();
    AnalysisRun::factory()->for($project)->succeeded()->create();
    $existing = Requirement::factory()->for($project)->create();
    $run = AnalysisRun::factory()->for($project)->create();
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 400)]);

    app(AnalysisService::class)->run($run);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Failed);
    expect($project->fresh()->status)->toBe(ProjectStatus::Ready);
    expect($existing->fresh())->not->toBeNull();
});

test('it replaces earlier untouched results but keeps requirements added by the user', function () {
    $project = analyzableProject();
    $old = Requirement::factory()->for($project)->create(['description' => 'Hasil analisis lama']);
    $mine = Requirement::factory()->for($project)->byUser()->create(['description' => 'Catatan saya']);
    $run = AnalysisRun::factory()->for($project)->create();
    fakeGemini(validAnalysisAnswer());

    app(AnalysisService::class)->run($run);

    expect($old->fresh())->toBeNull();
    expect($mine->fresh())->not->toBeNull();
    expect($project->requirements()->count())->toBe(2);
});

test('it refuses to rerun when the user already started working on the results', function () {
    $project = analyzableProject();
    $started = Requirement::factory()->for($project)->inProgress()->create();
    $run = AnalysisRun::factory()->for($project)->create();
    Http::preventStrayRequests();

    app(AnalysisService::class)->run($run);

    expect($run->refresh()->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->toContain('kemajuanmu');
    expect($started->fresh())->not->toBeNull();
    Http::assertNothingSent();
});

test('it fails the run at once when the provider quota is exhausted', function () {
    $project = analyzableProject();
    $run = AnalysisRun::factory()->for($project)->create();
    Http::preventStrayRequests();
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
        'error' => [
            'message' => 'You exceeded your current quota.',
            'details' => [[
                '@type' => 'type.googleapis.com/google.rpc.QuotaFailure',
                'violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier', 'quotaValue' => '20']],
            ]],
        ],
    ], 429)]);

    app(AnalysisService::class)->run($run);

    $run->refresh();

    expect($run->status)->toBe(AnalysisStatus::Failed);
    expect($run->error_message)->toContain('besok');
    expect($project->fresh()->status)->toBe(ProjectStatus::Failed);
    Http::assertSentCount(1);
});
