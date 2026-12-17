import type { QuoteLineInput } from '@/types/quote';

/**
 * Client-side preview of itemized quote lines. It mirrors the server: money in
 * integer minor units (BigInt, never floating point), quantities in
 * thousandths, and quantity × unit cost rounded half up when no line amount is
 * entered. The server recalculates and stores the authoritative values.
 */

const QUANTITY_SCALE = 1000n;
const QUANTITY_PATTERN = /^[0-9]{1,9}(?:\.[0-9]{1,3})?$/;

function amountPattern(digits: number): RegExp {
    return new RegExp(
        digits ? `^[0-9]{1,12}(?:\\.[0-9]{1,${digits}})?$` : '^[0-9]{1,12}$',
    );
}

function toScaled(value: string, digits: number): bigint {
    const [whole, fraction = ''] = value.split('.');

    return BigInt(whole + fraction.padEnd(digits, '0'));
}

/** Parse a decimal amount into minor units, or null when it is blank or invalid. */
export function parseMinorUnits(value: string, digits: number): bigint | null {
    const trimmed = value.trim();

    return amountPattern(digits).test(trimmed)
        ? toScaled(trimmed, digits)
        : null;
}

/** Format minor units as a plain decimal string, such as 1200.50. */
export function formatMinorUnits(minor: bigint, digits: number): string {
    if (!digits) {
        return minor.toString();
    }

    const padded = minor.toString().padStart(digits + 1, '0');

    return `${padded.slice(0, -digits)}.${padded.slice(-digits)}`;
}

/** Get a line's amount: the entered amount, else quantity × unit cost rounded half up. */
export function lineAmount(
    line: QuoteLineInput,
    digits: number,
): { minor: bigint | null; calculated: boolean } {
    if (line.amount.trim() !== '') {
        return {
            minor: parseMinorUnits(line.amount, digits),
            calculated: false,
        };
    }

    const quantity = line.quantity.trim();
    const unitCost = parseMinorUnits(line.unit_cost, digits);

    if (!QUANTITY_PATTERN.test(quantity) || unitCost === null) {
        return { minor: null, calculated: false };
    }

    const minor =
        (toScaled(quantity, 3) * unitCost + QUANTITY_SCALE / 2n) /
        QUANTITY_SCALE;

    return { minor, calculated: true };
}

export function isBlankLine(line: QuoteLineInput): boolean {
    return Object.values(line).every((value) => value.trim() === '');
}

export type QuoteLineSummary = {
    sum: bigint | null;
    total: bigint | null;
    linesWithoutAmount: number;
};

/** Sum the line amounts that can be worked out, alongside the stated total. */
export function summarizeLines(
    lines: QuoteLineInput[],
    total: string,
    digits: number,
): QuoteLineSummary | null {
    const filled = lines.filter((line) => !isBlankLine(line));

    if (filled.length === 0) {
        return null;
    }

    const amounts = filled
        .map((line) => lineAmount(line, digits).minor)
        .filter((minor): minor is bigint => minor !== null);

    return {
        sum: amounts.length
            ? amounts.reduce((sum, minor) => sum + minor, 0n)
            : null,
        total: parseMinorUnits(total, digits),
        linesWithoutAmount: filled.length - amounts.length,
    };
}
