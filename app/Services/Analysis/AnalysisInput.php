<?php

namespace App\Services\Analysis;

final readonly class AnalysisInput
{
    /**
     * @param  array<string, array{id: int, document_id: int, page: int|null, section: string|null, content: string}>  $chunks  keyed by the reference the model sees
     */
    public function __construct(
        public string $content,
        public array $chunks,
    ) {}
}
