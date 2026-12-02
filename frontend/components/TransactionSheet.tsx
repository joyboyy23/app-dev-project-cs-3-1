"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import { Modal } from "@/components/ui/Modal";
import { Button } from "@/components/ui/Button";
import { Input } from "@/components/ui/Input";
import { ApiError } from "@/lib/api/client";
import { listCategories } from "@/lib/api/categories";
import {
  createTransaction,
  deleteTransaction,
  updateTransaction,
} from "@/lib/api/transactions";
import { budgetAlertMessage } from "@/lib/budget-messages";
import { cn } from "@/lib/cn";
import { categoryIcon } from "@/lib/icons";
import { formatPeso, parseToCents } from "@/lib/money";
import { todayInManila } from "@/lib/month";
import { rememberCategory, sortCategoriesByMru } from "@/lib/mru-categories";
import { invalidateFinanceQueries } from "@/lib/query-keys";
import { useTransactionSheet } from "@/lib/transaction-sheet-context";

function sanitizeAmountInput(raw: string): string {
  let cleaned = raw.replace(/[^\d.]/g, "");
  const firstDot = cleaned.indexOf(".");
  if (firstDot !== -1) {
    cleaned =
      cleaned.slice(0, firstDot + 1) +
      cleaned.slice(firstDot + 1).replace(/\./g, "");
    const [w, f = ""] = cleaned.split(".");
    cleaned = `${w}.${f.slice(0, 2)}`;
  }
  return cleaned;
}

function centsFromAmountField(amount: string): number | null {
  try {
    const cents = parseToCents(amount || "0");
    return cents > 0 ? cents : null;
  } catch {
    return null;
  }
}

export function TransactionSheetHost() {
  const { state, close } = useTransactionSheet();
  const open = state.mode !== "closed";
  return (
    <TransactionSheet
      open={open}
      onClose={close}
      mode={state.mode === "edit" ? "edit" : "create"}
      initialType={
        state.mode === "create"
          ? state.type ?? "expense"
          : state.mode === "edit"
            ? state.transaction.type
            : "expense"
      }
      transaction={state.mode === "edit" ? state.transaction : null}
    />
  );
}

export function TransactionSheet({
  open,
  onClose,
  mode,
  initialType,
  transaction,
}: {
  open: boolean;
  onClose: () => void;
  mode: "create" | "edit";
  initialType: "expense" | "income";
  transaction: {
    id: string;
    type: "expense" | "income";
    amount_cents: number;
    category_id: string;
    occurred_on: string;
    note: string | null;
  } | null;
}) {
  const queryClient = useQueryClient();
  const amountRef = useRef<HTMLInputElement>(null);
  const [type, setType] = useState<"expense" | "income">(initialType);
  const [amount, setAmount] = useState("");
  const [categoryId, setCategoryId] = useState<string | null>(null);
  const [occurredOn, setOccurredOn] = useState(todayInManila());
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);
  const [idempotencyKey, setIdempotencyKey] = useState("");
  const [formError, setFormError] = useState<string | null>(null);

  const { data: categories = [] } = useQuery({
    queryKey: ["categories", { include_archived: false }],
    queryFn: () => listCategories({ include_archived: false }),
    enabled: open,
  });

  const filtered = useMemo(
    () =>
      sortCategoriesByMru(
        categories.filter((c) => c.type === type && !c.archived_at),
        type,
      ),
    [categories, type],
  );

  useEffect(() => {
    if (!open) return;
    setIdempotencyKey(crypto.randomUUID());
    setFormError(null);
    if (mode === "edit" && transaction) {
      setType(transaction.type);
      const whole = Math.floor(transaction.amount_cents / 100);
      const frac = transaction.amount_cents % 100;
      setAmount(
        frac === 0
          ? String(whole)
          : `${whole}.${String(frac).padStart(2, "0")}`.replace(/0$/, ""),
      );
      setCategoryId(transaction.category_id);
      setOccurredOn(transaction.occurred_on);
      setNote(transaction.note ?? "");
    } else {
      setType(initialType);
      setAmount("");
      setCategoryId(null);
      setOccurredOn(todayInManila());
      setNote("");
    }
    const t = window.setTimeout(() => amountRef.current?.focus(), 50);
    return () => window.clearTimeout(t);
  }, [open, mode, transaction, initialType]);

  const cents = centsFromAmountField(amount);
  const canSave = Boolean(cents && categoryId);

  const invalidate = () =>
    invalidateFinanceQueries((filters) =>
      queryClient.invalidateQueries(filters),
    );

  const persist = async (allowDuplicate = false) => {
    if (!cents || !categoryId) return;
    setSaving(true);
    setFormError(null);
    try {
      if (mode === "create") {
        const created = await createTransaction(
          {
            type,
            amount_cents: cents,
            category_id: categoryId,
            occurred_on: occurredOn,
            note: note.trim() || null,
            allow_duplicate: allowDuplicate || undefined,
          },
          idempotencyKey,
        );
        rememberCategory(categoryId);
        invalidate();
        onClose();
        const catName =
          filtered.find((c) => c.id === categoryId)?.name ?? "Category";
        const base = `Added ${formatPeso(cents)} · ${catName}`;
        const alertText = created.budget_alert
          ? ` ${budgetAlertMessage(created.budget_alert)}`
          : "";
        toast(base + alertText, {
          duration: 10_000,
          action: {
            label: "Undo",
            onClick: async () => {
              await deleteTransaction(created.id);
              invalidate();
              toast.success("Undone");
            },
          },
        });
      } else if (transaction) {
        const updated = await updateTransaction(transaction.id, {
          type,
          amount_cents: cents,
          category_id: categoryId,
          occurred_on: occurredOn,
          note: note.trim() || null,
        });
        rememberCategory(categoryId);
        invalidate();
        onClose();
        const alertText = updated.budget_alert
          ? budgetAlertMessage(updated.budget_alert)
          : null;
        toast.success(alertText ?? "Transaction updated");
      }
    } catch (err) {
      if (err instanceof ApiError && err.code === "possible_duplicate") {
        const ok = window.confirm("Possible duplicate. Add anyway?");
        if (ok) {
          setSaving(false);
          await persist(true);
          return;
        }
      } else if (err instanceof ApiError) {
        setFormError(err.message);
      } else {
        setFormError("Could not save transaction");
      }
    } finally {
      setSaving(false);
    }
  };

  const onSave = async () => {
    if (!cents || !categoryId) return;
    if (cents > 100_000_000) {
      const ok = window.confirm("That's a big one, confirm?");
      if (!ok) return;
    }
    await persist(false);
  };

  const onDelete = async () => {
    if (!transaction) return;
    const ok = window.confirm("Delete this transaction?");
    if (!ok) return;
    await deleteTransaction(transaction.id);
    invalidate();
    onClose();
    toast("Transaction deleted", {
      duration: 10_000,
      action: {
        label: "Undo",
        onClick: async () => {
          const { restoreTransaction } = await import("@/lib/api/transactions");
          await restoreTransaction(transaction.id);
          invalidate();
          toast.success("Restored");
        },
      },
    });
  };

  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Enter" && (e.metaKey || e.ctrlKey || e.target instanceof HTMLInputElement)) {
        if (e.key === "Enter" && !(e.target instanceof HTMLTextAreaElement)) {
          if (canSave && !saving) {
            e.preventDefault();
            void onSave();
          }
        }
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, canSave, saving, amount, categoryId, type, occurredOn, note]);

  return (
    <Modal
      open={open}
      onClose={onClose}
      title={mode === "edit" ? "Edit transaction" : "Add transaction"}
    >
      <div className="space-y-4">
        <div className="flex gap-2">
          {(["expense", "income"] as const).map((t) => (
            <button
              key={t}
              type="button"
              onClick={() => {
                setType(t);
                setCategoryId(null);
              }}
              className={cn(
                "flex-1 rounded-xl border px-3 py-2 text-sm capitalize",
                type === t
                  ? t === "expense"
                    ? "border-expense/40 bg-expense-soft text-expense"
                    : "border-primary/40 bg-primary-soft text-primary"
                  : "border-border text-text-muted",
              )}
            >
              {t}
            </button>
          ))}
        </div>

        <div>
          <label className="mb-1.5 block text-sm text-text-muted" htmlFor="amount">
            Amount
          </label>
          <input
            ref={amountRef}
            id="amount"
            inputMode="decimal"
            value={amount}
            onChange={(e) => setAmount(sanitizeAmountInput(e.target.value))}
            placeholder="0.00"
            className="w-full rounded-xl border border-border bg-surface px-3 py-4 text-3xl font-semibold text-text outline-none focus:border-primary"
          />
        </div>

        <div>
          <p className="mb-1.5 text-sm text-text-muted">Category</p>
          <div className="flex flex-wrap gap-2">
            {filtered.map((c) => {
              const Icon = categoryIcon(c.icon);
              const active = categoryId === c.id;
              return (
                <button
                  key={c.id}
                  type="button"
                  onClick={() => setCategoryId(c.id)}
                  className={cn(
                    "inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-sm",
                    active
                      ? "border-primary bg-primary-soft text-primary"
                      : "border-border text-text-muted",
                  )}
                >
                  <span
                    className="flex h-5 w-5 items-center justify-center rounded-full"
                    style={{ backgroundColor: `${c.color}33`, color: c.color }}
                  >
                    <Icon className="h-3 w-3" />
                  </span>
                  {c.name}
                </button>
              );
            })}
          </div>
        </div>

        <Input
          label="Date"
          type="date"
          value={occurredOn}
          onChange={(e) => setOccurredOn(e.target.value)}
        />

        <div>
          <Input
            label="Note"
            value={note}
            maxLength={200}
            onChange={(e) => setNote(e.target.value.slice(0, 200))}
            placeholder="Optional"
          />
          <p className="mt-1 text-right text-xs text-text-muted">
            {note.length}/200
          </p>
        </div>

        {formError ? (
          <p className="text-sm text-expense" role="alert">
            {formError}
          </p>
        ) : null}

        <Button
          className="w-full"
          disabled={!canSave}
          loading={saving}
          onClick={() => void onSave()}
        >
          Save
        </Button>

        {mode === "edit" ? (
          <Button
            variant="danger"
            className="w-full"
            onClick={() => void onDelete()}
          >
            Delete
          </Button>
        ) : null}
      </div>
    </Modal>
  );
}

export { sanitizeAmountInput, centsFromAmountField };
