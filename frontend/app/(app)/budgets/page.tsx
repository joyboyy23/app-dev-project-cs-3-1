"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { toast } from "sonner";
import { MonthSwitcher } from "@/components/MonthSwitcher";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/EmptyState";
import { Input } from "@/components/ui/Input";
import { Modal } from "@/components/ui/Modal";
import { ProgressBar } from "@/components/ui/ProgressBar";
import { Skeleton } from "@/components/ui/Skeleton";
import {
  deleteBudget,
  listBudgets,
  upsertBudget,
} from "@/lib/api/budgets";
import type { BudgetRow } from "@/lib/api/types";
import { budgetStatusMessage } from "@/lib/budget-messages";
import { statusToTone } from "@/lib/budget-status";
import { categoryIcon } from "@/lib/icons";
import { formatPeso, parseToCents } from "@/lib/money";
import { useMonthParam } from "@/lib/use-month-param";

function limitToInput(cents: number | null): string {
  if (cents == null) return "";
  const whole = Math.floor(cents / 100);
  const frac = cents % 100;
  return frac === 0
    ? String(whole)
    : `${whole}.${String(frac).padStart(2, "0")}`.replace(/0$/, "");
}

export default function BudgetsPage() {
  const { month, setMonth } = useMonthParam();
  const queryClient = useQueryClient();
  const [editing, setEditing] = useState<BudgetRow | null>(null);

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ["budgets", month],
    queryFn: async () => (await listBudgets(month)).items,
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-text">Budgets</h1>
          <p className="mt-1 text-sm text-text-muted">
            Gentle limits for the month ahead.
          </p>
        </div>
        <MonthSwitcher month={month} onChange={setMonth} />
      </div>

      {isLoading ? (
        <div className="space-y-3">
          <Skeleton className="h-28 w-full" />
          <Skeleton className="h-28 w-full" />
        </div>
      ) : isError ? (
        <EmptyState
          title="Couldn’t load budgets"
          action={
            <Button variant="secondary" onClick={() => refetch()}>
              Retry
            </Button>
          }
        />
      ) : (data?.length ?? 0) === 0 ? (
        <EmptyState title="No expense categories yet" />
      ) : (
        <div className="space-y-3">
          {data!.map((row) => {
            const Icon = categoryIcon(row.category.icon);
            const hasLimit = row.limit_cents !== null;
            const warm = budgetStatusMessage({
              name: row.category.name,
              status: row.status,
              percent: row.percent,
              remaining_cents: row.remaining_cents,
            });
            return (
              <button
                key={row.category.id}
                type="button"
                onClick={() => setEditing(row)}
                className="w-full text-left"
              >
                <Card className="space-y-3">
                  <div className="flex items-center gap-3">
                    <div
                      className="flex h-10 w-10 items-center justify-center rounded-xl"
                      style={{
                        backgroundColor: `${row.category.color}22`,
                        color: row.category.color,
                      }}
                    >
                      <Icon className="h-5 w-5" />
                    </div>
                    <div className="min-w-0 flex-1">
                      <p className="font-medium text-text">
                        {row.category.name}
                      </p>
                      {hasLimit ? (
                        <p className="text-sm text-text-muted">
                          {formatPeso(row.spent_cents)} /{" "}
                          {formatPeso(row.available_cents ?? 0)}
                        </p>
                      ) : (
                        <p className="text-sm text-text-muted">No limit</p>
                      )}
                    </div>
                    {!hasLimit ? (
                      <span className="text-sm text-primary">Set a limit</span>
                    ) : (
                      <span
                        className={
                          (row.remaining_cents ?? 0) < 0
                            ? "text-sm text-expense"
                            : "text-sm text-text-muted"
                        }
                      >
                        {(row.remaining_cents ?? 0) < 0
                          ? `over by ${formatPeso(Math.abs(row.remaining_cents ?? 0))}`
                          : `${formatPeso(row.remaining_cents ?? 0)} left`}
                      </span>
                    )}
                  </div>
                  {hasLimit ? (
                    <ProgressBar
                      percent={row.percent ?? 0}
                      status={statusToTone(row.status)}
                    />
                  ) : null}
                  {row.carry_in_cents > 0 ? (
                    <p className="text-sm text-primary">
                      +{formatPeso(row.carry_in_cents)} rolled over
                    </p>
                  ) : null}
                  {warm ? (
                    <p className="text-sm text-text-muted">{warm}</p>
                  ) : null}
                </Card>
              </button>
            );
          })}
        </div>
      )}

      {editing ? (
        <BudgetEditSheet
          key={`${editing.category.id}-${month}`}
          row={editing}
          month={month}
          onClose={() => setEditing(null)}
          onSaved={async () => {
            await queryClient.invalidateQueries({ queryKey: ["budgets"] });
            await queryClient.invalidateQueries({ queryKey: ["dashboard"] });
            setEditing(null);
          }}
        />
      ) : null}
    </div>
  );
}

function BudgetEditSheet({
  row,
  month,
  onClose,
  onSaved,
}: {
  row: BudgetRow;
  month: string;
  onClose: () => void;
  onSaved: () => Promise<void>;
}) {
  const [limit, setLimit] = useState(limitToInput(row.limit_cents));
  const [rollover, setRollover] = useState(row.rollover);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const save = async () => {
    setError(null);
    let cents: number;
    try {
      cents = parseToCents(limit || "0");
    } catch {
      setError("Enter a valid amount");
      return;
    }
    if (cents < 0) {
      setError("Limit can’t be negative");
      return;
    }
    setSaving(true);
    try {
      await upsertBudget(row.category.id, month, {
        limit_cents: cents,
        rollover,
      });
      toast.success("Budget saved");
      await onSaved();
    } catch {
      setError("Could not save budget");
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    setSaving(true);
    try {
      await deleteBudget(row.category.id, month);
      toast.success("Limit removed");
      await onSaved();
    } catch {
      setError("Could not remove limit");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open onClose={onClose} title={`Budget · ${row.category.name}`}>
      <div className="space-y-4">
        <Input
          label="Monthly limit"
          value={limit}
          onChange={(e) => setLimit(e.target.value.replace(/[^\d.,]/g, ""))}
          placeholder="0.00"
          hint={`Last month you spent ${formatPeso(row.last_month_spent_cents)}`}
          error={error ?? undefined}
        />
        <label className="flex items-start gap-3 rounded-xl border border-border bg-surface p-3">
          <input
            type="checkbox"
            checked={rollover}
            onChange={(e) => setRollover(e.target.checked)}
            className="mt-1"
          />
          <span>
            <span className="block text-sm font-medium text-text">
              Roll over unspent
            </span>
            <span className="mt-0.5 block text-sm text-text-muted">
              Carry what&apos;s left into next month.
            </span>
          </span>
        </label>
        <Button className="w-full" loading={saving} onClick={() => void save()}>
          Save
        </Button>
        {row.limit_cents !== null ? (
          <Button
            variant="ghost"
            className="w-full"
            onClick={() => void remove()}
          >
            Remove limit
          </Button>
        ) : null}
        <Button variant="secondary" className="w-full" onClick={onClose}>
          Cancel
        </Button>
      </div>
    </Modal>
  );
}

export { limitToInput };
