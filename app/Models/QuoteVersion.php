<?php

namespace App\Models;

use App\Enums\Coverage;
use App\Enums\Currency;
use Database\Factories\QuoteVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A priced estimate. Once recorded it is never changed or removed, so the
 * original price and terms stay available after later revisions.
 *
 * @property int $id
 * @property int $quote_id
 * @property int $version
 * @property int $amount_minor
 * @property Currency $currency
 * @property string $received_on
 * @property string|null $expires_on
 * @property string|null $estimated_duration
 * @property string|null $estimated_start_on
 * @property string|null $deposit_terms
 * @property string|null $payment_terms
 * @property string|null $warranty
 * @property string|null $scope
 * @property string|null $exclusions
 * @property Coverage $materials
 * @property Coverage $permits
 * @property Coverage $disposal
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'version', 'amount_minor', 'currency', 'received_on', 'expires_on', 'estimated_duration',
    'estimated_start_on', 'deposit_terms', 'payment_terms', 'warranty', 'scope', 'exclusions',
    'materials', 'permits', 'disposal',
])]
class QuoteVersion extends Model
{
    /** @use HasFactory<QuoteVersionFactory> */
    use HasFactory;

    protected $attributes = [
        'materials' => 'unknown',
        'permits' => 'unknown',
        'disposal' => 'unknown',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Recorded quote versions cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Recorded quote versions cannot be removed.'));
    }

    /** @return BelongsTo<Quote, $this> */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /** @return HasMany<QuoteItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('position');
    }

    /**
     * The original documents recorded with this version.
     *
     * @return HasMany<Attachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /**
     * Whether this estimate covers each standard cost, in display order.
     *
     * @return array{materials: Coverage, permits: Coverage, disposal: Coverage}
     */
    public function coverage(): array
    {
        return ['materials' => $this->materials, 'permits' => $this->permits, 'disposal' => $this->disposal];
    }

    /**
     * Get the label of a standard cost that coverage() reports.
     *
     * @param  'materials'|'permits'|'disposal'  $cost
     */
    public static function coverageLabel(string $cost): string
    {
        return match ($cost) {
            'materials' => __('Materials'),
            'permits' => __('Permits'),
            'disposal' => __('Disposal'),
        };
    }

    public function amount(): string
    {
        return $this->currency->formatMinorUnits($this->amount_minor);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'amount_minor' => 'integer',
            'currency' => Currency::class,
            'materials' => Coverage::class,
            'permits' => Coverage::class,
            'disposal' => Coverage::class,
        ];
    }
}
