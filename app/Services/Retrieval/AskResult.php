<?php

namespace App\Services\Retrieval;

final readonly class AskResult
{
    public const FOUND = 'found';

    public const NOT_FOUND = 'not_found';

    public const UNVERIFIED = 'unverified';

    public const INVALID = 'invalid';

    /**
     * @param  list<array{quote: string, page: int|null, section: string|null, chunk_id: int, document_id: int}>  $citations
     */
    public function __construct(
        public string $status,
        public string $message,
        public ?string $answer = null,
        public array $citations = [],
        public int $retrieved = 0,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $thinkingTokens = 0,
        public int $latencyMs = 0,
    ) {}
}
