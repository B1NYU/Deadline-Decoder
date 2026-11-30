<?php

namespace App\Http\Resources;

use App\Models\Deadline;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Deadline
 */
class DeadlineResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'date_text' => $this->date_text,
            'due_date' => $this->due_date?->toDateString(),
            'is_ambiguous' => $this->is_ambiguous,
            'origin' => $this->origin->value,
            'document_id' => $this->document_id,
            'document_chunk_id' => $this->document_chunk_id,
            'source_page' => $this->source_page,
            'evidence_quote' => $this->evidence_quote,
            'evidence_verified' => $this->evidence_verified,
        ];
    }
}
