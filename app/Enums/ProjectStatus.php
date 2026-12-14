<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case Planning = 'planning';
    case GatheringQuotes = 'gathering_quotes';
    case Approved = 'approved';
    case Scheduled = 'scheduled';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case OnHold = 'on_hold';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planning => __('Planning'),
            self::GatheringQuotes => __('Gathering quotes'),
            self::Approved => __('Approved'),
            self::Scheduled => __('Scheduled'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed'),
            self::OnHold => __('On hold'),
            self::Cancelled => __('Cancelled'),
        };
    }
}
