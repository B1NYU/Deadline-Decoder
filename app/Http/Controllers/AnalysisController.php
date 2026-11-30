<?php

namespace App\Http\Controllers;

use App\Enums\AnalysisStatus;
use App\Enums\ProjectStatus;
use App\Jobs\RunAnalysisJob;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AnalysisController extends Controller
{
    /**
     * Queue an analysis of the project's documents.
     */
    public function store(Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        $reason = $project->analysisBlockedReason();

        if ($reason !== null) {
            throw ValidationException::withMessages(['analysis' => $reason]);
        }

        $run = $project->analysisRuns()->create([
            'status' => AnalysisStatus::Pending,
            'prompt_version' => (string) config('analysis.prompt_version'),
        ]);

        $project->forceFill(['status' => ProjectStatus::Analyzing])->save();

        RunAnalysisJob::dispatch($run->id)->afterCommit();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Analisis dimulai. Hasilnya muncul setelah selesai.')]);

        return to_route('projects.show', $project);
    }
}
