<?php

namespace App\Models;

use Database\Factories\QuoteItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One itemized line of a quote version, in the version's currency. Every value
 * is optional. Quantities are stored in thousandths; money in integer minor
 * units. Lines are recorded with their version and never change afterwards.
 *
 * @property int $id
 * @property int $quote_version_id
 * @property int $position
 * @property string|null $description
 * @property int|null $quantity_thousandths
 * @property int|null $unit_cost_minor
 * @property int|null $amount_minor
 * @property bool $amount_calculated
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'position', 'description', 'quantity_thousandths', 'unit_cost_minor', 'amount_minor', 'amount_calculated',
])]
class QuoteItem extends Model
{
    /** @use HasFactory<QuoteItemFactory> */
    use HasFactory;

    /** Decimal places allowed in a quantity. */
    public const int QUANTITY_DIGITS = 3;

    /** Quantity units stored per whole unit. */
    private const int QUANTITY_SCALE = 1000;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Recorded quote items cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Recorded quote items cannot be removed.'));
    }

    /** @return BelongsTo<QuoteVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuoteVersion::class, 'quote_version_id');
    }

    /** Get a validation pattern for a non-negative quantity with up to 9 whole digits and 3 decimal places. */
    public static function quantityPattern(): string
    {
        return '/\A[0-9]{1,9}(?:\.[0-9]{1,'.self::QUANTITY_DIGITS.'})?\z/';
    }

    /** Convert a quantity that matches quantityPattern() to thousandths. */
    public static function toThousandths(string $quantity): int
    {
        [$whole, $fraction] = array_pad(explode('.', $quantity, 2), 2, '');

        return (int) ($whole.str_pad($fraction, self::QUANTITY_DIGITS, '0'));
    }

    /** Format a quantity in thousandths without trailing zeros, such as 2.5 or 12. */
    public static function formatQuantity(int $thousandths): string
    {
        $whole = intdiv($thousandths, self::QUANTITY_SCALE);
        $fraction = rtrim(str_pad((string) ($thousandths % self::QUANTITY_SCALE), self::QUANTITY_DIGITS, '0', STR_PAD_LEFT), '0');

        return $fraction === '' ? (string) $whole : "$whole.$fraction";
    }

    /**
     * Multiply a quantity by a unit cost in integer arithmetic, rounding half up
     * to the minor unit. Returns null when the result would not fit in an integer.
     */
    public static function calculateAmount(int $quantityThousandths, int $unitCostMinor): ?int
    {
        $whole = intdiv($quantityThousandths, self::QUANTITY_SCALE);
        $fraction = $quantityThousandths % self::QUANTITY_SCALE;

        $half = intdiv(self::QUANTITY_SCALE, 2);
        $overflows = $unitCostMinor > intdiv(PHP_INT_MAX - $half, self::QUANTITY_SCALE - 1)
            || ($whole > 0 && $unitCostMinor > intdiv(PHP_INT_MAX, $whole));

        if ($overflows) {
            return null;
        }

        $fractionalAmount = intdiv($unitCostMinor * $fraction + $half, self::QUANTITY_SCALE);
        $wholeAmount = $unitCostMinor * $whole;

        return $wholeAmount > PHP_INT_MAX - $fractionalAmount ? null : $wholeAmount + $fractionalAmount;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quantity_thousandths' => 'integer',
            'unit_cost_minor' => 'integer',
            'amount_minor' => 'integer',
            'amount_calculated' => 'boolean',
        ];
    }
}
