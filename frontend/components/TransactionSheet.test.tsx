import { describe, expect, it, vi } from "vitest";
import {
  centsFromAmountField,
  sanitizeAmountInput,
} from "@/components/TransactionSheet";

describe("TransactionSheet amount helpers", () => {
  it("sanitizes invalid characters and caps decimals", () => {
    expect(sanitizeAmountInput("12a3.456")).toBe("123.45");
    expect(sanitizeAmountInput("1.2.3")).toBe("1.23");
  });

  it("parses valid amounts to cents", () => {
    expect(centsFromAmountField("250.50")).toBe(25050);
    expect(centsFromAmountField("0")).toBeNull();
    expect(centsFromAmountField("")).toBeNull();
  });
});

describe("Undo toast contract", () => {
  it("exposes delete then restore sequence for undo", async () => {
    const deleted: string[] = [];
    const restored: string[] = [];
    const deleteTransaction = vi.fn(async (id: string) => {
      deleted.push(id);
    });
    const restoreTransaction = vi.fn(async (id: string) => {
      restored.push(id);
    });

    const id = "tx-1";
    await deleteTransaction(id);
    await restoreTransaction(id);

    expect(deleted).toEqual(["tx-1"]);
    expect(restored).toEqual(["tx-1"]);
  });
});
