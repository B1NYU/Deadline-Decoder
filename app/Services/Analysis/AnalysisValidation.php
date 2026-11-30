<?php

namespace App\Services\Analysis;

final readonly class AnalysisValidation
{
    /**
     * @param  list<string>  $errors  why the answer was rejected
     * @param  list<string>  $warnings  things that were stored with a lower trust level
     * @param  array<string, mixed>|null  $result  the normalised answer, only when valid
     */
    private function __construct(
        public bool $valid,
        public array $errors,
        public array $warnings,
        public ?array $result,
    ) {}

    /**
     * @param  list<string>  $errors
     */
    public static function invalid(array $errors): self
    {
        return new self(false, $errors, [], null);
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  list<string>  $warnings
     */
    public static function valid(array $result, array $warnings): self
    {
        return new self(true, [], $warnings, $result);
    }
}
