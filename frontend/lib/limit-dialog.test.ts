import { describe, expect, it } from "vitest";
import {
  limitDialogTitle,
  mergePersistFlags,
  nextMonthPreviewCopy,
  nextMonthPreviewWarning,
  overallAlertToastLine,
  type LimitDetails,
} from "@/lib/limit-dialog";

const base: LimitDetails = {
  month: "2026-03",
  limit_cents: 10000,
  available_cents: 10000,
  spent_before_cents: 9000,
  spent_after_cents: 11000,
  overage_after_cents: 1000,
  can_defer: true,
  next_month_available_preview_cents: 9000,
};

describe("limit dialog logic", () => {
  it("titles crossing vs already at max", () => {
    expect(limitDialogTitle(base)).toBe("This goes over your monthly maximum");
    expect(
      limitDialogTitle({ ...base, spent_before_cents: 10000 }),
    ).toBe("You've hit your monthly maximum");
  });

  it("warns when next month preview is zero or negative", () => {
    expect(nextMonthPreviewWarning(0)).toContain("already at its maximum");
    expect(nextMonthPreviewWarning(-500)).toContain("already at its maximum");
    expect(nextMonthPreviewWarning(5000)).toBeNull();
    expect(nextMonthPreviewCopy(1000, 9000)).toContain("₱90.00");
    expect(nextMonthPreviewCopy(1000, 0)).toContain("already at its maximum");
  });

  it("merges duplicate and limit flags", () => {
    expect(
      mergePersistFlags(
        { allowDuplicate: true },
        { deferOverage: true },
      ),
    ).toEqual({
      allowDuplicate: true,
      acknowledgeLimit: true,
      deferOverage: true,
    });
  });

  it("builds overall alert toast lines", () => {
    expect(
      overallAlertToastLine({ status: "warning", percent: 85 }),
    ).toContain("85%");
    expect(
      overallAlertToastLine({
        status: "over",
        percent: 110,
        deferred_created: true,
        deferred_amount_cents: 1000,
      }),
    ).toContain("₱10.00 moved to next month");
  });
});
