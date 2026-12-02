/**
 * Parse a money string into integer centavos.
 * Uses string / integer math only — no floating point.
 * Strips thousands separators (commas). Rejects more than 2 decimal places.
 */
export function parseToCents(input: string): number {
  const trimmed = input.trim();
  if (!trimmed) {
    throw new Error("Empty money input");
  }

  const negative = trimmed.startsWith("-");
  let raw = negative ? trimmed.slice(1).trim() : trimmed;
  raw = raw.replace(/,/g, "");

  if (raw.includes(".")) {
    const frac = raw.split(".")[1] ?? "";
    if (frac.length > 2) {
      throw new Error(`Invalid money input: ${input}`);
    }
  }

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
 * Format integer centavos as Philippine peso with thousands separators.
 * Always shows two decimal places, e.g. 125000 => "₱1,250.00"
 */
export function formatPeso(cents: number): string {
  if (!Number.isInteger(cents)) {
    throw new Error("cents must be an integer");
  }

  const negative = cents < 0;
  const abs = negative ? -cents : cents;
  const whole = Math.floor(abs / 100);
  const frac = abs % 100;
  const wholeFormatted = whole.toLocaleString("en-US");
  const formatted = `₱${wholeFormatted}.${frac.toString().padStart(2, "0")}`;
  return negative ? `-${formatted}` : formatted;
}
