<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Retrieval\FulltextRetriever;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class RetrievalProbeCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'retrieval:probe
        {project : ID proyek}
        {question : Pertanyaan tentang dokumen proyek}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Show which chunks of a project the retriever finds for a question (no AI call)';

    /**
     * Execute the console command.
     */
    public function handle(FulltextRetriever $retriever): int
    {
        $projectId = $this->argument('project');
        $question = $this->argument('question');
        $project = is_string($projectId) && ctype_digit($projectId) ? Project::query()->find((int) $projectId) : null;

        if ($project === null || ! is_string($question)) {
            $this->error('Proyek tidak ditemukan atau pertanyaan kosong.');

            return self::FAILURE;
        }

        $terms = $retriever->termsOf($question);
        $this->line('Kata yang dicari: '.($terms === [] ? '(tidak ada)' : implode(', ', $terms)));

        $results = $retriever->retrieve($project, $question);

        if ($results === []) {
            $this->warn('Tidak ada potongan yang relevan. Pada fitur tanya-jawab, ini berarti jawabannya "tidak ditemukan di dokumen".');

            return self::SUCCESS;
        }

        foreach ($results as $rank => $chunk) {
            $this->newLine();
            $this->info(sprintf('#%d  chunk %d  halaman %s  skor %.3f', $rank + 1, $chunk->id, $chunk->page ?? '-', $chunk->score));
            $this->line(($chunk->section ?? '(tanpa bagian)').' | '.Str::limit((string) preg_replace('/\s+/u', ' ', $chunk->content), 200));
        }

        return self::SUCCESS;
    }
}
