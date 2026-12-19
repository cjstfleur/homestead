<?php

namespace App\Models;

use App\Enums\ComparisonCriterionType;
use App\Enums\Coverage;
use Database\Factories\ComparisonCriterionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A homeowner-defined question asked of every contractor on one project, such
 * as "Grout sealing" on a bathroom. Its answers are comparison annotations per
 * quote version, kept apart from the version's locked terms.
 *
 * @property int $id
 * @property int $property_id
 * @property int $project_id
 * @property string $label
 * @property ComparisonCriterionType $type
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['label', 'type'])]
class ComparisonCriterion extends Model
{
    /** @use HasFactory<ComparisonCriterionFactory> */
    use HasFactory;

    protected $table = 'comparison_criteria';

    /** Longest label a homeowner can give a criterion. */
    public const int LABEL_MAX_LENGTH = 120;

    /** Longest text answer recorded for one version. */
    public const int TEXT_MAX_LENGTH = 2000;

    /** Most criteria one project can define. */
    public const int MAX_PER_PROJECT = 50;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<ComparisonValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(ComparisonValue::class);
    }

    /**
     * Normalize a submitted answer to the value to store, or null to leave it
     * unset. Unknown and empty text are stored as unset, so both read as Unknown.
     */
    public function normalize(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return match (true) {
            $value === null, $value === '' => null,
            $this->type === ComparisonCriterionType::Coverage && $value === Coverage::Unknown->value => null,
            default => $value,
        };
    }

    /** Get the error for an answer this criterion cannot record, or null when it is valid. */
    public function invalidValueMessage(string $value): ?string
    {
        if ($this->type === ComparisonCriterionType::Coverage && Coverage::tryFrom($value) === null) {
            return __('Choose Included, Excluded, Unknown or Not applicable for :label.', ['label' => $this->label]);
        }

        if ($this->type === ComparisonCriterionType::Text && mb_strlen($value) > self::TEXT_MAX_LENGTH) {
            return __('The answer for :label must not be longer than :max characters.', ['label' => $this->label, 'max' => self::TEXT_MAX_LENGTH]);
        }

        return null;
    }

    /** Get the text shown for a stored answer; an unset answer reads Unknown. */
    public function display(?string $value): string
    {
        if ($value === null) {
            return Coverage::Unknown->label();
        }

        return $this->type === ComparisonCriterionType::Coverage
            ? (Coverage::tryFrom($value) ?? Coverage::Unknown)->label()
            : $value;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => ComparisonCriterionType::class,
            'position' => 'integer',
        ];
    }
}
