<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use Database\Factories\AgentRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $project_id
 * @property AnalysisStatus $status
 * @property string $prompt_version
 * @property string|null $model
 * @property int $steps_used
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $thinking_tokens
 * @property int $latency_ms
 * @property list<array{step: int, tool: string, input: string, status: string, error: string|null}>|null $steps
 * @property string|null $error_message
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'status', 'prompt_version', 'model', 'steps_used', 'input_tokens', 'output_tokens',
    'thinking_tokens', 'latency_ms', 'steps', 'error_message',
])]
class AgentRun extends Model
{
    /** @use HasFactory<AgentRunFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AnalysisStatus::class,
            'steps' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [AnalysisStatus::Succeeded, AnalysisStatus::Failed], true);
    }

    public function fail(string $message): void
    {
        $this->update(['status' => AnalysisStatus::Failed, 'error_message' => Str::limit($message, 500, '')]);
    }
}
