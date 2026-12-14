<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ProjectPriority;
use App\Enums\ProjectStatus;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    /** @param Builder<Project> $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function budgetAmount(): ?string
    {
        if ($this->budget_minor === null) {
            return null;
        }

        $digits = $this->currency->minorUnitDigits();

        if ($digits === 0) {
            return (string) $this->budget_minor;
        }

        $amount = str_pad((string) $this->budget_minor, $digits + 1, '0', STR_PAD_LEFT);

        return substr($amount, 0, -$digits).'.'.substr($amount, -$digits);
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
