<?php

namespace App\Concerns;

use App\Enums\Coverage;
use App\Enums\Currency;
use App\Models\QuoteItem;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation shared by every priced quote version: the first estimate and each revision.
 *
 * Coverage of materials, permits and disposal is optional; a value left out is Unknown.
 *
 * Itemized lines are optional and use the version's currency. A line amount the
 * homeowner enters wins; otherwise quantity × unit cost fills it, rounded half up
 * to the minor unit. Lines never change the stated total.
 *
 * @phpstan-type EstimateItemAttributes array{
 *     position: int, description: ?string, quantity_thousandths: ?int, unit_cost_minor: ?int,
 *     amount_minor: ?int, amount_calculated: bool
 * }
 * @phpstan-type EstimateAttributes array{
 *     amount_minor: int, currency: Currency, received_on: string, expires_on: ?string,
 *     estimated_duration: ?string, estimated_start_on: ?string, deposit_terms: ?string,
 *     payment_terms: ?string, warranty: ?string, scope: ?string, exclusions: ?string,
 *     materials: Coverage, permits: Coverage, disposal: Coverage
 * }
 */
trait QuoteEstimateValidationRules
{
    private const string ESTIMATE_DATE = 'date_format:Y-m-d';

    private const int ESTIMATE_MAX_LINES = 100;

    private const array ESTIMATE_LINE_FIELDS = ['description', 'quantity', 'unit_cost', 'amount'];

    /**
     * Get the validation rules for a priced estimate.
     *
     * @return array<string, list<mixed>>
     */
    protected function estimateRules(): array
    {
        $currency = $this->input('currency');
        $currency = is_string($currency) ? Currency::tryFrom($currency) : null;

        $amount = 'regex:'.($currency ?? Currency::Usd)->amountPattern();

        return [
            'amount' => ['required', 'string', $amount],
            'currency' => ['required', 'string', Rule::enum(Currency::class)],
            'received_on' => ['bail', 'required', 'string', self::ESTIMATE_DATE, 'date'],
            'expires_on' => ['bail', 'nullable', 'string', self::ESTIMATE_DATE, 'date'],
            'estimated_duration' => ['nullable', 'string', 'max:255'],
            'estimated_start_on' => ['bail', 'nullable', 'string', self::ESTIMATE_DATE, 'date'],
            'deposit_terms' => ['nullable', 'string', 'max:2000'],
            'payment_terms' => ['nullable', 'string', 'max:2000'],
            'warranty' => ['nullable', 'string', 'max:2000'],
            'scope' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
            'materials' => ['nullable', 'string', Rule::enum(Coverage::class)],
            'permits' => ['nullable', 'string', Rule::enum(Coverage::class)],
            'disposal' => ['nullable', 'string', Rule::enum(Coverage::class)],
            'lines' => ['nullable', 'array', 'max:'.self::ESTIMATE_MAX_LINES],
            'lines.*' => ['required', 'array:'.implode(',', self::ESTIMATE_LINE_FIELDS)],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
            'lines.*.quantity' => ['nullable', 'string', 'regex:'.QuoteItem::quantityPattern()],
            'lines.*.unit_cost' => ['nullable', 'string', $amount],
            'lines.*.amount' => ['nullable', 'string', $amount],
        ];
    }

    /** @return array<string, string> */
    protected function estimateMessages(): array
    {
        return [
            'amount.required' => __('Enter the quoted amount. Use 0 for a free quote.'),
            'amount.regex' => __('Enter a non-negative amount with up to 12 whole digits and the selected currency’s decimal precision.'),
            'lines.max' => __('Record up to :max lines.'),
            'lines.*.array' => __('Line :position can only have a description, quantity, unit cost and amount.'),
            'lines.*.required' => __('Line :position can only have a description, quantity, unit cost and amount.'),
            'lines.*.quantity.regex' => __('Enter a non-negative quantity with up to 9 whole digits and 3 decimal places.'),
            'lines.*.unit_cost.regex' => __('Enter a non-negative unit cost with up to 12 whole digits and the selected currency’s decimal precision.'),
            'lines.*.amount.regex' => __('Enter a non-negative line amount with up to 12 whole digits and the selected currency’s decimal precision.'),
        ];
    }

    /** @return array<string, string> */
    protected function estimateAttributeNames(): array
    {
        return [
            'received_on' => __('received date'),
            'expires_on' => __('expiration date'),
            'estimated_start_on' => __('estimated start date'),
            'lines.*.description' => __('line :position description'),
        ];
    }

    /**
     * Build version attributes from validated input, in integer minor units.
     *
     * @param  array<string, mixed>  $values
     * @return EstimateAttributes
     */
    protected function estimateAttributesFrom(array $values): array
    {
        $currency = Currency::from($values['currency']);

        return [
            'amount_minor' => $currency->toMinorUnits($values['amount']),
            'currency' => $currency,
            'received_on' => $values['received_on'],
            'expires_on' => $values['expires_on'] ?? null,
            'estimated_duration' => $values['estimated_duration'] ?? null,
            'estimated_start_on' => $values['estimated_start_on'] ?? null,
            'deposit_terms' => $values['deposit_terms'] ?? null,
            'payment_terms' => $values['payment_terms'] ?? null,
            'warranty' => $values['warranty'] ?? null,
            'scope' => $values['scope'] ?? null,
            'exclusions' => $values['exclusions'] ?? null,
            'materials' => Coverage::tryFrom($values['materials'] ?? '') ?? Coverage::Unknown,
            'permits' => Coverage::tryFrom($values['permits'] ?? '') ?? Coverage::Unknown,
            'disposal' => Coverage::tryFrom($values['disposal'] ?? '') ?? Coverage::Unknown,
        ];
    }

    /**
     * Build the itemized lines from validated input, skipping blank lines. A line
     * amount left blank is calculated from quantity × unit cost when both are given.
     *
     * @param  array<string, mixed>  $values
     * @return list<EstimateItemAttributes>
     */
    protected function estimateItemsFrom(array $values): array
    {
        $currency = Currency::from($values['currency']);
        $items = [];

        foreach ($values['lines'] ?? [] as $line) {
            $line = array_map(fn ($value) => is_string($value) ? $value : null, [...array_fill_keys(self::ESTIMATE_LINE_FIELDS, null), ...$line]);

            if (array_filter($line, fn (?string $value): bool => $value !== null) === []) {
                continue;
            }

            $quantity = $line['quantity'] === null ? null : QuoteItem::toThousandths($line['quantity']);
            $unitCost = $line['unit_cost'] === null ? null : $currency->toMinorUnits($line['unit_cost']);
            $calculated = $line['amount'] === null && $quantity !== null && $unitCost !== null;

            $items[] = [
                'position' => count($items) + 1,
                'description' => $line['description'],
                'quantity_thousandths' => $quantity,
                'unit_cost_minor' => $unitCost,
                'amount_minor' => match (true) {
                    $line['amount'] !== null => $currency->toMinorUnits($line['amount']),
                    $calculated => QuoteItem::calculateAmount($quantity, $unitCost),
                    default => null,
                },
                'amount_calculated' => $calculated,
            ];
        }

        return $items;
    }

    /** Add an error to each line whose calculated amount exceeds the largest amount that can be entered. */
    protected function requireCalculableLineAmounts(Validator $validator): void
    {
        $currency = $this->input('currency');
        $currency = is_string($currency) ? Currency::tryFrom($currency) : null;
        $lines = $this->input('lines');

        if ($currency === null || ! is_array($lines) || $validator->errors()->hasAny(['currency', 'lines', 'lines.*'])) {
            return;
        }

        foreach ($lines as $index => $line) {
            if (! is_array($line) || ($line['amount'] ?? null) !== null || ! is_string($line['quantity'] ?? null) || ! is_string($line['unit_cost'] ?? null)) {
                continue;
            }

            $amount = QuoteItem::calculateAmount(QuoteItem::toThousandths($line['quantity']), $currency->toMinorUnits($line['unit_cost']));

            if ($amount === null || $amount > $currency->maxMinorUnits()) {
                $validator->errors()->add("lines.$index.amount", __('Quantity × unit cost is too large for line :position. Enter the line amount instead.', ['position' => is_int($index) ? $index + 1 : $index]));
            }
        }
    }

    /** Add an error when the later date input precedes the earlier one. */
    protected function requireDateOrder(Validator $validator, string $earlier, string $later, string $earlierLabel, string $laterLabel): void
    {
        if ($validator->errors()->hasAny([$earlier, $later])) {
            return;
        }

        $start = $this->input($earlier);
        $end = $this->input($later);

        if (is_string($start) && is_string($end) && $end < $start) {
            $validator->errors()->add($later, __('validation.after_or_equal', ['attribute' => $laterLabel, 'date' => $earlierLabel]));
        }
    }
}
