<?php

namespace App\Models;

use App\Enums\QuoteStatus;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A request for a price from one contractor for one project. Prices live in
 * numbered, immutable versions; current_version_id points at the one shown.
 *
 * @property int $id
 * @property int $property_id
 * @property int $project_id
 * @property int $contractor_id
 * @property int|null $current_version_id
 * @property string $title
 * @property QuoteStatus $status
 * @property string|null $requested_on
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['contractor_id', 'title', 'status', 'requested_on', 'notes'])]
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasFactory;

    /** Days before expiry when an open quote shows an expiry warning. */
    public const int EXPIRY_WARNING_DAYS = 7;

    protected $attributes = [
        'status' => 'requested',
    ];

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

    /** @return BelongsTo<Contractor, $this> */
    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contractor::class);
    }

    /** @return HasMany<QuoteVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(QuoteVersion::class);
    }

    /** @return HasMany<QuoteAcceptance, $this> */
    public function acceptances(): HasMany
    {
        return $this->hasMany(QuoteAcceptance::class);
    }

    /**
     * Request documents and every version's originals.
     *
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return BelongsTo<QuoteVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QuoteVersion::class, 'current_version_id');
    }

    /**
     * Append the next numbered version, with its itemized lines, and make it
     * current. Earlier versions and their lines are never touched. Call inside a
     * transaction that has locked this quote's row, so the number, the lines and
     * the current pointer change together.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items  Itemized lines recorded with the version, in order.
     */
    public function recordVersion(array $attributes, array $items = []): QuoteVersion
    {
        $number = (int) $this->versions()->max('version') + 1;
        $version = $this->versions()->create([...$attributes, 'version' => $number]);
        $version->items()->createMany($items);
        $this->forceFill(['current_version_id' => $version->id])->save();

        return $version;
    }

    /**
     * Get the expiry warning for an open, priced quote on the property-local date.
     *
     * @return 'expired'|'expiring'|null
     */
    public function expiry(string $today): ?string
    {
        $expiresOn = $this->currentVersion?->expires_on;

        if ($expiresOn === null || ! $this->status->isOpen()) {
            return null;
        }

        if ($expiresOn < $today) {
            return 'expired';
        }

        return $expiresOn <= Carbon::parse($today)->addDays(self::EXPIRY_WARNING_DAYS)->toDateString() ? 'expiring' : null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'current_version_id' => 'integer',
        ];
    }
}
