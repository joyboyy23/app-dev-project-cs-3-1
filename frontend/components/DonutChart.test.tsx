import { describe, expect, it } from "vitest";
import { buildDonutSlices } from "@/components/DonutChart";

describe("buildDonutSlices", () => {
  it("builds percentages that sum to 100 for non-empty data", () => {
    const slices = buildDonutSlices([
      { id: "1", name: "Food", color: "#f00", amount_cents: 5000, percent: 50 },
      { id: "2", name: "Bills", color: "#0f0", amount_cents: 3000, percent: 30 },
      { id: null, name: "Others", color: "#00f", amount_cents: 2000, percent: 20 },
    ]);
    const totalDash = slices.reduce((s, x) => s + x.dash, 0);
    expect(Math.round(totalDash)).toBe(100);
  });

  it("handles zero income / empty spend without NaN", () => {
    const slices = buildDonutSlices([]);
    expect(slices).toEqual([]);
    const zero = buildDonutSlices([
      { id: "1", name: "Food", color: "#f00", amount_cents: 0, percent: 0 },
    ]);
    expect(zero[0].dash).toBe(0);
  });
});
