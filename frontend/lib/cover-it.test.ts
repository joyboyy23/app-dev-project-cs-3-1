import { describe, expect, it } from "vitest";
import type { BudgetRow } from "@/lib/api/types";
import {
  clampCoverAmount,
  defaultCoverAmount,
  eligibleCoverSources,
  previewCoverMove,
  sourceRemaining,
} from "@/lib/cover-it";

function row(
  partial: Partial<BudgetRow> & { id: string; name: string },
): BudgetRow {
  return {
    category: {
      id: partial.id,
      name: partial.name,
      color: "#fff",
      icon: "food",
    },
    limit_cents: partial.limit_cents ?? 10000,
    base_limit_cents: partial.base_limit_cents ?? partial.limit_cents ?? 10000,
    adjustment_in_cents: partial.adjustment_in_cents ?? 0,
    adjustment_out_cents: partial.adjustment_out_cents ?? 0,
    rollover: false,
    carry_in_cents: partial.carry_in_cents ?? 0,
    available_cents: partial.available_cents ?? 10000,
    spent_cents: partial.spent_cents ?? 0,
    remaining_cents: partial.remaining_cents ?? 10000,
    percent: partial.percent ?? 0,
    status: partial.status ?? "ok",
    max_hit: partial.max_hit ?? false,
    overage_cents: partial.overage_cents ?? 0,
    last_month_spent_cents: 0,
  };
}

describe("cover-it math", () => {
  it("clamps amount to overage and source remaining", () => {
    expect(clampCoverAmount(5000, 3000, 4000)).toBe(3000);
    expect(clampCoverAmount(5000, 6000, 2000)).toBe(2000);
    expect(clampCoverAmount(0, 3000, 4000)).toBe(0);
    expect(defaultCoverAmount(3500, 2000)).toBe(2000);
  });

  it("sorts eligible sources by remaining and disables empty", () => {
    const rows = [
      row({ id: "a", name: "A", available_cents: 5000, spent_cents: 4000 }),
      row({ id: "b", name: "B", available_cents: 8000, spent_cents: 1000 }),
      row({ id: "c", name: "C", available_cents: 3000, spent_cents: 3000 }),
      row({
        id: "t",
        name: "Target",
        available_cents: 3000,
        spent_cents: 4000,
        overage_cents: 1000,
      }),
    ];
    const eligible = eligibleCoverSources(rows, "t");
    expect(eligible.map((r) => r.category.id)).toEqual(["b", "a"]);
    expect(sourceRemaining(rows[2]!)).toBe(0);
  });

  it("previews both sides with integer centavos", () => {
    const source = row({
      id: "s",
      name: "Transport",
      available_cents: 10000,
      spent_cents: 2000,
      base_limit_cents: 10000,
    });
    const target = row({
      id: "t",
      name: "Shopping",
      available_cents: 3000,
      spent_cents: 4500,
      base_limit_cents: 3000,
      overage_cents: 1500,
    });
    const preview = previewCoverMove(source, target, 1500);
    expect(preview.source.remaining_cents).toBe(6500);
    expect(preview.target.remaining_cents).toBe(0);
    expect(Number.isInteger(preview.source.limit_cents)).toBe(true);
    expect(Number.isInteger(preview.target.remaining_cents)).toBe(true);
  });
});
