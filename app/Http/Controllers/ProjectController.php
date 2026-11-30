<?php

namespace App\Http\Controllers;

use App\Enums\AnalysisStatus;
use App\Http\Requests\Projects\ProjectRequest;
use App\Http\Resources\AnalysisRunResource;
use App\Http\Resources\DeadlineResource;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\RequirementResource;
use App\Models\AnalysisRun;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    /**
     * Show the signed in user's projects.
     */
    public function index(Request $request): Response
    {
        $projects = $request->user()
            ->projects()
            ->latest()
            ->latest('id')
            ->paginate(12)
            ->through(fn (Project $project): array => $this->projectData($project));

        return Inertia::render('projects/index', [
            'projects' => $projects,
        ]);
    }

    /**
     * Show the form for creating a project.
     */
    public function create(): Response
    {
        return Inertia::render('projects/create');
    }

    /**
     * Store a newly created project.
     */
    public function store(ProjectRequest $request): RedirectResponse
    {
        $project = $request->user()->projects()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proyek berhasil dibuat.')]);

        return to_route('projects.show', $project);
    }

    /**
     * Show a project.
     */
    public function show(Project $project): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('projects/show', [
            'project' => $this->projectData($project),
            'documents' => fn (): array => DocumentResource::collection(
                $project->documents()->withCount('chunks')->latest()->latest('id')->get()
            )->resolve(),
            'limits' => [
                'maxTextChars' => (int) config('documents.max_text_chars'),
                'minTextChars' => (int) config('documents.min_text_chars'),
                'maxPdfMb' => intdiv((int) config('documents.max_pdf_kb'), 1024),
            ],
            'analysis' => fn (): ?array => $this->runData(
                $project->analysisRuns()->latest()->latest('id')->first()
            ),
            'analysisResult' => fn (): ?array => $this->runData(
                $project->analysisRuns()
                    ->where('status', AnalysisStatus::Succeeded->value)
                    ->latest()
                    ->latest('id')
                    ->first()
            ),
            'analysisBlockedReason' => fn (): ?string => $project->analysisBlockedReason(),
            'requirements' => fn (): array => RequirementResource::collection(
                $project->requirements()->orderBy('id')->get()
            )->resolve(),
            'deadlines' => fn (): array => DeadlineResource::collection(
                $project->deadlines()->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id')->get()
            )->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function runData(?AnalysisRun $run): ?array
    {
        return $run === null ? null : (new AnalysisRunResource($run))->resolve();
    }

    /**
     * Show the form for editing a project.
     */
    public function edit(Project $project): Response
    {
        Gate::authorize('update', $project);

        return Inertia::render('projects/edit', [
            'project' => $this->projectData($project),
        ]);
    }

    /**
     * Update a project.
     */
    public function update(ProjectRequest $request, Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);

        $project->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proyek diperbarui.')]);

        return to_route('projects.show', $project);
    }

    /**
     * Delete a project.
     */
    public function destroy(Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Proyek dihapus.')]);

        return to_route('projects.index');
    }

    /**
     * @return array{id: int, title: string, description: string|null, status: string, created_at: string|null}
     */
    private function projectData(Project $project): array
    {
        return [
            'id' => $project->id,
            'title' => $project->title,
            'description' => $project->description,
            'status' => $project->status->value,
            'created_at' => $project->created_at?->toIso8601String(),
        ];
    }
}
