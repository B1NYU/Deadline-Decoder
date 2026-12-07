<?php

namespace App\Models;

use App\Enums\DataOrigin;
use App\Enums\RequirementKind;
use App\Enums\RequirementStatus;
use Database\Factories\RequirementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $analysis_run_id
 * @property string $description
 * @property RequirementKind $kind
 * @property RequirementStatus $status
 * @property DataOrigin $origin
 * @property int|null $document_id
 * @property int|null $document_chunk_id
 * @property string|null $source_section
 * @property int|null $source_page
 * @property string|null $evidence_quote
 * @property bool $evidence_verified
 * @property string|null $confidence
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'analysis_run_id', 'description', 'kind', 'status', 'origin', 'document_id', 'document_chunk_id',
    'source_section', 'source_page', 'evidence_quote', 'evidence_verified', 'confidence',
])]
class Requirement extends Model
{
    /** @use HasFactory<RequirementFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RequirementKind::class,
            'status' => RequirementStatus::class,
            'origin' => DataOrigin::class,
            'evidence_verified' => 'boolean',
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
     * @return BelongsTo<DocumentChunk, $this>
     */
    public function chunk(): BelongsTo
    {
        return $this->belongsTo(DocumentChunk::class, 'document_chunk_id');
    }

    /**
     * @return BelongsToMany<Task, $this>
     */
    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class);
    }
}
