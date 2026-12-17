<?php

namespace App\Enums;

/**
 * Quote statuses a homeowner can set. Accepted is added by the acceptance workflow.
 */
enum QuoteStatus: string
{
    case Requested = 'requested';
    case Received = 'received';
    case Negotiating = 'negotiating';
    case Declined = 'declined';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Requested => __('Requested'),
            self::Received => __('Received'),
            self::Negotiating => __('Negotiating'),
            self::Declined => __('Declined'),
            self::Expired => __('Expired'),
            self::Withdrawn => __('Withdrawn'),
        };
    }

    /** Whether a quote with this status must have a recorded price. */
    public function requiresPrice(): bool
    {
        return $this === self::Received || $this === self::Negotiating;
    }

    /** Whether a quote with this status may have a recorded price. */
    public function allowsPrice(): bool
    {
        return $this !== self::Requested;
    }

    /** Whether a priced quote with this status is still open, so its expiry date matters. */
    public function isOpen(): bool
    {
        return $this->requiresPrice();
    }
}
