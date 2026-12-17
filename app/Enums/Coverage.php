<?php

namespace App\Enums;

/**
 * Whether an estimate covers a standard cost such as materials, permits or
 * disposal. Unknown is recorded when the estimate does not say, and is never
 * treated as included.
 */
enum Coverage: string
{
    case Unknown = 'unknown';
    case Included = 'included';
    case Excluded = 'excluded';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => __('Unknown'),
            self::Included => __('Included'),
            self::Excluded => __('Excluded'),
            self::NotApplicable => __('Not applicable'),
        };
    }

    /**
     * Get the coverage choices for an estimate form.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $coverage): array => ['value' => $coverage->value, 'label' => $coverage->label()], self::cases());
    }
}
