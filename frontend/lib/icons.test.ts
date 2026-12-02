import { describe, expect, it } from "vitest";
import { canArchiveCategory, categoryIcon } from "@/lib/icons";
import { Circle } from "lucide-react";

describe("canArchiveCategory", () => {
  it("blocks archiving expense Others", () => {
    expect(
      canArchiveCategory({ type: "expense", name: "Others" }),
    ).toBe(false);
  });

  it("allows other categories", () => {
    expect(canArchiveCategory({ type: "expense", name: "Food" })).toBe(true);
    expect(
      canArchiveCategory({ type: "income", name: "Others" }),
    ).toBe(true);
  });
});

describe("categoryIcon", () => {
  it("falls back to Circle", () => {
    expect(categoryIcon("unknown-icon")).toBe(Circle);
    expect(categoryIcon(null)).toBe(Circle);
  });
});
