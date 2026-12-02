"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useRef, useState } from "react";
import { toast } from "sonner";
import { CoverItSheet } from "@/components/CoverItSheet";
import { MaxHitWarning } from "@/components/MaxHitWarning";
import { MonthSwitcher } from "@/components/MonthSwitcher";
import { OverallBudgetCard } from "@/components/OverallBudgetCard";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/EmptyState";
import { Input } from "@/components/ui/Input";
import { Modal } from "@/components/ui/Modal";
import { ProgressBar } from "@/components/ui/ProgressBar";
import { Skeleton } from "@/components/ui/Skeleton";
import {
  deleteBudget,
  fetchBudgetSummary,
  fetchOverallBudget,
  listAdjustments,
  listBudgets,
  undoAdjustment,
  upsertBudget,
} from "@/lib/api/budgets";
import type { BudgetRow } from "@/lib/api/types";
import { budgetStatusMessage } from "@/lib/budget-messages";
import { attentionNames, statusToTone } from "@/lib/budget-status";
import { cn } from "@/lib/cn";
import { categoryIcon } from "@/lib/icons";
import { currentMonth } from "@/lib/month";
import { formatPeso, parseToCents } from "@/lib/money";
import { queryKeys } from "@/lib/query-keys";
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
  const [covering, setCovering] = useState<BudgetRow | null>(null);
  const cardRefs = useRef<Record<string, HTMLElement | null>>({});
  const isCurrent = month === currentMonth();

  const budgetsQuery = useQuery({
    queryKey: queryKeys.budgets(month),
    queryFn: async () => (await listBudgets(month)).items,
  });
  const overallQuery = useQuery({
    queryKey: queryKeys.overallBudget(month),
    queryFn: () => fetchOverallBudget(month),
  });
  const summaryQuery = useQuery({
    queryKey: queryKeys.budgetSummary(month),
    queryFn: () => fetchBudgetSummary(month),
  });
  const adjustmentsQuery = useQuery({
    queryKey: queryKeys.budgetAdjustments(month),
    queryFn: async () => (await listAdjustments(month)).items,
  });

  const data = budgetsQuery.data;
  const overall = overallQuery.data;
  const summary = summaryQuery.data;
  const isLoading =
    budgetsQuery.isLoading || overallQuery.isLoading || summaryQuery.isLoading;
  const isError =
    budgetsQuery.isError || overallQuery.isError || summaryQuery.isError;

  const invalidateBudgets = async () => {
    await queryClient.invalidateQueries({ queryKey: ["budgets"] });
    await queryClient.invalidateQueries({ queryKey: ["dashboard"] });
  };

  const hitCategoryNames =
    data
      ?.filter((r) => r.max_hit)
      .map((r) => r.category.name) ?? [];
  const bannerNames = attentionNames({
    overall_max_hit: summary?.overall_max_hit ?? false,
    categoryNames: hitCategoryNames,
  });
  const attentionCount = summary?.attention_count ?? 0;

  const focusCard = (key: string) => {
    const el =
      key === "Monthly maximum"
        ? document.getElementById("overall-budget-card")
        : cardRefs.current[key];
    el?.scrollIntoView({ behavior: "smooth", block: "center" });
    if (el instanceof HTMLElement) {
      el.focus();
    }
  };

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
            <Button
              variant="secondary"
              onClick={() => {
                void budgetsQuery.refetch();
                void overallQuery.refetch();
                void summaryQuery.refetch();
              }}
            >
              Retry
            </Button>
          }
        />
      ) : (
        <div className="space-y-3">
          {attentionCount > 0 ? (
            <div
              className="rounded-2xl border border-expense/40 bg-expense-soft p-4 text-expense"
              role="status"
            >
              <p className="font-medium">
                You&apos;ve hit a maximum. {attentionCount} budget(s) need
                attention.
              </p>
              <ul className="mt-2 flex flex-wrap gap-2">
                {bannerNames.map((name) => (
                  <li key={name}>
                    <button
                      type="button"
                      className="rounded-lg bg-expense/15 px-2 py-1 text-sm underline-offset-2 hover:underline"
                      onClick={() => focusCard(name)}
                    >
                      {name}
                    </button>
                  </li>
                ))}
              </ul>
            </div>
          ) : null}

          {overall ? (
            <OverallBudgetCard
              overall={overall}
              month={month}
              onChanged={invalidateBudgets}
            />
          ) : null}

          {(data?.length ?? 0) === 0 ? (
            <EmptyState title="No expense categories yet" />
          ) : (
            data!.map((row) => {
              const Icon = categoryIcon(row.category.icon);
              const hasLimit = row.limit_cents !== null;
              const warm = budgetStatusMessage({
                name: row.category.name,
                status: row.status,
                percent: row.percent,
                remaining_cents: row.remaining_cents,
              });
              return (
                <div
                  key={row.category.id}
                  role="button"
                  tabIndex={0}
                  onClick={() => setEditing(row)}
                  onKeyDown={(e) => {
                    if (e.key === "Enter" || e.key === " ") {
                      e.preventDefault();
                      setEditing(row);
                    }
                  }}
                  className="w-full cursor-pointer text-left"
                  ref={(el) => {
                    cardRefs.current[row.category.name] = el;
                  }}
                >
                  <Card
                    className={cn(
                      "space-y-3",
                      row.max_hit &&
                        "border-expense/50 shadow-[0_0_20px_rgba(255,92,122,0.12)]",
                    )}
                  >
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
                      {row.max_hit ? <MaxHitWarning /> : null}
                      {!row.max_hit && !hasLimit ? (
                        <span className="text-sm text-primary">Set a limit</span>
                      ) : null}
                      {!row.max_hit && hasLimit ? (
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
                      ) : null}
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
                    {(adjustmentsQuery.data ?? [])
                      .filter(
                        (a) =>
                          a.to_category.id === row.category.id ||
                          a.from_category.id === row.category.id,
                      )
                      .map((a) => {
                        const incoming = a.to_category.id === row.category.id;
                        return (
                          <p
                            key={a.id}
                            className="flex flex-wrap items-center gap-2 text-sm text-text-muted"
                          >
                            <span>
                              {incoming
                                ? `+${formatPeso(a.amount_cents)} moved in from ${a.from_category.name}`
                                : `-${formatPeso(a.amount_cents)} moved out to ${a.to_category.name}`}
                            </span>
                            {isCurrent ? (
                              <button
                                type="button"
                                className="text-primary underline-offset-2 hover:underline"
                                onClick={(e) => {
                                  e.stopPropagation();
                                  void (async () => {
                                    await undoAdjustment(a.id);
                                    toast.success("Undone");
                                    await invalidateBudgets();
                                  })();
                                }}
                              >
                                Undo
                              </button>
                            ) : null}
                          </p>
                        );
                      })}
                    {isCurrent && (row.overage_cents ?? 0) > 0 ? (
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-sm text-expense">
                          Over by {formatPeso(row.overage_cents ?? 0)}
                        </span>
                        <Button
                          type="button"
                          className="h-auto px-3 py-1.5 text-sm"
                          onClick={(e) => {
                            e.stopPropagation();
                            setCovering(row);
                          }}
                        >
                          Cover it
                        </Button>
                      </div>
                    ) : null}
                    {warm ? (
                      <p className="text-sm text-text-muted">{warm}</p>
                    ) : null}
                  </Card>
                </div>
              );
            })
          )}
        </div>
      )}

      {editing ? (
        <BudgetEditSheet
          key={`${editing.category.id}-${month}`}
          row={editing}
          month={month}
          onClose={() => setEditing(null)}
          onSaved={async () => {
            await invalidateBudgets();
            setEditing(null);
          }}
        />
      ) : null}

      {covering && data ? (
        <CoverItSheet
          target={covering}
          rows={data}
          month={month}
          onClose={() => setCovering(null)}
          onDone={invalidateBudgets}
          onRaiseLimit={() => {
            setEditing(covering);
            setCovering(null);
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
