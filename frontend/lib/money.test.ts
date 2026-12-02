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
    expect(parseToCents(".5")).toBe(50);
    expect(parseToCents(".50")).toBe(50);
  });

  it("strips thousands separators", () => {
    expect(parseToCents("1,000.5")).toBe(100050);
    expect(parseToCents("1,234,567.89")).toBe(123456789);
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

  it("rejects more than two decimal places", () => {
    expect(() => parseToCents("12.345")).toThrow();
  });

  it("handles very large values", () => {
    expect(parseToCents("99999999.99")).toBe(9999999999);
  });
});

describe("formatPeso", () => {
  it("formats cents as peso with two decimals", () => {
    expect(formatPeso(25050)).toBe("₱250.50");
    expect(formatPeso(0)).toBe("₱0.00");
    expect(formatPeso(1)).toBe("₱0.01");
    expect(formatPeso(100)).toBe("₱1.00");
  });

  it("adds thousands separators", () => {
    expect(formatPeso(125000)).toBe("₱1,250.00");
    expect(formatPeso(123456789)).toBe("₱1,234,567.89");
  });

  it("formats negative amounts", () => {
    expect(formatPeso(-25050)).toBe("-₱250.50");
    expect(formatPeso(-1)).toBe("-₱0.01");
  });

  it("rejects non-integers", () => {
    expect(() => formatPeso(1.5)).toThrow();
  });
});
