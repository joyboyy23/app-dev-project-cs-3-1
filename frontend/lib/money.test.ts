import { describe, expect, it } from "vitest";
import { formatPeso, parseToCents } from "./money";

describe("parseToCents", () => {
  it("parses whole pesos", () => {
    expect(parseToCents("250")).toBe(25000);
    expect(parseToCents("0")).toBe(0);
  });

  it("parses pesos with cents via string math", () => {
    expect(parseToCents("250.50")).toBe(25050);
    expect(parseToCents("250.5")).toBe(25050);
    expect(parseToCents("0.01")).toBe(1);
    expect(parseToCents(".50")).toBe(50);
  });

  it("handles negative amounts", () => {
    expect(parseToCents("-250.50")).toBe(-25050);
    expect(parseToCents("-12")).toBe(-1200);
  });

  it("trims whitespace", () => {
    expect(parseToCents("  99.99  ")).toBe(9999);
  });

  it("rejects empty input", () => {
    expect(() => parseToCents("")).toThrow();
    expect(() => parseToCents("   ")).toThrow();
  });
});

describe("formatPeso", () => {
  it("formats cents as peso", () => {
    expect(formatPeso(25050)).toBe("₱250.50");
    expect(formatPeso(0)).toBe("₱0.00");
    expect(formatPeso(1)).toBe("₱0.01");
    expect(formatPeso(100)).toBe("₱1.00");
  });

  it("formats negative amounts", () => {
    expect(formatPeso(-25050)).toBe("-₱250.50");
    expect(formatPeso(-1)).toBe("-₱0.01");
  });

  it("rejects non-integers", () => {
    expect(() => formatPeso(1.5)).toThrow();
  });
});
