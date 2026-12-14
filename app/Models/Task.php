<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $property_id
 * @property int|null $project_id
 * @property int|null $room_id
 * @property string $title
 * @property string|null $description
 * @property TaskStatus $status
 * @property TaskPriority|null $priority
 * @property string|null $due_date
 * @property CarbonImmutable|null $completed_at
 */
#[Fillable(['project_id', 'room_id', 'title', 'description', 'status', 'priority', 'due_date', 'completed_at'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected $attributes = ['status' => 'todo'];

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasOne<TaskAssignment, $this> */
    public function assignment(): HasOne
    {
        return $this->hasOne(TaskAssignment::class);
    }

    public function completedAtFor(TaskStatus $status): ?CarbonImmutable
    {
        return $status === TaskStatus::Completed ? ($this->completed_at ?? now()) : null;
    }

    public function isOverdue(string $today): bool
    {
        return $this->due_date !== null
            && $this->due_date < $today
            && in_array($this->status->value, TaskStatus::openValues(), true);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TaskPriority::class,
            'completed_at' => 'immutable_datetime',
        ];
    }
}
