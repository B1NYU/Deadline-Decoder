<?php

namespace App\Models;

use App\Enums\DataOrigin;
use Database\Factories\DeadlineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int|null $analysis_run_id
 * @property string $label
 * @property string|null $date_text
 * @property Carbon|null $due_date
 * @property bool $is_ambiguous
 * @property DataOrigin $origin
 * @property int|null $document_id
 * @property int|null $document_chunk_id
 * @property int|null $source_page
 * @property string|null $evidence_quote
 * @property bool $evidence_verified
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'analysis_run_id', 'label', 'date_text', 'due_date', 'is_ambiguous', 'origin', 'document_id',
    'document_chunk_id', 'source_page', 'evidence_quote', 'evidence_verified',
])]
class Deadline extends Model
{
    /** @use HasFactory<DeadlineFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'is_ambiguous' => 'boolean',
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
}
