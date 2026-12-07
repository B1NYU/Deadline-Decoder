<?php

namespace App\Services\Retrieval;

use App\Models\Project;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiRequestFailedException;
use App\Services\Ai\AiResponse;
use RuntimeException;

class AskDocumentService
{
    public function __construct(private AiClient $client, private FulltextRetriever $retriever) {}

    /**
     * Answer a question from the project's documents, or say that the answer is not there.
     *
     * @throws AiRequestFailedException
     */
    public function ask(Project $project, string $question): AskResult
    {
        $chunks = $this->retriever->retrieve($project, $question);

        if ($chunks === []) {
            return new AskResult(AskResult::NOT_FOUND, 'Tidak ada bagian dokumen yang cocok dengan pertanyaan ini.');
        }

        $byRef = [];
        $lines = ['<document>'];

        foreach ($chunks as $index => $chunk) {
            $ref = 'c'.($index + 1);
            $byRef[$ref] = $chunk;
            $lines[] = "<chunk ref=\"{$ref}\"".($chunk->page !== null ? " page=\"{$chunk->page}\"" : '').'>';
            $lines[] = $this->neutralize($chunk->content);
            $lines[] = '</chunk>';
        }

        $lines[] = '</document>';
        $content = implode("\n", $lines)."\n\n<question>".$this->neutralize($question).'</question>';

        $response = $this->client->generateStructured($this->prompt(), $content, $this->schema());
        $data = json_decode($response->text, true);
        $count = count($chunks);

        if (! is_array($data) || ! is_bool($data['found'] ?? null) || ! is_string($data['answer'] ?? null) || ! is_array($data['citations'] ?? null)) {
            return $this->result(AskResult::INVALID, 'Jawaban AI tidak valid. Coba ajukan ulang pertanyaannya.', $response, $count);
        }

        if (! $data['found']) {
            return $this->result(AskResult::NOT_FOUND, 'Dokumen tidak memuat jawaban untuk pertanyaan ini.', $response, $count);
        }

        $citations = $this->verifiedCitations($data['citations'], $byRef);

        if ($citations === [] || trim($data['answer']) === '') {
            return $this->result(AskResult::UNVERIFIED, 'Jawaban AI tidak dapat diverifikasi dari teks dokumen, jadi tidak ditampilkan.', $response, $count);
        }

        return $this->result(AskResult::FOUND, 'Jawaban ditemukan di dokumen.', $response, $count, trim($data['answer']), $citations);
    }

    /**
     * @param  array<int, mixed>  $items
     * @param  array<string, RetrievedChunk>  $byRef
     * @return list<array{quote: string, page: int|null, section: string|null, chunk_id: int, document_id: int}>
     */
    private function verifiedCitations(array $items, array $byRef): array
    {
        $verified = [];

        foreach ($items as $item) {
            $ref = is_array($item) ? ($item['chunk_ref'] ?? null) : null;
            $quote = is_array($item) ? ($item['quote'] ?? null) : null;

            if (! is_string($ref) || ! isset($byRef[$ref]) || ! is_string($quote) || trim($quote) === '' || mb_strlen($quote) > 600) {
                continue;
            }

            $chunk = $byRef[$ref];

            if (! str_contains($this->normalize($chunk->content), $this->normalize($quote))) {
                continue;
            }

            $verified[$chunk->id.'|'.$this->normalize($quote)] = [
                'quote' => trim($quote),
                'page' => $chunk->page,
                'section' => $chunk->section,
                'chunk_id' => $chunk->id,
                'document_id' => $chunk->documentId,
            ];
        }

        return array_values($verified);
    }

    /**
     * @param  list<array{quote: string, page: int|null, section: string|null, chunk_id: int, document_id: int}>  $citations
     */
    private function result(string $status, string $message, AiResponse $response, int $retrieved, ?string $answer = null, array $citations = []): AskResult
    {
        return new AskResult(
            status: $status,
            message: $message,
            answer: $answer,
            citations: $citations,
            retrieved: $retrieved,
            inputTokens: $response->inputTokens,
            outputTokens: $response->outputTokens,
            thinkingTokens: $response->thinkingTokens,
            latencyMs: $response->latencyMs,
        );
    }

    private function neutralize(string $text): string
    {
        return (string) preg_replace('/<(\/?)(chunk|document|question)\b/i', '‹$1$2', $text);
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }

    private function prompt(): string
    {
        $path = resource_path('prompts/'.config('retrieval.ask_prompt_version').'/system.md');
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new RuntimeException("Prompt tidak ditemukan: {$path}");
        }

        return $content;
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'found' => ['type' => 'boolean', 'description' => 'True hanya jika potongan dokumen memuat jawabannya.'],
                'answer' => ['type' => 'string', 'description' => 'Jawaban singkat, atau kalimat bahwa dokumen tidak memuatnya.'],
                'citations' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'chunk_ref' => ['type' => 'string', 'description' => 'Nilai ref dari chunk sumber, misalnya c1.'],
                            'quote' => ['type' => 'string', 'description' => 'Kutipan persis dari chunk itu.'],
                        ],
                        'required' => ['chunk_ref', 'quote'],
                    ],
                ],
            ],
            'required' => ['found', 'answer', 'citations'],
        ];
    }
}
