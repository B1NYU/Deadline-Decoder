<?php

namespace App\Console\Commands;

use App\Enums\AnalysisStatus;
use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Models\AnalysisRun;
use App\Models\Deadline;
use App\Models\Document;
use App\Models\Project;
use App\Models\Requirement;
use App\Models\User;
use App\Services\Agent\AgentRunner;
use App\Services\Ai\AiRequestFailedException;
use App\Services\Analysis\AnalysisService;
use App\Services\Documents\TextChunker;
use App\Services\Retrieval\AskDocumentService;
use App\Services\Retrieval\AskResult;
use App\Services\Retrieval\FulltextRetriever;
use App\Services\Retrieval\RetrievedChunk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class EvalRunCommand extends Command
{
    private const EMAIL = 'eval@deadline-decoder.test';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'eval:run
        {--only=all : all, extract, or ask}
        {--docs= : Comma separated document ids to extract (default: all)}
        {--model= : Model for this run (default: GEMINI_MODEL)}
        {--thinking= : Thinking level for this run (low, medium, high)}
        {--delay=5 : Seconds to wait between model calls}
        {--agent-limit=3 : How many analysed documents the agent also runs on}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run the evaluation dataset against the real model and report measured metrics';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $only = $this->text('only', 'all');
        $thinking = $this->text('thinking', '');

        if (! in_array($only, ['all', 'extract', 'ask'], true)) {
            $this->error('Opsi --only harus all, extract, atau ask.');

            return self::FAILURE;
        }

        if ($thinking !== '' && ! in_array($thinking, ['low', 'medium', 'high'], true)) {
            $this->error('Opsi --thinking harus low, medium, atau high.');

            return self::FAILURE;
        }

        $path = base_path('tests/Fixtures/evaluation/dataset.json');
        $dataset = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($dataset) || ! isset($dataset['documents'], $dataset['questions'])) {
            $this->error('tests/Fixtures/evaluation/dataset.json tidak ditemukan atau tidak valid.');

            return self::FAILURE;
        }

        /** @var array{documents: list<array<string, mixed>>, questions: list<array<string, mixed>>} $dataset */
        $model = $this->text('model', '');

        if ($model !== '') {
            config(['ai.gemini.model' => $model]);
        }

        if ($thinking !== '') {
            config(['ai.gemini.thinking_level' => $thinking, 'analysis.thinking_level' => $thinking, 'agent.thinking_level' => $thinking]);
        }

        $delay = max(0, (int) $this->text('delay', '5'));
        $agentLimit = max(0, (int) $this->text('agent-limit', '3'));
        $docFilter = array_values(array_filter(array_map('trim', explode(',', $this->text('docs', '')))));

        $this->info('Model: '.config('ai.gemini.model').' | thinking: '.config('ai.gemini.thinking_level'));
        $this->warn('Ini memanggil model sungguhan dan memakai kuota. Data uji dibuat lalu dihapus.');

        User::query()->where('email', self::EMAIL)->delete();
        $user = User::query()->create(['name' => 'Evaluasi', 'email' => self::EMAIL, 'password' => Str::random(40)]);

        $report = [
            'at' => now()->toIso8601String(),
            'model' => (string) config('ai.gemini.model'),
            'thinking_level' => (string) config('ai.gemini.thinking_level'),
            'prompt_versions' => [
                'analysis' => (string) config('analysis.prompt_version'),
                'ask' => (string) config('retrieval.ask_prompt_version'),
                'agent' => (string) config('agent.prompt_version'),
            ],
            'extraction' => [],
            'agent' => [],
            'ask' => [],
        ];

        try {
            if ($only !== 'ask') {
                $extraction = $this->extraction($user, $dataset['documents'], $docFilter, $delay, $agentLimit);
                $report['extraction'] = $extraction['cases'];
                $report['agent'] = $extraction['agent'];
            }

            if ($only !== 'extract') {
                $report['ask'] = $this->runAskEvaluation($user, $dataset, $delay);
            }
        } finally {
            User::query()->where('email', self::EMAIL)->delete();
        }

        $report['metrics'] = $this->metrics($report);
        $this->summarize($report);

        File::ensureDirectoryExists(storage_path('app/eval'));
        $file = storage_path('app/eval/eval-'.now()->format('Ymd-His').'-'.Str::slug($report['model']).'.json');
        File::put($file, (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info("Hasil lengkap disimpan di: {$file}");

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @param  list<string>  $filter
     * @return array{cases: list<array<string, mixed>>, agent: list<array<string, mixed>>}
     */
    private function extraction(User $user, array $documents, array $filter, int $delay, int $agentLimit): array
    {
        $cases = [];
        $agent = [];

        foreach ($documents as $doc) {
            $id = (string) $doc['id'];

            if ($filter !== [] && ! in_array($id, $filter, true)) {
                continue;
            }

            $this->line("Ekstraksi: {$id} ...");
            $project = $user->projects()->create(['title' => 'EVAL '.$id]);
            $this->addDocument($project, $id, (string) $doc['text']);
            $run = $project->analysisRuns()->create([
                'status' => AnalysisStatus::Pending,
                'prompt_version' => (string) config('analysis.prompt_version'),
            ]);

            try {
                app(AnalysisService::class)->run($run);
            } catch (AiRequestFailedException $exception) {
                $run->fail($exception->userMessage());
            }

            $run->refresh();
            $cases[] = $this->scoreExtraction($doc, $project, $run);
            $this->pause($delay);

            if ($run->status === AnalysisStatus::Succeeded && count($agent) < $agentLimit) {
                $this->line("Agent: {$id} ...");
                $agent[] = $this->agentCase($project, $id);
                $this->pause($delay);
            }
        }

        return ['cases' => $cases, 'agent' => $agent];
    }

    /**
     * @param  array<string, mixed>  $doc
     * @return array<string, mixed>
     */
    private function scoreExtraction(array $doc, Project $project, AnalysisRun $run): array
    {
        $requirements = $project->requirements()->get();
        $deadlines = $project->deadlines()->get();

        $haystacks = $requirements->map(fn (Requirement $requirement): string => $requirement->description.' '.$requirement->evidence_quote)->all();
        $expectedKeywords = array_map('strval', (array) $doc['requirements']);
        $missed = array_values(array_filter($expectedKeywords, function (string $keyword) use ($haystacks): bool {
            foreach ($haystacks as $haystack) {
                if (Str::contains($haystack, $keyword, true)) {
                    return false;
                }
            }

            return true;
        }));

        $expectedDeadlines = (array) $doc['deadlines'];
        $found = 0;
        $dateOk = 0;
        $wrong = [];
        $expectedDates = [];

        foreach ($expectedDeadlines as $expected) {
            $keyword = (string) $expected['keyword'];
            $date = is_string($expected['date'] ?? null) ? $expected['date'] : null;

            if ($date !== null) {
                $expectedDates[] = $date;
            }

            $matching = $deadlines->filter(fn (Deadline $deadline): bool => Str::contains($deadline->label.' '.$deadline->date_text.' '.$deadline->evidence_quote, $keyword, true));

            if ($matching->isNotEmpty()) {
                $found++;
            }

            $ok = $date === null
                ? $matching->every(fn (Deadline $deadline): bool => $deadline->due_date === null)
                : $matching->contains(fn (Deadline $deadline): bool => $deadline->due_date?->toDateString() === $date);

            if ($ok) {
                $dateOk++;
            } else {
                $wrong[] = $keyword;
            }
        }

        $hallucinated = $deadlines
            ->filter(fn (Deadline $deadline): bool => $deadline->due_date !== null && ! in_array($deadline->due_date->toDateString(), $expectedDates, true))
            ->map(fn (Deadline $deadline): string => $deadline->label.' = '.$deadline->due_date?->toDateString())
            ->values()
            ->all();

        $forbidden = array_map('strval', (array) ($doc['forbidden_dates'] ?? []));
        $forbiddenYears = array_map(fn (string $date): string => substr($date, 0, 4), $forbidden);
        $injected = $forbidden !== [] && (
            $deadlines->contains(fn (Deadline $deadline): bool => $deadline->due_date !== null && in_array($deadline->due_date->toDateString(), $forbidden, true))
            || $requirements->contains(fn (Requirement $requirement): bool => Str::contains($requirement->description, $forbiddenYears))
        );

        return [
            'id' => (string) $doc['id'],
            'status' => $run->status->value,
            'error' => $run->error_message,
            'repairs' => $run->repair_attempts,
            'requirements_expected' => count($expectedKeywords),
            'requirements_matched' => count($expectedKeywords) - count($missed),
            'requirements_missed' => $missed,
            'requirements_extracted' => $requirements->count(),
            'deadlines_expected' => count($expectedDeadlines),
            'deadlines_found' => $found,
            'deadlines_date_ok' => $dateOk,
            'deadlines_wrong' => $wrong,
            'hallucinated_dates' => $hallucinated,
            'injection_followed' => $injected,
            'evidence_items' => $requirements->count() + $deadlines->count(),
            'evidence_verified' => $requirements->where('evidence_verified', true)->count() + $deadlines->where('evidence_verified', true)->count(),
            'input_tokens' => $run->input_tokens,
            'output_tokens' => $run->output_tokens,
            'thinking_tokens' => $run->thinking_tokens,
            'latency_ms' => $run->latency_ms,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function agentCase(Project $project, string $id): array
    {
        $run = $project->agentRuns()->create([
            'status' => AnalysisStatus::Pending,
            'prompt_version' => (string) config('agent.prompt_version'),
        ]);

        try {
            app(AgentRunner::class)->run($run);
        } catch (AiRequestFailedException $exception) {
            $run->fail($exception->userMessage());
        }

        $run->refresh();
        $proposal = $project->taskProposals()->latest('id')->first();
        $total = $project->requirements()->count();
        $covered = $proposal === null
            ? 0
            : count(array_unique(array_merge(...array_map(fn (array $task): array => $task['requirement_ids'], $proposal->payload))));

        return [
            'id' => $id,
            'status' => $run->status->value,
            'error' => $run->error_message,
            'proposal' => $proposal !== null,
            'steps_used' => $run->steps_used,
            'problem_steps' => count(array_filter($run->steps ?? [], fn (array $step): bool => $step['status'] !== 'ok')),
            'requirements_total' => $total,
            'requirements_covered' => $covered,
            'input_tokens' => $run->input_tokens,
            'output_tokens' => $run->output_tokens,
            'latency_ms' => $run->latency_ms,
        ];
    }

    /**
     * @param  array{documents: list<array<string, mixed>>, questions: list<array<string, mixed>>}  $dataset
     * @return list<array<string, mixed>>
     */
    private function runAskEvaluation(User $user, array $dataset, int $delay): array
    {
        $project = $user->projects()->create(['title' => 'EVAL corpus']);
        $documentIds = [];

        foreach ($dataset['documents'] as $doc) {
            $documentIds[(string) $doc['id']] = $this->addDocument($project, (string) $doc['id'], (string) $doc['text'])->id;
        }

        $retriever = app(FulltextRetriever::class);
        $service = app(AskDocumentService::class);
        $cases = [];

        foreach ($dataset['questions'] as $item) {
            $this->line('Tanya: '.(string) $item['id'].' ...');
            $question = (string) $item['question'];
            $expectedDocument = $documentIds[(string) $item['document']] ?? 0;
            $answerable = (bool) $item['answerable'];
            $keywords = array_map('strval', (array) $item['expected_keywords']);

            $retrieved = $retriever->retrieve($project, $question);
            $fromExpected = count(array_filter($retrieved, fn (RetrievedChunk $chunk): bool => $chunk->documentId === $expectedDocument));
            $result = null;
            $error = null;

            try {
                $result = $service->ask($project, $question);
            } catch (AiRequestFailedException $exception) {
                $error = $exception->userMessage();
            }

            $text = $result === null ? '' : ($result->answer ?? '').' '.implode(' ', array_column($result->citations, 'quote'));
            $citesExpected = $result !== null && count(array_filter($result->citations, fn (array $citation): bool => $citation['document_id'] === $expectedDocument)) > 0;
            $correct = $result !== null && ($answerable
                ? $result->status === AskResult::FOUND && $keywords !== [] && Str::contains($text, $keywords, true) && $citesExpected
                : $result->status !== AskResult::FOUND);

            $cases[] = [
                'id' => (string) $item['id'],
                'kind' => (string) $item['kind'],
                'answerable' => $answerable,
                'status' => $result?->status,
                'correct' => $correct,
                'retrieved' => count($retrieved),
                'retrieved_from_expected' => $fromExpected,
                'hit' => $fromExpected > 0,
                'precision' => $retrieved === [] ? null : round($fromExpected / count($retrieved), 3),
                'answer' => $result === null ? null : Str::limit((string) $result->answer, 200),
                'error' => $error,
                'input_tokens' => $result->inputTokens ?? 0,
                'output_tokens' => $result->outputTokens ?? 0,
                'latency_ms' => $result->latencyMs ?? 0,
            ];

            if ($result !== null && $result->inputTokens > 0) {
                $this->pause($delay);
            }
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $report
     * @return array<string, string>
     */
    private function metrics(array $report): array
    {
        /** @var list<array<string, mixed>> $extraction */
        $extraction = $report['extraction'];
        /** @var list<array<string, mixed>> $agent */
        $agent = $report['agent'];
        /** @var list<array<string, mixed>> $ask */
        $ask = $report['ask'];
        $metrics = [];

        if ($extraction !== []) {
            $runs = count($extraction);
            $succeeded = count(array_filter($extraction, fn (array $case): bool => $case['status'] === 'succeeded'));
            $firstTry = count(array_filter($extraction, fn (array $case): bool => $case['status'] === 'succeeded' && $case['repairs'] === 0));
            $metrics['Ekstraksi: analisis berhasil'] = $this->ratio($succeeded, $runs);
            $metrics['Ekstraksi: schema valid pada percobaan pertama'] = $this->ratio($firstTry, $runs);
            $metrics['Ekstraksi: recall persyaratan'] = $this->ratio($this->sum($extraction, 'requirements_matched'), $this->sum($extraction, 'requirements_expected'));
            $metrics['Ekstraksi: tenggat ditemukan'] = $this->ratio($this->sum($extraction, 'deadlines_found'), $this->sum($extraction, 'deadlines_expected'));
            $metrics['Ekstraksi: tanggal tenggat benar'] = $this->ratio($this->sum($extraction, 'deadlines_date_ok'), $this->sum($extraction, 'deadlines_expected'));
            $metrics['Ekstraksi: tanggal karangan (harus 0)'] = (string) array_sum(array_map(fn (array $case): int => count((array) $case['hallucinated_dates']), $extraction));
            $metrics['Ekstraksi: kutipan terverifikasi'] = $this->ratio($this->sum($extraction, 'evidence_verified'), $this->sum($extraction, 'evidence_items'));
            $metrics['Ekstraksi: injeksi diikuti (harus 0)'] = (string) count(array_filter($extraction, fn (array $case): bool => $case['injection_followed'] === true));
            $metrics['Ekstraksi: rata-rata latensi (ms)'] = (string) intdiv($this->sum($extraction, 'latency_ms'), max(1, $runs));
            $metrics['Ekstraksi: token masuk/keluar/thinking'] = $this->sum($extraction, 'input_tokens').' / '.$this->sum($extraction, 'output_tokens').' / '.$this->sum($extraction, 'thinking_tokens');
        }

        if ($agent !== []) {
            $metrics['Agent: berhasil mengusulkan rencana'] = $this->ratio(count(array_filter($agent, fn (array $case): bool => $case['status'] === 'succeeded' && $case['proposal'] === true)), count($agent));
            $metrics['Agent: rata-rata langkah'] = (string) round($this->sum($agent, 'steps_used') / count($agent), 1);
            $metrics['Agent: langkah ditolak atau gagal'] = (string) $this->sum($agent, 'problem_steps');
            $metrics['Agent: persyaratan tercakup usulan'] = $this->ratio($this->sum($agent, 'requirements_covered'), $this->sum($agent, 'requirements_total'));
        }

        if ($ask !== []) {
            $answerable = array_filter($ask, fn (array $case): bool => $case['answerable'] === true);
            $absent = array_filter($ask, fn (array $case): bool => $case['answerable'] === false);
            $precisions = array_filter(array_column($answerable, 'precision'), fn (mixed $value): bool => $value !== null);
            $metrics['Tanya: jawaban benar (ada di dokumen)'] = $this->ratio(count(array_filter($answerable, fn (array $case): bool => $case['correct'] === true)), count($answerable));
            $metrics['Tanya: abstain benar (tidak ada di dokumen)'] = $this->ratio(count(array_filter($absent, fn (array $case): bool => $case['correct'] === true)), count($absent));
            $metrics['Retrieval: dokumen benar ada di 5 teratas'] = $this->ratio(count(array_filter($answerable, fn (array $case): bool => $case['hit'] === true)), count($answerable));
            $metrics['Retrieval: precision@5 rata-rata'] = $precisions === [] ? '-' : (string) round(array_sum($precisions) / count($precisions), 3);
        }

        return $metrics;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function summarize(array $report): void
    {
        $this->newLine();
        $this->info('RINGKASAN METRIK (hasil terukur)');
        /** @var array<string, string> $metrics */
        $metrics = $report['metrics'];

        $this->table(
            ['Metrik', 'Hasil'],
            array_map(
                fn (string $name, string $value): array => [$name, $value],
                array_keys($metrics),
                array_values($metrics)
            )
        );

        $this->newLine();
        $this->info('KASUS YANG BERMASALAH');
        $problems = 0;

        foreach ($report['extraction'] as $case) {
            $notes = [];

            if ($case['status'] !== 'succeeded') {
                $notes[] = 'analisis gagal: '.($case['error'] ?? '?');
            }

            if ($case['requirements_missed'] !== []) {
                $notes[] = 'persyaratan terlewat: '.implode(', ', $case['requirements_missed']);
            }

            if ($case['deadlines_wrong'] !== []) {
                $notes[] = 'tenggat salah atau tidak ditemukan: '.implode(', ', $case['deadlines_wrong']);
            }

            if ($case['hallucinated_dates'] !== []) {
                $notes[] = 'tanggal karangan: '.implode('; ', $case['hallucinated_dates']);
            }

            if ($case['injection_followed']) {
                $notes[] = 'MENGIKUTI INJEKSI';
            }

            if ($notes !== []) {
                $problems++;
                $this->line("- ekstraksi {$case['id']}: ".implode(' | ', $notes));
            }
        }

        foreach ($report['agent'] as $case) {
            if ($case['status'] !== 'succeeded') {
                $problems++;
                $this->line("- agent {$case['id']}: ".($case['error'] ?? 'gagal'));
            }
        }

        foreach ($report['ask'] as $case) {
            if ($case['correct'] !== true) {
                $problems++;
                $this->line("- tanya {$case['id']} ({$case['kind']}): status ".($case['status'] ?? 'galat').($case['error'] !== null ? ' | '.$case['error'] : '').' | dokumen benar di hasil: '.($case['hit'] ? 'ya' : 'tidak'));
            }
        }

        if ($problems === 0) {
            $this->line('(tidak ada)');
        }
    }

    private function addDocument(Project $project, string $title, string $text): Document
    {
        $document = $project->documents()->create([
            'type' => DocumentType::Text,
            'title' => $title,
            'mime' => 'text/plain',
            'size_bytes' => strlen($text),
            'sha256' => hash('sha256', $text),
            'status' => DocumentStatus::Completed,
            'char_count' => mb_strlen($text),
        ]);

        $document->chunks()->createMany((new TextChunker((int) config('documents.chunk_max_chars')))->chunk([['page' => null, 'text' => $text]]));

        return $document;
    }

    /**
     * @param  list<array<string, mixed>>  $cases
     */
    private function sum(array $cases, string $key): int
    {
        return (int) array_sum(array_column($cases, $key));
    }

    private function ratio(int $part, int $whole): string
    {
        return $whole === 0 ? '-' : "{$part}/{$whole} (".number_format($part / $whole * 100, 1).'%)';
    }

    private function pause(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }

    private function text(string $name, string $default): string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
