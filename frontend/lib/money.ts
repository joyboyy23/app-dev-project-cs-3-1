/**
 * Parse a money string like "250.50" or "-12.5" into integer cents.
 * Uses string split / integer math only — no floating point.
 */
export function parseToCents(input: string): number {
  const trimmed = input.trim();
  if (!trimmed) {
    throw new Error("Empty money input");
  }

  const negative = trimmed.startsWith("-");
  const raw = negative ? trimmed.slice(1).trim() : trimmed;

  if (!/^\d*\.?\d{0,2}$/.test(raw) || raw === "" || raw === ".") {
    throw new Error(`Invalid money input: ${input}`);
  }

  const [wholePart = "0", fracPart = ""] = raw.split(".");
  const whole = wholePart === "" ? 0 : parseInt(wholePart, 10);
  const frac = parseInt((fracPart + "00").slice(0, 2), 10);
  const cents = whole * 100 + frac;
  return negative ? -cents : cents;
}

/**
 * Format integer cents as Philippine peso, e.g. 25050 => "₱250.50"
 */
export function formatPeso(cents: number): string {
  if (!Number.isInteger(cents)) {
    throw new Error("cents must be an integer");
  }

  const negative = cents < 0;
  const abs = negative ? -cents : cents;
  const whole = Math.floor(abs / 100);
  const frac = abs % 100;
  const formatted = `₱${whole}.${frac.toString().padStart(2, "0")}`;
  return negative ? `-${formatted}` : formatted;
}
