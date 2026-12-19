<?php

namespace App\Models;

use Database\Factories\ComparisonValueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The answer to one comparison criterion for one quote version. It annotates
 * the version for comparison and never changes the version's recorded terms.
 *
 * @property int $id
 * @property int $project_id
 * @property int $comparison_criterion_id
 * @property int $quote_id
 * @property int $quote_version_id
 * @property string $value
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['value'])]
class ComparisonValue extends Model
{
    /** @use HasFactory<ComparisonValueFactory> */
    use HasFactory;

    /** @return BelongsTo<ComparisonCriterion, $this> */
    public function criterion(): BelongsTo
    {
        return $this->belongsTo(ComparisonCriterion::class, 'comparison_criterion_id');
    }

    /** @return BelongsTo<QuoteVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuoteVersion::class, 'quote_version_id');
    }
}
