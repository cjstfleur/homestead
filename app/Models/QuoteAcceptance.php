<?php

namespace App\Models;

use Database\Factories\QuoteAcceptanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The homeowner's acceptance of one specific quote version for a work package,
 * with its timestamp. Acceptances are never changed or removed, so they stay
 * retrievable after the quote is revised or the commitment is replaced.
 * Accepting records a commitment, not a payment.
 *
 * @property int $id
 * @property int $project_id
 * @property int $work_package_id
 * @property int $quote_id
 * @property int $quote_version_id
 * @property Carbon $accepted_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['project_id', 'quote_id', 'quote_version_id', 'accepted_at'])]
class QuoteAcceptance extends Model
{
    /** @use HasFactory<QuoteAcceptanceFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Recorded quote acceptances cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Recorded quote acceptances cannot be removed.'));
    }

    /** @return BelongsTo<WorkPackage, $this> */
    public function workPackage(): BelongsTo
    {
        return $this->belongsTo(WorkPackage::class);
    }

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /** @return BelongsTo<QuoteVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuoteVersion::class, 'quote_version_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'accepted_at' => 'datetime',
        ];
    }
}
