<?php

namespace App\Http\Resources;

use App\Models\Requirement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Requirement
 */
class RequirementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'kind' => $this->kind->value,
            'status' => $this->status->value,
            'origin' => $this->origin->value,
            'document_id' => $this->document_id,
            'document_chunk_id' => $this->document_chunk_id,
            'source_page' => $this->source_page,
            'source_section' => $this->source_section,
            'evidence_quote' => $this->evidence_quote,
            'evidence_verified' => $this->evidence_verified,
            'confidence' => $this->confidence,
        ];
    }
}
