"use client";

import { useState } from "react";
import { toast } from "sonner";
import { MaxHitWarning } from "@/components/MaxHitWarning";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { Input } from "@/components/ui/Input";
import { ProgressBar } from "@/components/ui/ProgressBar";
import {
  deferOverallBudget,
  deleteOverallBudget,
  undoDeferral,
  upsertOverallBudget,
} from "@/lib/api/budgets";
import type { OverallBudget } from "@/lib/api/types";
import {
  overallStatusMessage,
  statusToTone,
} from "@/lib/budget-status";
import { cn } from "@/lib/cn";
import { nextMonthPreviewCopy } from "@/lib/limit-dialog";
import { formatMonthLabel } from "@/lib/month";
import { formatPeso, parseToCents } from "@/lib/money";

function limitToInput(cents: number | null): string {
  if (cents == null) return "";
  const whole = Math.floor(cents / 100);
  const frac = cents % 100;
  return frac === 0
    ? String(whole)
    : `${whole}.${String(frac).padStart(2, "0")}`.replace(/0$/, "");
}

export function OverallBudgetCard({
  overall,
  month,
  onChanged,
}: {
  overall: OverallBudget;
  month: string;
  onChanged: () => Promise<void>;
}) {
  const [editing, setEditing] = useState(false);
  const [limit, setLimit] = useState(limitToInput(overall.limit_cents));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [confirmDefer, setConfirmDefer] = useState(false);

  const hasLimit = overall.base_limit_cents !== null;
  const warm = overallStatusMessage({
    status: overall.status,
    overage_cents: overall.overage_cents,
  });

  const save = async () => {
    setError(null);
    let cents: number;
    try {
      cents = parseToCents(limit || "0");
    } catch {
      setError("Enter a valid amount");
      return;
    }
    setSaving(true);
    try {
      await upsertOverallBudget(month, cents);
      toast.success("Monthly maximum saved");
      setEditing(false);
      await onChanged();
    } catch {
      setError("Could not save maximum");
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    setSaving(true);
    try {
      await deleteOverallBudget(month);
      toast.success("Monthly maximum removed");
      setEditing(false);
      await onChanged();
    } catch {
      setError("Could not remove maximum");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Card
      id="overall-budget-card"
      className={cn(
        "space-y-3",
        overall.max_hit &&
          "border-expense/50 shadow-[0_0_20px_rgba(255,92,122,0.12)]",
      )}
    >
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-xs font-semibold tracking-wide text-text-muted uppercase">
            Monthly maximum
          </p>
          {hasLimit ? (
            <p className="mt-1 text-sm text-text-muted">
              {formatPeso(overall.spent_cents)} /{" "}
              {formatPeso(overall.available_cents ?? 0)}
            </p>
          ) : (
            <p className="mt-1 text-sm text-text-muted">No monthly maximum</p>
          )}
        </div>
        {overall.max_hit ? <MaxHitWarning /> : null}
      </div>

      {hasLimit ? (
        <>
          <ProgressBar
            percent={overall.percent ?? 0}
            status={statusToTone(overall.status)}
          />
          <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
            <span
              className={
                (overall.remaining_cents ?? 0) < 0
                  ? "text-expense"
                  : "text-text-muted"
              }
            >
              {(overall.remaining_cents ?? 0) < 0
                ? `over by ${formatPeso(Math.abs(overall.remaining_cents ?? 0))}`
                : `${formatPeso(overall.remaining_cents ?? 0)} left`}
            </span>
            <Button
              variant="ghost"
              className="h-auto px-2 py-1 text-sm"
              onClick={() => {
                setLimit(limitToInput(overall.limit_cents));
                setEditing((v) => !v);
              }}
            >
              {editing ? "Cancel" : "Edit"}
            </Button>
          </div>
          {overall.deferred_in_cents > 0 ? (
            <p className="text-sm text-amber">
              {formatPeso(overall.deferred_in_cents)} moved from last month
            </p>
          ) : null}
          {overall.category_limits_total_cents > 0 ? (
            <p className="text-sm text-text-muted">
              Your category limits add up to{" "}
              {formatPeso(overall.category_limits_total_cents)}
            </p>
          ) : null}
          {warm ? <p className="text-sm text-text-muted">{warm}</p> : null}

          {overall.deferred_in_cents > 0 && overall.deferrals_in[0] ? (
            <p className="rounded-xl border border-amber/30 bg-amber/10 px-3 py-2 text-sm text-amber">
              {formatPeso(overall.deferred_in_cents)} was moved from{" "}
              {formatMonthLabel(overall.deferrals_in[0].from_month)}. Your
              maximum this month is {formatPeso(overall.available_cents ?? 0)}.
            </p>
          ) : null}

          {overall.deferrals_out.map((d) => (
            <p
              key={d.id}
              className="flex flex-wrap items-center gap-2 text-sm text-text-muted"
            >
              <span>
                {formatPeso(d.amount_cents)} moved to next month
              </span>
              <button
                type="button"
                className="text-primary underline-offset-2 hover:underline"
                onClick={() => {
                  void (async () => {
                    await undoDeferral(d.id);
                    toast.success("Deferral undone");
                    await onChanged();
                  })();
                }}
              >
                Undo
              </button>
            </p>
          ))}

          {overall.can_defer ? (
            <div className="space-y-2 border-t border-border pt-3">
              {!confirmDefer ? (
                <div className="flex flex-wrap gap-2">
                  <Button
                    variant="danger"
                    onClick={() => setConfirmDefer(true)}
                  >
                    Move {formatPeso(overall.deferrable_cents)} to next month
                  </Button>
                  <Button
                    variant="ghost"
                    onClick={() => {
                      setEditing(true);
                      setLimit(limitToInput(overall.limit_cents));
                    }}
                  >
                    Raise limit
                  </Button>
                </div>
              ) : (
                <div className="space-y-2 rounded-xl border border-expense/30 bg-expense-soft p-3">
                  <p className="text-sm text-text-muted">
                    {nextMonthPreviewCopy(
                      overall.deferrable_cents,
                      overall.next_month_available_preview_cents,
                    )}
                  </p>
                  <div className="flex flex-wrap gap-2">
                    <Button
                      variant="danger"
                      loading={saving}
                      onClick={() => {
                        void (async () => {
                          setSaving(true);
                          try {
                            await deferOverallBudget(month);
                            toast.success(
                              `${formatPeso(overall.deferrable_cents)} moved to next month`,
                            );
                            setConfirmDefer(false);
                            await onChanged();
                          } catch {
                            setError("Could not move overage");
                          } finally {
                            setSaving(false);
                          }
                        })();
                      }}
                    >
                      Confirm move
                    </Button>
                    <Button
                      variant="secondary"
                      onClick={() => setConfirmDefer(false)}
                    >
                      Cancel
                    </Button>
                  </div>
                </div>
              )}
            </div>
          ) : null}
        </>
      ) : (
        <Button
          variant="secondary"
          onClick={() => {
            setEditing(true);
            setLimit("");
          }}
        >
          Set a maximum
        </Button>
      )}

      {editing ? (
        <div className="space-y-3 border-t border-border pt-3">
          <Input
            label="Monthly maximum"
            value={limit}
            onChange={(e) => setLimit(e.target.value.replace(/[^\d.,]/g, ""))}
            placeholder="0.00"
            error={error ?? undefined}
          />
          <div className="flex flex-wrap gap-2">
            <Button loading={saving} onClick={() => void save()}>
              Save
            </Button>
            {hasLimit ? (
              <Button variant="ghost" onClick={() => void remove()}>
                Remove
              </Button>
            ) : null}
          </div>
        </div>
      ) : null}
    </Card>
  );
}
