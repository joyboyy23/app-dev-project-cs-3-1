"use client";

import { useMemo, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/Button";
import { Input } from "@/components/ui/Input";
import { Modal } from "@/components/ui/Modal";
import { createAdjustment, undoAdjustment } from "@/lib/api/budgets";
import type { BudgetRow } from "@/lib/api/types";
import { statusToTone } from "@/lib/budget-status";
import { cn } from "@/lib/cn";
import {
  clampCoverAmount,
  defaultCoverAmount,
  disabledCoverSources,
  eligibleCoverSources,
  previewCoverMove,
  sourceRemaining,
} from "@/lib/cover-it";
import { categoryIcon } from "@/lib/icons";
import { formatPeso, parseToCents } from "@/lib/money";

export function CoverItSheet({
  target,
  rows,
  month,
  onClose,
  onDone,
  onRaiseLimit,
}: {
  target: BudgetRow;
  rows: BudgetRow[];
  month: string;
  onClose: () => void;
  onDone: () => Promise<void>;
  onRaiseLimit: () => void;
}) {
  const overage = target.overage_cents ?? 0;
  const eligible = useMemo(
    () => eligibleCoverSources(rows, target.category.id),
    [rows, target.category.id],
  );
  const disabled = useMemo(
    () => disabledCoverSources(rows, target.category.id),
    [rows, target.category.id],
  );

  const [sourceId, setSourceId] = useState<string | null>(
    eligible[0]?.category.id ?? null,
  );
  const source = rows.find((r) => r.category.id === sourceId) ?? null;
  const [amount, setAmount] = useState(() =>
    source
      ? String(defaultCoverAmount(overage, sourceRemaining(source)) / 100)
      : "",
  );
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const amountCents = (() => {
    try {
      return parseToCents(amount || "0");
    } catch {
      return 0;
    }
  })();

  const clamped =
    source != null
      ? clampCoverAmount(amountCents, overage, sourceRemaining(source))
      : 0;

  const preview =
    source != null ? previewCoverMove(source, target, clamped) : null;

  const selectSource = (row: BudgetRow) => {
    setSourceId(row.category.id);
    const def = defaultCoverAmount(overage, sourceRemaining(row));
    setAmount(def > 0 ? String(def / 100) : "");
    setError(null);
  };

  const confirm = async () => {
    if (!source) return;
    setError(null);
    if (clamped <= 0) {
      setError("Enter an amount greater than zero");
      return;
    }
    if (clamped !== amountCents) {
      setError(
        `Amount can’t exceed ${formatPeso(Math.min(overage, sourceRemaining(source)))}`,
      );
      return;
    }
    setSaving(true);
    try {
      const created = await createAdjustment({
        month,
        from_category_id: source.category.id,
        to_category_id: target.category.id,
        amount_cents: clamped,
      });
      await onDone();
      onClose();
      toast(
        `Moved ${formatPeso(clamped)} from ${source.category.name} to ${target.category.name}`,
        {
          duration: 10_000,
          action: {
            label: "Undo",
            onClick: async () => {
              await undoAdjustment(created.id);
              await onDone();
              toast.success("Undone");
            },
          },
        },
      );
    } catch {
      setError("Could not move budget");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open onClose={onClose} title={`Cover ${formatPeso(overage)} overage`}>
      <div className="space-y-4">
        {eligible.length === 0 ? (
          <div className="space-y-3">
            <p className="text-sm text-text-muted">
              Nothing to move right now. You can raise this month&apos;s limit
              instead.
            </p>
            <Button
              className="w-full"
              onClick={() => {
                onClose();
                onRaiseLimit();
              }}
            >
              Raise limit
            </Button>
            <Button variant="secondary" className="w-full" onClick={onClose}>
              Cancel
            </Button>
          </div>
        ) : (
          <>
            <div className="space-y-2">
              <p className="text-sm font-medium text-text">Move from</p>
              {[...eligible, ...disabled].map((row) => {
                const left = sourceRemaining(row);
                const Icon = categoryIcon(row.category.icon);
                const isDisabled = left <= 0;
                const selected = sourceId === row.category.id;
                return (
                  <button
                    key={row.category.id}
                    type="button"
                    disabled={isDisabled}
                    onClick={() => selectSource(row)}
                    className={cn(
                      "flex w-full items-center gap-3 rounded-xl border px-3 py-2.5 text-left",
                      selected
                        ? "border-primary/40 bg-primary-soft"
                        : "border-border bg-surface",
                      isDisabled && "opacity-40",
                    )}
                  >
                    <div
                      className="flex h-9 w-9 items-center justify-center rounded-xl"
                      style={{
                        backgroundColor: `${row.category.color}22`,
                        color: row.category.color,
                      }}
                    >
                      <Icon className="h-4 w-4" />
                    </div>
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-medium text-text">
                        {row.category.name}
                      </p>
                      <p className="text-xs text-text-muted">
                        {formatPeso(left)} left
                      </p>
                    </div>
                  </button>
                );
              })}
            </div>

            {source ? (
              <>
                <Input
                  label="Amount"
                  value={amount}
                  onChange={(e) =>
                    setAmount(e.target.value.replace(/[^\d.,]/g, ""))
                  }
                  placeholder="0.00"
                  error={error ?? undefined}
                />
                {preview ? (
                  <div className="grid gap-2 rounded-xl border border-border bg-surface p-3 text-sm">
                    <PreviewLine
                      label={source.category.name}
                      beforeRemaining={sourceRemaining(source)}
                      after={preview.source}
                    />
                    <PreviewLine
                      label={target.category.name}
                      beforeRemaining={
                        (target.available_cents ?? 0) - target.spent_cents
                      }
                      after={preview.target}
                    />
                  </div>
                ) : null}
                <Button
                  className="w-full"
                  loading={saving}
                  onClick={() => void confirm()}
                >
                  Move {formatPeso(clamped)}
                </Button>
              </>
            ) : null}
            <Button variant="secondary" className="w-full" onClick={onClose}>
              Cancel
            </Button>
          </>
        )}
      </div>
    </Modal>
  );
}

function PreviewLine({
  label,
  beforeRemaining,
  after,
}: {
  label: string;
  beforeRemaining: number;
  after: {
    limit_cents: number;
    remaining_cents: number;
    status: "ok" | "warning" | "over" | "reached" | null | undefined;
  };
}) {
  const tone = statusToTone(after.status);
  const toneClass =
    tone === "over"
      ? "text-expense"
      : tone === "warning"
        ? "text-amber"
        : "text-primary";
  return (
    <div className="flex items-center justify-between gap-2">
      <span className="text-text-muted">{label}</span>
      <span className={toneClass}>
        {formatPeso(beforeRemaining)} → {formatPeso(after.remaining_cents)} ·
        limit {formatPeso(after.limit_cents)}
      </span>
    </div>
  );
}
