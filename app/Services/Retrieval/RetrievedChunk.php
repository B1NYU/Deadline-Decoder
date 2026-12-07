<?php

namespace App\Services\Retrieval;

final readonly class RetrievedChunk
{
    public function __construct(
        public int $id,
        public int $documentId,
        public ?int $page,
        public ?string $section,
        public string $content,
        public float $score,
    ) {}
}
