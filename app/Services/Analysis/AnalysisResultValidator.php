<?php

namespace App\Services\Analysis;

use App\Enums\RequirementKind;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AnalysisResultValidator
{
    private const MAX_ERRORS = 20;

    /**
     * Check the model's answer against the schema, the chunks it was given, and the source text.
     */
    public function validate(string $rawText, AnalysisInput $input): AnalysisValidation
    {
        $data = json_decode($rawText, true);

        if (! is_array($data)) {
            return AnalysisValidation::invalid(['The answer is not a valid JSON object.']);
        }

        $validator = Validator::make($data, $this->rules());

        if ($validator->fails()) {
            return AnalysisValidation::invalid(array_slice(array_values($validator->errors()->all()), 0, self::MAX_ERRORS));
        }

        $errors = [];

        foreach (['requirements', 'deadlines'] as $key) {
            foreach ($data[$key] as $index => $item) {
                if (! isset($input->chunks[(string) $item['chunk_ref']])) {
                    $errors[] = "{$key}.{$index}.chunk_ref does not match any chunk reference in the document.";
                }
            }
        }

        if ($errors !== []) {
            return AnalysisValidation::invalid(array_slice($errors, 0, self::MAX_ERRORS));
        }

        $normalized = array_map(fn (array $chunk): string => $this->normalize($chunk['content']), $input->chunks);
        $warnings = [];
        $requirements = [];
        $deadlines = [];

        foreach ($data['requirements'] as $index => $item) {
            $located = $this->locate((string) $item['evidence_quote'], (string) $item['chunk_ref'], $normalized);

            if ($located === null) {
                $warnings[] = "requirements.{$index}: the quote was not found in the source text, so it is marked unverified.";
            }

            $requirements[] = [
                'description' => trim((string) $item['description']),
                'kind' => (string) $item['kind'],
                'confidence' => (string) $item['confidence'],
                'evidence_quote' => trim((string) $item['evidence_quote']),
                'evidence_verified' => $located !== null,
                'chunk' => $input->chunks[$located ?? (string) $item['chunk_ref']],
            ];
        }

        foreach ($data['deadlines'] as $index => $item) {
            $citedRef = (string) $item['chunk_ref'];
            $located = $this->locate((string) $item['evidence_quote'], $citedRef, $normalized);
            $ref = $located ?? $citedRef;
            $dateText = trim((string) $item['date_text']);
            $isoDate = is_string($item['iso_date']) ? $item['iso_date'] : null;
            $dateInSource = $located !== null && str_contains($normalized[$ref], $this->normalize($dateText));

            if ($isoDate !== null) {
                $confirmed = ! (bool) $item['is_ambiguous']
                    && $dateInSource
                    && str_contains($dateText, substr($isoDate, 0, 4));

                if (! $confirmed) {
                    $warnings[] = "deadlines.{$index}: the date could not be confirmed from the source text, so no date is stored.";
                    $isoDate = null;
                }
            }

            $deadlines[] = [
                'label' => trim((string) $item['label']),
                'date_text' => $dateText,
                'due_date' => $isoDate,
                'is_ambiguous' => $isoDate === null,
                'evidence_quote' => trim((string) $item['evidence_quote']),
                'evidence_verified' => $located !== null,
                'chunk' => $input->chunks[$ref],
            ];
        }

        return AnalysisValidation::valid([
            'title' => trim((string) $data['title']),
            'summary' => trim((string) $data['summary']),
            'requirements' => $requirements,
            'deadlines' => $deadlines,
            'uncertainties' => array_values(array_map(fn (mixed $text): string => trim((string) $text), $data['uncertainties'])),
        ], $warnings);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['required', 'string', 'max:2000'],
            'requirements' => ['present', 'array', 'max:60'],
            'requirements.*.description' => ['required', 'string', 'min:3', 'max:1000'],
            'requirements.*.kind' => ['required', Rule::enum(RequirementKind::class)],
            'requirements.*.chunk_ref' => ['required', 'string'],
            'requirements.*.evidence_quote' => ['required', 'string', 'min:3', 'max:600'],
            'requirements.*.confidence' => ['required', Rule::in(['high', 'medium', 'low'])],
            'deadlines' => ['present', 'array', 'max:30'],
            'deadlines.*.label' => ['required', 'string', 'max:255'],
            'deadlines.*.date_text' => ['required', 'string', 'max:255'],
            'deadlines.*.iso_date' => ['present', 'nullable', 'date_format:Y-m-d'],
            'deadlines.*.is_ambiguous' => ['required', 'boolean'],
            'deadlines.*.chunk_ref' => ['required', 'string'],
            'deadlines.*.evidence_quote' => ['required', 'string', 'min:3', 'max:600'],
            'uncertainties' => ['present', 'array', 'max:30'],
            'uncertainties.*' => ['string', 'max:500'],
        ];
    }

    /**
     * Find the chunk that really contains the quote, preferring the one the model cited.
     *
     * @param  array<string, string>  $normalized  normalised chunk text by reference
     */
    private function locate(string $quote, string $preferredRef, array $normalized): ?string
    {
        $needle = $this->normalize($quote);

        if ($needle === '') {
            return null;
        }

        if (str_contains($normalized[$preferredRef], $needle)) {
            return $preferredRef;
        }

        foreach ($normalized as $ref => $text) {
            if ($ref !== $preferredRef && str_contains($text, $needle)) {
                return (string) $ref;
            }
        }

        return null;
    }

    private function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }
}
