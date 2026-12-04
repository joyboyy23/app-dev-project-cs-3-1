"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import { MonthlyLimitDialog } from "@/components/MonthlyLimitDialog";
import { Modal } from "@/components/ui/Modal";
import { Button } from "@/components/ui/Button";
import { Input } from "@/components/ui/Input";
import { ApiError } from "@/lib/api/client";
import { listCategories } from "@/lib/api/categories";
import {
  createTransaction,
  deleteTransaction,
  parseQuickAdd,
  restoreTransaction,
  updateTransaction,
} from "@/lib/api/transactions";
import { budgetAlertMessage } from "@/lib/budget-messages";
import { cn } from "@/lib/cn";
import { categoryIcon } from "@/lib/icons";
import {
  mergePersistFlags,
  overallAlertToastLine,
  type LimitDetails,
} from "@/lib/limit-dialog";
import { formatPeso, parseToCents } from "@/lib/money";
import { todayInManila } from "@/lib/month";
import { rememberCategory, sortCategoriesByMru } from "@/lib/mru-categories";
import { invalidateFinanceQueries } from "@/lib/query-keys";
import {
  useTransactionSheet,
  type TransactionCreateDraft,
} from "@/lib/transaction-sheet-context";
import type { Transaction } from "@/lib/api/types";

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

function amountStringFromCents(cents: number): string {
  const whole = Math.floor(cents / 100);
  const frac = cents % 100;
  return frac === 0
    ? String(whole)
    : `${whole}.${String(frac).padStart(2, "0")}`.replace(/0$/, "");
}

export function TransactionSheetHost() {
  const { state, close } = useTransactionSheet();
  if (state.mode === "closed") return null;

  return (
    <TransactionSheet
      key={state.nonce}
      onClose={close}
      mode={state.mode === "edit" ? "edit" : "create"}
      initialType={
        state.mode === "create"
          ? (state.type ?? "expense")
          : state.transaction.type
      }
      transaction={state.mode === "edit" ? state.transaction : null}
      draft={state.mode === "create" ? state.draft : undefined}
    />
  );
}

export function TransactionSheet({
  onClose,
  mode,
  initialType,
  transaction,
  draft,
}: {
  onClose: () => void;
  mode: "create" | "edit";
  initialType: "expense" | "income";
  transaction: Transaction | null;
  draft?: TransactionCreateDraft;
}) {
  const queryClient = useQueryClient();
  const amountRef = useRef<HTMLInputElement>(null);
  const [type, setType] = useState<"expense" | "income">(
    transaction?.type ?? draft?.type ?? initialType,
  );
  const [amount, setAmount] = useState(() => {
    if (transaction) return amountStringFromCents(transaction.amount_cents);
    if (draft?.amount_cents) return amountStringFromCents(draft.amount_cents);
    return "";
  });
  const [categoryId, setCategoryId] = useState<string | null>(
    transaction?.category_id ?? draft?.category_id ?? null,
  );
  const [occurredOn, setOccurredOn] = useState(
    transaction?.occurred_on ?? draft?.occurred_on ?? todayInManila(),
  );
  const [note, setNote] = useState(transaction?.note ?? draft?.note ?? "");
  const [saving, setSaving] = useState(false);
  const [idempotencyKey] = useState(() => crypto.randomUUID());
  const [formError, setFormError] = useState<string | null>(null);
  const [limitDetails, setLimitDetails] = useState<LimitDetails | null>(null);
  const [quickText, setQuickText] = useState("");
  const [parsing, setParsing] = useState(false);
  const [persistFlags, setPersistFlags] = useState({
    allowDuplicate: false,
    acknowledgeLimit: false,
    deferOverage: false,
  });

  const { data: categories = [] } = useQuery({
    queryKey: ["categories", { include_archived: false }],
    queryFn: () => listCategories({ include_archived: false }),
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
    amountRef.current?.focus();
  }, []);

  const cents = centsFromAmountField(amount);
  const canSave = Boolean(cents && categoryId);

  const invalidate = () =>
    invalidateFinanceQueries((filters) =>
      queryClient.invalidateQueries(filters),
    );

  const persist = async (
    flags: {
      allowDuplicate?: boolean;
      acknowledgeLimit?: boolean;
      deferOverage?: boolean;
    } = {},
  ) => {
    if (!cents || !categoryId) return;
    const nextFlags = mergePersistFlags(persistFlags, flags);
    setPersistFlags(nextFlags);
    setSaving(true);
    setFormError(null);
    try {
      const body = {
        type,
        amount_cents: cents,
        category_id: categoryId,
        occurred_on: occurredOn,
        note: note.trim() || null,
        allow_duplicate: nextFlags.allowDuplicate || undefined,
        acknowledge_limit: nextFlags.acknowledgeLimit || undefined,
        defer_overage: nextFlags.deferOverage || undefined,
      };

      if (mode === "create") {
        const created = await createTransaction(body, idempotencyKey);
        rememberCategory(categoryId);
        invalidate();
        onClose();
        const catName =
          filtered.find((c) => c.id === categoryId)?.name ?? "Category";
        const base = `Added ${formatPeso(cents)} · ${catName}`;
        const budgetText = created.budget_alert
          ? ` ${budgetAlertMessage(created.budget_alert)}`
          : "";
        const overallText = created.overall_alert
          ? ` ${overallAlertToastLine(created.overall_alert)}`
          : "";
        toast(base + budgetText + overallText, {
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
        const updated = await updateTransaction(transaction.id, body);
        rememberCategory(categoryId);
        invalidate();
        onClose();
        const parts = [
          updated.budget_alert
            ? budgetAlertMessage(updated.budget_alert)
            : null,
          updated.overall_alert
            ? overallAlertToastLine(updated.overall_alert)
            : null,
        ].filter(Boolean);
        toast.success(parts.join(" ") || "Transaction updated");
      }
    } catch (err) {
      if (err instanceof ApiError && err.code === "possible_duplicate") {
        const ok = window.confirm("Possible duplicate. Add anyway?");
        if (ok) {
          setSaving(false);
          await persist({ allowDuplicate: true });
          return;
        }
      } else if (
        err instanceof ApiError &&
        err.code === "monthly_limit_reached" &&
        err.details
      ) {
        setLimitDetails(err.details as LimitDetails);
      } else if (err instanceof ApiError) {
        setFormError(err.message);
      } else {
        setFormError("Could not save transaction");
      }
    } finally {
      setSaving(false);
    }
  };

  const applyDraft = (next: {
    type: "expense" | "income";
    amount_cents: number;
    category_id: string;
    occurred_on: string;
    note: string | null;
  }) => {
    setType(next.type);
    setAmount(amountStringFromCents(next.amount_cents));
    setCategoryId(next.category_id);
    setOccurredOn(next.occurred_on);
    setNote(next.note ?? "");
    setFormError(null);
  };

  const onParseQuickAdd = async () => {
    const text = quickText.trim();
    if (!text || parsing) return;
    setParsing(true);
    setFormError(null);
    try {
      const next = await parseQuickAdd(text);
      applyDraft(next);
      toast.success("Filled from your note — review and save");
    } catch (err) {
      if (err instanceof ApiError) {
        setFormError(err.message);
      } else {
        setFormError("Could not parse that note");
      }
    } finally {
      setParsing(false);
    }
  };

  const onSave = async () => {
    if (!cents || !categoryId) return;
    if (cents > 100_000_000) {
      const ok = window.confirm("That's a big one, confirm?");
      if (!ok) return;
    }
    await persist({});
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
          await restoreTransaction(transaction.id);
          invalidate();
          toast.success("Restored");
        },
      },
    });
  };

  return (
    <Modal
      open
      onClose={onClose}
      title={mode === "edit" ? "Edit transaction" : "Add transaction"}
    >
      <div className="space-y-4">
        {mode === "create" ? (
          <div className="space-y-2 rounded-xl border border-border bg-card/40 p-3">
            <label
              className="block text-sm text-text-muted"
              htmlFor="quick-add"
            >
              Quick add
            </label>
            <div className="flex gap-2">
              <input
                id="quick-add"
                value={quickText}
                onChange={(e) => setQuickText(e.target.value)}
                onKeyDown={(e) => {
                  if (e.key === "Enter") {
                    e.preventDefault();
                    void onParseQuickAdd();
                  }
                }}
                placeholder="lunch 150 jollibee yesterday"
                className="min-w-0 flex-1 rounded-xl border border-border bg-surface px-3 py-2 text-sm text-text outline-none focus:border-primary"
                disabled={parsing}
              />
              <Button
                variant="secondary"
                size="sm"
                loading={parsing}
                disabled={!quickText.trim()}
                onClick={() => void onParseQuickAdd()}
              >
                Parse
              </Button>
            </div>
          </div>
        ) : null}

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

      {limitDetails && cents ? (
        <MonthlyLimitDialog
          details={limitDetails}
          entryCents={cents}
          onOutcome={(outcome) => {
            setLimitDetails(null);
            if (outcome === "stop") {
              setFormError("Not saved. Your maximum stays safe.");
              return;
            }
            void persist(
              outcome === "defer"
                ? { deferOverage: true, acknowledgeLimit: true }
                : { acknowledgeLimit: true },
            );
          }}
        />
      ) : null}
    </Modal>
  );
}

export { sanitizeAmountInput, centsFromAmountField };
