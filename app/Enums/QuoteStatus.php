<?php

namespace App\Enums;

/**
 * Quote statuses. A homeowner sets every status except Accepted, which only
 * accepting a priced version sets.
 */
enum QuoteStatus: string
{
    case Requested = 'requested';
    case Received = 'received';
    case Negotiating = 'negotiating';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Requested => __('Requested'),
            self::Received => __('Received'),
            self::Negotiating => __('Negotiating'),
            self::Accepted => __('Accepted'),
            self::Declined => __('Declined'),
            self::Expired => __('Expired'),
            self::Withdrawn => __('Withdrawn'),
        };
    }

    /** Whether a quote with this status must have a recorded price. */
    public function requiresPrice(): bool
    {
        return $this === self::Received || $this === self::Negotiating || $this === self::Accepted;
    }

    /** Whether a quote with this status may have a recorded price. */
    public function allowsPrice(): bool
    {
        return $this !== self::Requested;
    }

    /**
     * Whether a priced quote with this status is still open, so its expiry date
     * matters. An accepted quote is not open: passing its validity date never
     * invalidates the acceptance.
     */
    public function isOpen(): bool
    {
        return $this === self::Received || $this === self::Negotiating;
    }

    /** Whether a homeowner may choose this status on the quote form. */
    public function isManual(): bool
    {
        return $this !== self::Accepted;
    }

    /** Whether a quote with this status may have a version accepted. */
    public function allowsAcceptance(): bool
    {
        return $this !== self::Declined && $this !== self::Withdrawn;
    }
}
