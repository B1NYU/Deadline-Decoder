<?php

namespace App\Http\Resources;

use App\Models\AnalysisRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AnalysisRun
 */
class AnalysisRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'error_message' => $this->error_message,
            'suggested_title' => $this->suggested_title,
            'summary' => $this->summary,
            'uncertainties' => $this->uncertainties ?? [],
            'warnings_count' => count($this->warnings ?? []),
            'model' => $this->model,
            'prompt_version' => $this->prompt_version,
            'input_tokens' => $this->input_tokens,
            'output_tokens' => $this->output_tokens,
            'thinking_tokens' => $this->thinking_tokens,
            'latency_ms' => $this->latency_ms,
            'repair_attempts' => $this->repair_attempts,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
