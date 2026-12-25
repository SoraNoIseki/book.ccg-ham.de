// Amount inputs: digits and one decimal point (a comma is taken as the point), optionally a
// leading minus where the figure can be negative (year to date balance, deficit).

export function cleanAmount(value: string, allowNegative = false): string {
    const negative = allowNegative && value.trim().startsWith("-");
    const cleaned = value.replace(",", ".").replace(/[^\d.]/g, "");
    const firstPoint = cleaned.indexOf(".");
    const unsigned = firstPoint < 0 ? cleaned : cleaned.slice(0, firstPoint + 1) + cleaned.slice(firstPoint + 1).replace(/\./g, "");
    return (negative ? "-" : "") + unsigned;
}

/** Number of an amount text; empty or not a number -> null. */
export function toNumber(text: string): number | null {
    if (text.trim() === "" || text === "-" || text === ".") return null;
    const n = Number(text);
    return Number.isFinite(n) ? n : null;
}

export function fromNumber(value: number | null | undefined): string {
    return value === null || value === undefined ? "" : String(value);
}

/** "1,234.50" for display of sums. */
export function formatSum(value: number): string {
    return value.toLocaleString("en-US", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
