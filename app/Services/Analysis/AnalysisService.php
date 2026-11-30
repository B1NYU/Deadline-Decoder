<?php

namespace App\Services\Analysis;

use App\Enums\AnalysisStatus;
use App\Enums\DataOrigin;
use App\Enums\ProjectStatus;
use App\Enums\RequirementKind;
use App\Enums\RequirementStatus;
use App\Models\AnalysisRun;
use App\Models\Project;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiRequestFailedException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class AnalysisService
{
    public function __construct(
        private AiClient $client,
        private AnalysisInputBuilder $inputBuilder,
        private AnalysisResultValidator $validator,
    ) {}

    /**
     * Analyse the project's documents, validate the answer, and store the verified results.
     *
     * Failures the user can do nothing about are recorded on the run. A temporary provider
     * failure is rethrown so the queue can retry the job later.
     *
     * @throws AiRequestFailedException when the provider failed in a way that is worth retrying
     */
    public function run(AnalysisRun $run): void
    {
        $project = $run->project;

        if ($project->hasProgressedRequirements()) {
            $run->fail('Persyaratan hasil analisis sebelumnya sudah mulai dikerjakan, jadi analisis ulang tidak dijalankan agar kemajuanmu tidak hilang.');

            return;
        }

        try {
            $input = $this->inputBuilder->build($project);
        } catch (AnalysisInputException $exception) {
            $run->fail($exception->getMessage());

            return;
        }

        $version = (string) config('analysis.prompt_version');
        $thinking = config('analysis.thinking_level');
        $thinking = is_string($thinking) && $thinking !== '' ? $thinking : null;

        $run->update([
            'status' => AnalysisStatus::Running,
            'prompt_version' => $version,
            'model' => (string) config('ai.gemini.model'),
            'thinking_level' => $thinking ?? (string) config('ai.gemini.thinking_level'),
        ]);

        $system = $this->prompt($version, 'system');
        $maxRepairs = (int) config('analysis.max_repairs');
        $deadline = (int) config('analysis.repair_deadline_seconds');
        $startedAt = microtime(true);
        $calls = 0;
        $raw = '';
        $validation = AnalysisValidation::invalid(['No attempt was made.']);

        for ($attempt = 0; $attempt <= $maxRepairs; $attempt++) {
            if ($attempt > 0 && microtime(true) - $startedAt > $deadline) {
                break;
            }

            try {
                $response = $this->client->generateStructured(
                    $attempt === 0 ? $system : $system."\n\n".$this->prompt($version, 'repair'),
                    $attempt === 0 ? $input->content : $this->repairContent($input->content, $raw, $validation->errors),
                    AnalysisSchema::json(),
                    $thinking,
                );
            } catch (AiRequestFailedException $exception) {
                if ($exception->retryable) {
                    throw $exception;
                }

                $run->fail($exception->userMessage());

                return;
            }

            $calls++;

            $run->update([
                'input_tokens' => $run->input_tokens + $response->inputTokens,
                'output_tokens' => $run->output_tokens + $response->outputTokens,
                'thinking_tokens' => $run->thinking_tokens + $response->thinkingTokens,
                'latency_ms' => $run->latency_ms + $response->latencyMs,
            ]);

            $raw = $response->text;
            $validation = $this->validator->validate($raw, $input);

            if ($validation->valid) {
                break;
            }
        }

        $repairs = max(0, $calls - 1);

        if (! $validation->valid || $validation->result === null) {
            $run->update(['repair_attempts' => $repairs]);
            $run->fail("Hasil analisis AI tidak lolos validasi setelah {$calls} percobaan. Coba jalankan ulang.", $validation->errors);

            return;
        }

        $this->store($run, $project, $validation->result, $validation->warnings, $repairs);
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  list<string>  $warnings
     */
    private function store(AnalysisRun $run, Project $project, array $result, array $warnings, int $repairs): void
    {
        DB::transaction(function () use ($run, $project, $result, $warnings, $repairs): void {
            if ($project->hasProgressedRequirements()) {
                $run->fail('Persyaratan sudah mulai dikerjakan selama analisis berjalan, jadi hasil baru tidak disimpan.');

                return;
            }

            $project->requirements()->where('origin', '!=', DataOrigin::User->value)->delete();
            $project->deadlines()->where('origin', '!=', DataOrigin::User->value)->delete();

            foreach ($result['requirements'] as $item) {
                $project->requirements()->create([
                    'analysis_run_id' => $run->id,
                    'description' => $item['description'],
                    'kind' => RequirementKind::from($item['kind']),
                    'status' => RequirementStatus::NotStarted,
                    'origin' => $item['evidence_verified'] ? DataOrigin::Document : DataOrigin::AiSuggestion,
                    'document_id' => $item['chunk']['document_id'],
                    'document_chunk_id' => $item['chunk']['id'],
                    'source_section' => $item['chunk']['section'],
                    'source_page' => $item['chunk']['page'],
                    'evidence_quote' => $item['evidence_quote'],
                    'evidence_verified' => $item['evidence_verified'],
                    'confidence' => $item['confidence'],
                ]);
            }

            foreach ($result['deadlines'] as $item) {
                $project->deadlines()->create([
                    'analysis_run_id' => $run->id,
                    'label' => $item['label'],
                    'date_text' => $item['date_text'],
                    'due_date' => $item['due_date'],
                    'is_ambiguous' => $item['is_ambiguous'],
                    'origin' => $item['evidence_verified'] ? DataOrigin::Document : DataOrigin::AiSuggestion,
                    'document_id' => $item['chunk']['document_id'],
                    'document_chunk_id' => $item['chunk']['id'],
                    'source_page' => $item['chunk']['page'],
                    'evidence_quote' => $item['evidence_quote'],
                    'evidence_verified' => $item['evidence_verified'],
                ]);
            }

            $run->update([
                'status' => AnalysisStatus::Succeeded,
                'repair_attempts' => $repairs,
                'suggested_title' => $result['title'],
                'summary' => $result['summary'],
                'uncertainties' => $result['uncertainties'],
                'warnings' => $warnings === [] ? null : $warnings,
                'error_message' => null,
                'validation_errors' => null,
            ]);

            $project->forceFill(['status' => ProjectStatus::Ready])->save();
        });
    }

    /**
     * @param  list<string>  $errors
     */
    private function repairContent(string $content, string $previousAnswer, array $errors): string
    {
        return $content
            ."\n\n<previous_answer>\n".Str::limit($previousAnswer, 12000, '')."\n</previous_answer>"
            ."\n\n<errors>\n".implode("\n", $errors)."\n</errors>";
    }

    private function prompt(string $version, string $name): string
    {
        $path = resource_path("prompts/{$version}/{$name}.md");
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new RuntimeException("Prompt tidak ditemukan: {$version}/{$name}");
        }

        return $content;
    }
}
