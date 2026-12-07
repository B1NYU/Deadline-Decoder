<?php

namespace App\Services\Retrieval;

use App\Enums\DocumentStatus;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Project;

class FulltextRetriever
{
    /**
     * Words that carry no meaning for a search. A short, conservative list;
     * tune it with the results of the evaluation.
     *
     * @var list<string>
     */
    private const STOPWORDS = [
        'yang', 'dan', 'dari', 'untuk', 'dengan', 'pada', 'adalah', 'apa', 'apakah', 'siapa',
        'bagaimana', 'kapan', 'berapa', 'dimana', 'mengapa', 'kenapa', 'saya', 'kamu', 'itu',
        'ini', 'atau', 'dalam', 'akan', 'harus', 'bisa', 'saja', 'ada', 'tidak', 'sudah',
        'belum', 'juga', 'oleh', 'agar', 'sebagai', 'karena', 'para', 'suatu', 'tersebut',
        'kami', 'kita', 'mereka', 'anda',
    ];

    /**
     * Find the chunks of a project's processed documents that best match a question.
     *
     * @return list<RetrievedChunk> best match first; empty when nothing relevant was found
     */
    public function retrieve(Project $project, string $question, ?int $limit = null): array
    {
        $terms = $this->termsOf($question);

        if ($terms === []) {
            return [];
        }

        $search = implode(' ', $terms);
        $limit ??= (int) config('retrieval.limit');

        $chunks = DocumentChunk::query()
            ->whereIn('document_id', Document::query()
                ->where('project_id', $project->id)
                ->where('status', DocumentStatus::Completed->value)
                ->select('id'))
            ->whereRaw('MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE)', [$search])
            ->selectRaw('document_chunks.*, MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE) AS score', [$search])
            ->orderByDesc('score')
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get();

        return array_values($chunks->map(fn (DocumentChunk $chunk): RetrievedChunk => new RetrievedChunk(
            id: $chunk->id,
            documentId: $chunk->document_id,
            page: $chunk->page,
            section: $chunk->section,
            content: $chunk->content,
            score: (float) $chunk->getAttribute('score'),
        ))->all());
    }

    /**
     * The meaningful words of a question: lower case, each once, in order of appearance.
     *
     * @return list<string>
     */
    public function termsOf(string $question): array
    {
        $words = preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower(mb_scrub($question)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $minLength = (int) config('retrieval.min_token_length');
        $terms = [];

        foreach ($words as $word) {
            if (mb_strlen($word) >= $minLength && ! in_array($word, self::STOPWORDS, true)) {
                $terms[$word] = $word;
            }
        }

        return array_slice(array_values($terms), 0, (int) config('retrieval.max_query_terms'));
    }
}
