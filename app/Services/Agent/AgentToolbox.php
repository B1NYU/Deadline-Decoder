<?php

namespace App\Services\Agent;

use App\Models\Project;
use App\Models\Requirement;
use App\Services\Retrieval\FulltextRetriever;
use App\Services\Retrieval\RetrievedChunk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AgentToolbox
{
    public function __construct(private FulltextRetriever $retriever) {}

    /**
     * The tools the agent may call, with a description for the prompt.
     *
     * @return array<string, string>
     */
    public function descriptions(): array
    {
        return [
            'get_requirements' => 'Tanpa argumen. Mengembalikan persyaratan proyek beserta ref-nya (r1, r2, ...).',
            'search_document' => 'Argumen: query (kata kunci 3-200 karakter). Mencari potongan teks dokumen yang relevan.',
            'check_requirement_coverage' => 'Argumen opsional: planned_refs (daftar ref yang akan kamu tangani). Mengembalikan ref yang belum punya tugas.',
            'propose_task_plan' => 'Argumen: tasks (daftar objek dengan title, description, requirement_refs). Mengajukan usulan rencana untuk ditinjau pengguna. Mengakhiri proses.',
        ];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->descriptions());
    }

    /**
     * Run one tool for one project. The project always comes from the server, never from the model.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     *
     * @throws AgentToolException
     */
    public function run(string $tool, array $args, Project $project): array
    {
        return match ($tool) {
            'get_requirements' => $this->getRequirements($project),
            'search_document' => $this->searchDocument($project, $args),
            'check_requirement_coverage' => $this->checkCoverage($project, $args),
            'propose_task_plan' => $this->proposePlan($project, $args),
            default => throw new AgentToolException('Tool tidak dikenal atau tidak diizinkan.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function getRequirements(Project $project): array
    {
        $items = [];

        foreach ($this->refMap($project) as $ref => $requirement) {
            $items[] = [
                'ref' => $ref,
                'description' => $requirement->description,
                'kind' => $requirement->kind->value,
                'status' => $requirement->status->value,
                'page' => $requirement->source_page,
            ];
        }

        return ['count' => count($items), 'requirements' => $items];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function searchDocument(Project $project, array $args): array
    {
        $validator = Validator::make($args, ['query' => ['required', 'string', 'min:3', 'max:200']]);

        if ($validator->fails()) {
            throw new AgentToolException('query wajib berupa teks 3-200 karakter.');
        }

        $results = $this->retriever->retrieve($project, (string) $args['query'], 3);

        return [
            'results' => array_map(fn (RetrievedChunk $chunk): array => [
                'page' => $chunk->page,
                'section' => $chunk->section,
                'excerpt' => Str::limit((string) preg_replace('/\s+/u', ' ', $chunk->content), 500),
            ], $results),
            'note' => $results === [] ? 'Tidak ada potongan yang cocok.' : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function checkCoverage(Project $project, array $args): array
    {
        $validator = Validator::make($args, [
            'planned_refs' => ['nullable', 'array', 'max:60'],
            'planned_refs.*' => ['string'],
        ]);

        if ($validator->fails()) {
            throw new AgentToolException('planned_refs harus berupa daftar teks ref.');
        }

        $map = $this->refMap($project);
        $ids = array_map(fn (Requirement $requirement): int => $requirement->id, array_values($map));
        $covered = array_map('intval', DB::table('requirement_task')->whereIn('requirement_id', $ids)->pluck('requirement_id')->all());
        $planned = array_map('strval', (array) ($args['planned_refs'] ?? []));
        $uncovered = [];

        foreach ($map as $ref => $requirement) {
            if (! in_array($requirement->id, $covered, true) && ! in_array($ref, $planned, true)) {
                $uncovered[] = $ref;
            }
        }

        return ['uncovered_refs' => $uncovered, 'total' => count($map)];
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    private function proposePlan(Project $project, array $args): array
    {
        $max = (int) config('agent.max_tasks');

        $validator = Validator::make($args, [
            'tasks' => ['required', 'array', 'min:1', "max:{$max}"],
            'tasks.*.title' => ['required', 'string', 'min:3', 'max:150'],
            'tasks.*.description' => ['nullable', 'string', 'max:500'],
            'tasks.*.requirement_refs' => ['required', 'array', 'min:1', 'max:20'],
            'tasks.*.requirement_refs.*' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            throw new AgentToolException('Usulan tidak valid: '.implode(' ', array_slice($validator->errors()->all(), 0, 5)));
        }

        $map = $this->refMap($project);
        $tasks = [];
        $covered = [];

        foreach ($args['tasks'] as $index => $task) {
            $ids = [];

            foreach ($task['requirement_refs'] as $ref) {
                if (! isset($map[$ref])) {
                    throw new AgentToolException("tasks.{$index}.requirement_refs memuat ref yang tidak ada: {$ref}. Panggil get_requirements untuk melihat ref yang benar.");
                }

                $ids[$map[$ref]->id] = $map[$ref]->id;
                $covered[$ref] = true;
            }

            $description = trim((string) ($task['description'] ?? ''));

            $tasks[] = [
                'title' => trim((string) $task['title']),
                'description' => $description === '' ? null : $description,
                'requirement_ids' => array_values($ids),
            ];
        }

        return [
            'tasks' => $tasks,
            'uncovered_refs' => array_values(array_diff(array_keys($map), array_keys($covered))),
        ];
    }

    /**
     * Short, stable references (r1, r2, ...) so the model never handles database ids.
     *
     * @return array<string, Requirement>
     */
    private function refMap(Project $project): array
    {
        $map = [];

        foreach ($project->requirements()->orderBy('id')->limit(60)->get() as $index => $requirement) {
            $map['r'.($index + 1)] = $requirement;
        }

        return $map;
    }
}
