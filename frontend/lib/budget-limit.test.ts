import { describe, expect, it } from "vitest";
import { parseToCents } from "@/lib/money";

describe("budget limit input", () => {
  it("parses peso strings into non-negative centavos", () => {
    expect(parseToCents("1000")).toBe(100000);
    expect(parseToCents("250.50")).toBe(25050);
    expect(parseToCents("0")).toBe(0);
  });
});
