import { describe, expect, it } from "vitest";
import { statusToTone } from "@/lib/budget-status";

describe("statusToTone", () => {
  it("maps budget statuses to bar colors", () => {
    expect(statusToTone("ok")).toBe("ok");
    expect(statusToTone("warning")).toBe("warning");
    expect(statusToTone("over")).toBe("over");
    expect(statusToTone(null)).toBe("ok");
  });
});
