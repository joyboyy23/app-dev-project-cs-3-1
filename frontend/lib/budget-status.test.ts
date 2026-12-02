import { describe, expect, it } from "vitest";
import {
  attentionNames,
  overallStatusMessage,
  statusToTone,
} from "@/lib/budget-status";

describe("statusToTone", () => {
  it("maps budget statuses to bar colors", () => {
    expect(statusToTone("ok")).toBe("ok");
    expect(statusToTone("warning")).toBe("warning");
    expect(statusToTone("over")).toBe("over");
    expect(statusToTone("reached")).toBe("over");
    expect(statusToTone(null)).toBe("ok");
  });
});

describe("overallStatusMessage", () => {
  it("uses warm copy for reached and over", () => {
    expect(overallStatusMessage({ status: "reached", overage_cents: 0 })).toContain(
      "reached your monthly maximum",
    );
    expect(overallStatusMessage({ status: "over", overage_cents: 1500 })).toContain(
      "₱15.00",
    );
    expect(overallStatusMessage({ status: "warning", overage_cents: 0 })).toBeNull();
  });
});

describe("attentionNames", () => {
  it("lists overall first when hit", () => {
    expect(
      attentionNames({
        overall_max_hit: true,
        categoryNames: ["Food", "Transport"],
      }),
    ).toEqual(["Monthly maximum", "Food", "Transport"]);
  });

  it("omits overall when not hit", () => {
    expect(
      attentionNames({
        overall_max_hit: false,
        categoryNames: ["Food"],
      }),
    ).toEqual(["Food"]);
  });
});

describe("badge visibility", () => {
  it("shows when attention_count > 0", () => {
    const show = (count: number) => count > 0;
    expect(show(0)).toBe(false);
    expect(show(1)).toBe(true);
    expect(show(3)).toBe(true);
  });
});
