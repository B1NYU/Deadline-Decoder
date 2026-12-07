<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $task_id
 * @property int|null $user_id
 * @property string|null $from_status
 * @property string $to_status
 * @property Carbon|null $created_at
 */
#[Fillable(['user_id', 'from_status', 'to_status'])]
class TaskProgress extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'task_progress';

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
