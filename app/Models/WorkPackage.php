<?php

namespace App\Models;

use Database\Factories\WorkPackageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A homeowner-named part of a project's work, such as tiling or electrical.
 * It has at most one current commitment: the latest acceptance of a quote
 * version for it. Earlier acceptances stay recorded after replacement.
 *
 * @property int $id
 * @property int $property_id
 * @property int $project_id
 * @property string $name
 * @property int|null $current_acceptance_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name'])]
class WorkPackage extends Model
{
    /** @use HasFactory<WorkPackageFactory> */
    use HasFactory;

    /** Longest name a homeowner can give a package. */
    public const int NAME_MAX_LENGTH = 120;

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<QuoteAcceptance, $this> */
    public function acceptances(): HasMany
    {
        return $this->hasMany(QuoteAcceptance::class);
    }

    /** @return BelongsTo<QuoteAcceptance, $this> */
    public function currentAcceptance(): BelongsTo
    {
        return $this->belongsTo(QuoteAcceptance::class, 'current_acceptance_id');
    }

    /**
     * Record an acceptance of the version and make it this package's current
     * commitment. Any earlier acceptance stays recorded. Call inside a
     * transaction that has locked the project, so commitments change one at a time.
     */
    public function commit(QuoteVersion $version): QuoteAcceptance
    {
        $acceptance = $this->acceptances()->create([
            'project_id' => $this->project_id,
            'quote_id' => $version->quote_id,
            'quote_version_id' => $version->id,
            'accepted_at' => now(),
        ]);
        $this->forceFill(['current_acceptance_id' => $acceptance->id])->save();

        return $acceptance;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'current_acceptance_id' => 'integer',
        ];
    }
}
