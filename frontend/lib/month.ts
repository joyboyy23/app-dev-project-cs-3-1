const MANILA_TZ = "Asia/Manila";

function manilaParts(date: Date = new Date()): {
  year: number;
  month: number;
  day: number;
} {
  const formatter = new Intl.DateTimeFormat("en-US", {
    timeZone: MANILA_TZ,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  });
  const parts = formatter.formatToParts(date);
  const get = (type: Intl.DateTimeFormatPartTypes) =>
    parts.find((p) => p.type === type)?.value ?? "0";

  return {
    year: parseInt(get("year"), 10),
    month: parseInt(get("month"), 10),
    day: parseInt(get("day"), 10),
  };
}

/** Current calendar month in Asia/Manila as YYYY-MM */
export function currentMonth(date: Date = new Date()): string {
  const { year, month } = manilaParts(date);
  return `${year}-${String(month).padStart(2, "0")}`;
}

/** Format YYYY-MM as "December 2026" */
export function formatMonthLabel(ym: string): string {
  const [yearStr, monthStr] = ym.split("-");
  const year = parseInt(yearStr, 10);
  const month = parseInt(monthStr, 10);
  if (!year || !month || month < 1 || month > 12) {
    throw new Error(`Invalid month: ${ym}`);
  }
  const label = new Date(Date.UTC(year, month - 1, 1)).toLocaleString("en-US", {
    month: "long",
    year: "numeric",
    timeZone: "UTC",
  });
  return label;
}

/** Add n months to a YYYY-MM string */
export function addMonths(ym: string, n: number): string {
  const [yearStr, monthStr] = ym.split("-");
  let year = parseInt(yearStr, 10);
  let month = parseInt(monthStr, 10);
  if (!year || !month || month < 1 || month > 12) {
    throw new Error(`Invalid month: ${ym}`);
  }

  const total = year * 12 + (month - 1) + n;
  year = Math.floor(total / 12);
  month = (total % 12) + 1;
  return `${year}-${String(month).padStart(2, "0")}`;
}

/** Inclusive start / exclusive next-month start dates for a YYYY-MM in Manila */
export function monthBounds(ym: string): { start: string; endExclusive: string } {
  const [yearStr, monthStr] = ym.split("-");
  const year = parseInt(yearStr, 10);
  const month = parseInt(monthStr, 10);
  if (!year || !month || month < 1 || month > 12) {
    throw new Error(`Invalid month: ${ym}`);
  }

  const start = `${year}-${String(month).padStart(2, "0")}-01`;
  const next = addMonths(ym, 1);
  const endExclusive = `${next}-01`;
  return { start, endExclusive };
}

/** Today's date in Asia/Manila as YYYY-MM-DD */
export function todayInManila(date: Date = new Date()): string {
  const { year, month, day } = manilaParts(date);
  return `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
}
