<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $property_id
 * @property int|null $room_id
 * @property string $title
 * @property string|null $scope
 * @property ProjectPriority $priority
 * @property ProjectStatus $status
 * @property int|null $budget_minor
 * @property Currency $currency
 * @property string|null $target_start_date
 * @property string|null $target_end_date
 * @property string|null $notes
 * @property Carbon|null $archived_at
 */
#[Fillable(['title', 'scope', 'room_id', 'priority', 'budget_minor', 'currency', 'target_start_date', 'target_end_date', 'notes'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'planning',
        'priority' => 'medium',
    ];

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return HasMany<Quote, $this> */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /** @return HasMany<WorkPackage, $this> */
    public function workPackages(): HasMany
    {
        return $this->hasMany(WorkPackage::class);
    }

    /** @return HasMany<QuoteAcceptance, $this> */
    public function quoteAcceptances(): HasMany
    {
        return $this->hasMany(QuoteAcceptance::class);
    }

    /**
     * The project's own comparison criteria; order by position to display them.
     *
     * @return HasMany<ComparisonCriterion, $this>
     */
    public function comparisonCriteria(): HasMany
    {
        return $this->hasMany(ComparisonCriterion::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** @return array{completed: int, total: int}|null */
    public function taskProgress(): ?array
    {
        $counts = $this->tasks()->where('property_id', $this->property_id)->where('status', '!=', TaskStatus::Cancelled->value)
            ->toBase()
            ->selectRaw('count(*) as total, count(case when status = ? then 1 end) as completed', [TaskStatus::Completed->value])
            ->first();

        $total = (int) ($counts->total ?? 0);

        return $total === 0 ? null : ['completed' => (int) ($counts->completed ?? 0), 'total' => $total];
    }

    /** @param Builder<Project> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function budgetAmount(): ?string
    {
        return $this->budget_minor === null ? null : $this->currency->formatMinorUnits($this->budget_minor);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'priority' => ProjectPriority::class,
            'currency' => Currency::class,
            'budget_minor' => 'integer',
            'archived_at' => 'datetime',
        ];
    }
}
