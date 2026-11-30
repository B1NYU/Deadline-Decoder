<?php

namespace App\Services\Analysis;

use App\Enums\DocumentStatus;
use App\Models\Project;

class AnalysisInputBuilder
{
    /**
     * Turn the processed documents of a project into one prompt with short chunk references.
     *
     * @throws AnalysisInputException
     */
    public function build(Project $project): AnalysisInput
    {
        $documents = $project->documents()
            ->where('status', DocumentStatus::Completed->value)
            ->with(['chunks' => fn ($query) => $query->orderBy('chunk_index')])
            ->orderBy('id')
            ->get();

        $blocks = [];
        $chunks = [];
        $total = 0;

        foreach ($documents as $document) {
            $lines = ['<document title="'.$this->attribute($document->title).'">'];

            foreach ($document->chunks as $chunk) {
                $ref = 'c'.(count($chunks) + 1);
                $total += mb_strlen($chunk->content);

                $attributes = " ref=\"{$ref}\"";

                if ($chunk->page !== null) {
                    $attributes .= " page=\"{$chunk->page}\"";
                }

                if ($chunk->section !== null) {
                    $attributes .= ' section="'.$this->attribute($chunk->section).'"';
                }

                $lines[] = "<chunk{$attributes}>";
                $lines[] = $this->neutralizeTags($chunk->content);
                $lines[] = '</chunk>';

                $chunks[$ref] = [
                    'id' => $chunk->id,
                    'document_id' => $document->id,
                    'page' => $chunk->page,
                    'section' => $chunk->section,
                    'content' => $chunk->content,
                ];
            }

            $lines[] = '</document>';
            $blocks[] = implode("\n", $lines);
        }

        if ($chunks === []) {
            throw new AnalysisInputException('Belum ada dokumen yang selesai diproses untuk dianalisis.');
        }

        $limit = (int) config('analysis.max_input_chars');

        if ($total > $limit) {
            throw new AnalysisInputException('Total teks dokumen melebihi batas analisis ('.number_format($limit, 0, ',', '.').' karakter). Hapus dokumen yang tidak perlu.');
        }

        return new AnalysisInput(implode("\n\n", $blocks), $chunks);
    }

    private function attribute(string $value): string
    {
        return trim(str_replace(['"', '<', '>', "\n", "\r"], ' ', $value));
    }

    /**
     * Stop document text from forging the tags that separate data from instructions.
     */
    private function neutralizeTags(string $text): string
    {
        return (string) preg_replace('/<(\/?)(chunk|document)\b/i', '‹$1$2', $text);
    }
}
