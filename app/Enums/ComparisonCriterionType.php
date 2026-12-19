<?php

namespace App\Enums;

/**
 * The kind of answer a project-specific comparison criterion records for each
 * quote version: free text, or a Coverage value.
 */
enum ComparisonCriterionType: string
{
    case Text = 'text';
    case Coverage = 'coverage';

    public function label(): string
    {
        return match ($this) {
            self::Text => __('Text'),
            self::Coverage => __('Included, excluded or not applicable'),
        };
    }

    /**
     * Get the type choices for the criteria editor.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $type): array => ['value' => $type->value, 'label' => $type->label()], self::cases());
    }
}
