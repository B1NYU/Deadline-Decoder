<?php

use App\Enums\AnalysisStatus;
use App\Models\AnalysisRun;
use App\Models\Deadline;
use App\Models\Project;
use App\Models\Requirement;
use Inertia\Testing\AssertableInertia as Assert;

test('the project page has no analysis before the first run', function () {
    $project = Project::factory()->create();

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysis', null)
            ->where('analysisResult', null)
            ->has('requirements', 0)
            ->has('deadlines', 0)
            ->where('analysisBlockedReason', 'Tambahkan dokumen dan tunggu sampai selesai diproses sebelum menganalisis.'));
});

test('the project page reports the latest run and its results', function () {
    $project = analyzableProject();
    AnalysisRun::factory()->for($project)->succeeded()->create([
        'suggested_title' => 'Tugas Besar Basis Data',
        'summary' => 'Ringkasan uji',
        'uncertainties' => ['Durasi demo tidak disebutkan.'],
        'model' => 'gemini-3.8-flash',
    ]);
    Requirement::factory()->for($project)->create(['description' => 'Rancang ERD']);
    Deadline::factory()->for($project)->create([
        'label' => 'Laporan akhir',
        'date_text' => 'Jumat, 11 Desember 2026',
        'due_date' => '2026-12-11',
        'is_ambiguous' => false,
    ]);

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysis.status', 'succeeded')
            ->where('analysisResult.summary', 'Ringkasan uji')
            ->where('analysisResult.uncertainties', ['Durasi demo tidak disebutkan.'])
            ->where('requirements.0.description', 'Rancang ERD')
            ->where('requirements.0.origin', 'document')
            ->where('requirements.0.status', 'not_started')
            ->where('deadlines.0.due_date', '2026-12-11')
            ->where('deadlines.0.is_ambiguous', false)
            ->where('analysisBlockedReason', null));
});

test('deadlines without a date come after dated ones', function () {
    $project = Project::factory()->create();
    Deadline::factory()->for($project)->create(['label' => 'Tanpa tanggal', 'due_date' => null]);
    Deadline::factory()->for($project)->create(['label' => 'Bertanggal', 'due_date' => '2026-12-11']);

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('deadlines.0.label', 'Bertanggal')
            ->where('deadlines.1.label', 'Tanpa tanggal'));
});

test('a failed rerun keeps the earlier result visible', function () {
    $project = analyzableProject();
    AnalysisRun::factory()->for($project)->succeeded()->create(['summary' => 'Hasil lama']);
    AnalysisRun::factory()->for($project)->create([
        'status' => AnalysisStatus::Failed,
        'error_message' => 'Gagal lagi.',
    ]);

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysis.status', 'failed')
            ->where('analysis.error_message', 'Gagal lagi.')
            ->where('analysisResult.summary', 'Hasil lama'));
});

test('the project page lists only its own requirements and deadlines', function () {
    $project = Project::factory()->create();
    Requirement::factory()->for($project)->create();
    Requirement::factory()->create();
    Deadline::factory()->create();

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requirements', 1)
            ->has('deadlines', 0));
});

test('while an analysis runs the page explains why a new one cannot start', function () {
    $project = analyzableProject();
    AnalysisRun::factory()->for($project)->running()->create();

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysisBlockedReason', 'Analisis untuk proyek ini sedang berjalan.'));
});

test('once work on a requirement has started the page explains why a rerun is blocked', function () {
    $project = analyzableProject();
    Requirement::factory()->for($project)->inProgress()->create();

    $this->actingAs($project->user)
        ->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('analysisBlockedReason', 'Sebagian persyaratan sudah mulai dikerjakan. Analisis ulang akan menghapus kemajuan itu, jadi belum diizinkan.'));
});
