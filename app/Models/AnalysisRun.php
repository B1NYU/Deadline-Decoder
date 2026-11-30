<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\ProjectStatus;
use Database\Factories\AnalysisRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $project_id
 * @property AnalysisStatus $status
 * @property string $prompt_version
 * @property string|null $model
 * @property string|null $thinking_level
 * @property int $input_tokens
 * @property int $output_tokens
 * @property int $thinking_tokens
 * @property int $latency_ms
 * @property int $repair_attempts
 * @property string|null $suggested_title
 * @property string|null $summary
 * @property list<string>|null $uncertainties
 * @property list<string>|null $warnings
 * @property string|null $error_message
 * @property list<string>|null $validation_errors
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'status', 'prompt_version', 'model', 'thinking_level', 'input_tokens', 'output_tokens',
    'thinking_tokens', 'latency_ms', 'repair_attempts', 'suggested_title', 'summary',
    'uncertainties', 'warnings', 'error_message', 'validation_errors',
])]
class AnalysisRun extends Model
{
    /** @use HasFactory<AnalysisRunFactory> */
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
            'uncertainties' => 'array',
            'warnings' => 'array',
            'validation_errors' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return HasMany<Requirement, $this>
     */
    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [AnalysisStatus::Succeeded, AnalysisStatus::Failed], true);
    }

    /**
     * Mark the run as failed. The project goes back to "ready" when an earlier run
     * succeeded, because its results are still there.
     *
     * @param  list<string>  $errors
     */
    public function fail(string $message, array $errors = []): void
    {
        $this->update([
            'status' => AnalysisStatus::Failed,
            'error_message' => Str::limit($message, 500, ''),
            'validation_errors' => $errors === [] ? null : $errors,
        ]);

        $project = $this->project;
        $hasEarlierResult = $project->analysisRuns()->where('status', AnalysisStatus::Succeeded->value)->exists();

        $project->forceFill(['status' => $hasEarlierResult ? ProjectStatus::Ready : ProjectStatus::Failed])->save();
    }
}
