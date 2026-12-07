<?php

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\DataOrigin;
use App\Enums\DocumentStatus;
use App\Enums\ProjectStatus;
use App\Enums\ProposalStatus;
use App\Enums\RequirementStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string|null $description
 * @property ProjectStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'description'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * Database cascades do not fire model events, so delete documents one by one
     * to make sure their stored files are removed too.
     */
    protected static function booted(): void
    {
        static::deleting(function (Project $project): void {
            $project->documents()->get()->each(fn (Document $document) => $document->delete());
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
        ];
    }

    /**
     * Get the user that owns the project.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<AnalysisRun, $this>
     */
    public function analysisRuns(): HasMany
    {
        return $this->hasMany(AnalysisRun::class);
    }

    /**
     * @return HasMany<Requirement, $this>
     */
    public function requirements(): HasMany
    {
        return $this->hasMany(Requirement::class);
    }

    /**
     * @return HasMany<Deadline, $this>
     */
    public function deadlines(): HasMany
    {
        return $this->hasMany(Deadline::class);
    }

    /**
     * Whether the user already started working on requirements that a new analysis would replace.
     */
    public function hasProgressedRequirements(): bool
    {
        return $this->requirements()
            ->where('origin', '!=', DataOrigin::User->value)
            ->where('status', '!=', RequirementStatus::NotStarted->value)
            ->exists();
    }

    /**
     * Why a new analysis cannot start right now, or null when it can.
     */
    public function analysisBlockedReason(): ?string
    {
        $running = $this->analysisRuns()
            ->whereIn('status', [AnalysisStatus::Pending->value, AnalysisStatus::Running->value])
            ->exists();

        if ($running) {
            return 'Analisis untuk proyek ini sedang berjalan.';
        }

        if (! $this->documents()->where('status', DocumentStatus::Completed->value)->exists()) {
            return 'Tambahkan dokumen dan tunggu sampai selesai diproses sebelum menganalisis.';
        }

        if ($this->hasProgressedRequirements()) {
            return 'Sebagian persyaratan sudah mulai dikerjakan. Analisis ulang akan menghapus kemajuan itu, jadi belum diizinkan.';
        }

        return null;
    }

    /**
     * @return HasMany<AgentRun, $this>
     */
    public function agentRuns(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }

    /**
     * @return HasMany<TaskProposal, $this>
     */
    public function taskProposals(): HasMany
    {
        return $this->hasMany(TaskProposal::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Why the planning agent cannot start right now, or null when it can.
     */
    public function agentBlockedReason(): ?string
    {
        if (! $this->requirements()->exists()) {
            return 'Belum ada persyaratan. Jalankan analisis dokumen dulu.';
        }

        $running = $this->agentRuns()
            ->whereIn('status', [AnalysisStatus::Pending->value, AnalysisStatus::Running->value])
            ->exists();

        if ($running) {
            return 'Agent sedang menyusun usulan.';
        }

        if ($this->taskProposals()->where('status', ProposalStatus::Pending->value)->exists()) {
            return 'Masih ada usulan yang menunggu keputusanmu.';
        }

        return null;
    }
}
