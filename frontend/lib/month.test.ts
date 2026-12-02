import { describe, expect, it } from "vitest";
import {
  addMonths,
  currentMonth,
  formatMonthLabel,
  monthBounds,
  todayInManila,
} from "./month";

describe("month helpers", () => {
  it("formats month labels", () => {
    expect(formatMonthLabel("2026-12")).toBe("December 2026");
    expect(formatMonthLabel("2026-01")).toBe("January 2026");
  });

  it("adds and subtracts months across year boundaries", () => {
    expect(addMonths("2026-12", 1)).toBe("2027-01");
    expect(addMonths("2026-01", -1)).toBe("2025-12");
    expect(addMonths("2026-03", 0)).toBe("2026-03");
  });

  it("returns inclusive start and exclusive next-month bounds", () => {
    expect(monthBounds("2026-02")).toEqual({
      start: "2026-02-01",
      endExclusive: "2026-03-01",
    });
  });

  it("returns YYYY-MM and YYYY-MM-DD shaped values for Manila", () => {
    expect(currentMonth()).toMatch(/^\d{4}-\d{2}$/);
    expect(todayInManila()).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it("rejects invalid months", () => {
    expect(() => formatMonthLabel("2026-13")).toThrow();
    expect(() => addMonths("nope", 1)).toThrow();
  });
});
