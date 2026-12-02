import type { BudgetRow } from "@/lib/api/types";
import type { BudgetStatusLike } from "@/lib/budget-status";

export function clampCoverAmount(
  requestedCents: number,
  overageCents: number,
  sourceRemainingCents: number,
): number {
  if (requestedCents <= 0) return 0;
  return Math.min(requestedCents, overageCents, Math.max(0, sourceRemainingCents));
}

export function defaultCoverAmount(
  overageCents: number,
  sourceRemainingCents: number,
): number {
  return clampCoverAmount(overageCents, overageCents, sourceRemainingCents);
}

export function sourceRemaining(row: BudgetRow): number {
  if (row.available_cents == null) return 0;
  return Math.max(0, row.available_cents - row.spent_cents);
}

export function eligibleCoverSources(
  rows: BudgetRow[],
  targetCategoryId: string,
): BudgetRow[] {
  return rows
    .filter((r) => r.category.id !== targetCategoryId && sourceRemaining(r) > 0)
    .sort((a, b) => sourceRemaining(b) - sourceRemaining(a));
}

export function disabledCoverSources(
  rows: BudgetRow[],
  targetCategoryId: string,
): BudgetRow[] {
  return rows.filter(
    (r) => r.category.id !== targetCategoryId && sourceRemaining(r) <= 0,
  );
}

export type CoverPreview = {
  limit_cents: number;
  remaining_cents: number;
  status: BudgetStatusLike;
};

/** Preview after moving amountCents from source → target (integer centavos only). */
export function previewCoverMove(
  source: BudgetRow,
  target: BudgetRow,
  amountCents: number,
): { source: CoverPreview; target: CoverPreview } {
  const amount = Math.max(0, amountCents);

  const sourceAvailable = (source.available_cents ?? 0) - amount;
  const targetAvailable = (target.available_cents ?? 0) + amount;

  return {
    source: {
      limit_cents: (source.base_limit_cents ?? source.limit_cents ?? 0) +
        (source.adjustment_in_cents ?? 0) -
        (source.adjustment_out_cents ?? 0) -
        amount,
      remaining_cents: sourceAvailable - source.spent_cents,
      status: statusFromAvailable(sourceAvailable, source.spent_cents),
    },
    target: {
      limit_cents: (target.base_limit_cents ?? target.limit_cents ?? 0) +
        (target.adjustment_in_cents ?? 0) -
        (target.adjustment_out_cents ?? 0) +
        amount,
      remaining_cents: targetAvailable - target.spent_cents,
      status: statusFromAvailable(targetAvailable, target.spent_cents),
    },
  };
}

function statusFromAvailable(
  available: number,
  spent: number,
): BudgetStatusLike {
  if (available <= 0) {
    return spent > 0 ? "over" : "ok";
  }
  const percent = Math.round((spent * 100) / available);
  if (percent < 80) return "ok";
  if (percent <= 100) return "warning";
  return "over";
}
