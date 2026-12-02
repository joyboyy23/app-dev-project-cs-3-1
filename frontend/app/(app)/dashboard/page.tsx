"use client";

import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import {
  ArrowDownLeft,
  ArrowUpRight,
  Scale,
} from "lucide-react";
import { DonutChart } from "@/components/DonutChart";
import { MaxHitWarning } from "@/components/MaxHitWarning";
import { MonthSwitcher } from "@/components/MonthSwitcher";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { EmptyState } from "@/components/ui/EmptyState";
import { ProgressBar } from "@/components/ui/ProgressBar";
import { SectionLabel } from "@/components/ui/SectionLabel";
import { Skeleton } from "@/components/ui/Skeleton";
import { fetchDashboard } from "@/lib/api/dashboard";
import { useAuth } from "@/lib/auth";
import { statusToTone } from "@/lib/budget-status";
import { cn } from "@/lib/cn";
import { categoryIcon } from "@/lib/icons";
import { formatPeso } from "@/lib/money";
import { currentMonth, formatMonthLabel } from "@/lib/month";
import { useMonthParam } from "@/lib/use-month-param";
import { useTransactionSheet } from "@/lib/transaction-sheet-context";

function firstName(name: string) {
  return name.trim().split(/\s+/)[0] || name;
}

function recentGroupLabel(date: string): string {
  const today = new Date();
  const manilaToday = today.toLocaleDateString("en-CA", {
    timeZone: "Asia/Manila",
  });
  const yesterdayDate = new Date(today.getTime() - 86400000);
  const manilaYesterday = yesterdayDate.toLocaleDateString("en-CA", {
    timeZone: "Asia/Manila",
  });
  if (date === manilaToday) return "Today";
  if (date === manilaYesterday) return "Yesterday";
  return new Date(`${date}T12:00:00`).toLocaleDateString("en-US", {
    month: "short",
    day: "numeric",
    timeZone: "Asia/Manila",
  });
}

export default function DashboardPage() {
  const { data: user } = useAuth();
  const { month, setMonth } = useMonthParam();
  const { openCreate, openEdit } = useTransactionSheet();
  const isCurrent = month === currentMonth();

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ["dashboard", month],
    queryFn: () => fetchDashboard(month),
  });

  if (isLoading) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-10 w-64" />
        <div className="grid gap-3 md:grid-cols-3">
          <Skeleton className="h-28" />
          <Skeleton className="h-28" />
          <Skeleton className="h-28" />
        </div>
        <Skeleton className="h-64" />
      </div>
    );
  }

  if (isError || !data) {
    return (
      <EmptyState
        title="Couldn’t load your dashboard"
        description="Give it another try in a moment."
        action={
          <Button variant="secondary" onClick={() => refetch()}>
            Retry
          </Button>
        }
      />
    );
  }

  if (data.is_empty) {
    return (
      <div className="space-y-6">
        <Header name={user?.name ?? ""} month={month} onMonth={setMonth} />
        <EmptyState
          title="Nothing logged yet. Add your first expense to get started."
          action={
            <Button onClick={() => openCreate("expense")}>Add expense</Button>
          }
        />
      </div>
    );
  }

  const monthLabel = isCurrent ? "This month" : formatMonthLabel(month);
  const spentLabel =
    data.income_cents === 0
      ? data.expenses_cents === 0
        ? "0%"
        : "—"
      : `${Math.round(data.spent_percent_of_income)}%`;

  return (
    <div className="space-y-8">
      <Header name={user?.name ?? ""} month={month} onMonth={setMonth} />

      <div className="grid gap-3 md:grid-cols-3">
        <StatCard
          label="Income"
          hint={monthLabel}
          value={formatPeso(data.income_cents)}
          tone="primary"
          icon={<ArrowDownLeft className="h-5 w-5" />}
        />
        <StatCard
          label="Expenses"
          hint={monthLabel}
          value={formatPeso(data.expenses_cents)}
          tone="expense"
          icon={<ArrowUpRight className="h-5 w-5" />}
        />
        <StatCard
          label="Net"
          hint={monthLabel}
          value={formatPeso(data.net_cents)}
          tone={data.net_cents >= 0 ? "primary" : "expense"}
          icon={<Scale className="h-5 w-5" />}
        />
      </div>

      <Card className="space-y-4">
        <SectionLabel>Your breakdown</SectionLabel>
        <h2 className="text-lg font-semibold text-text">Spending Overview</h2>
        <DonutChart
          categories={data.top_categories}
          centerLabel={spentLabel}
          centerSub="of income spent"
        />
      </Card>

      <Card className="space-y-4">
        <SectionLabel>Where it goes</SectionLabel>
        <h2 className="text-lg font-semibold text-text">Top Categories</h2>
        <div className="space-y-3">
          {data.top_categories.map((c) => (
            <div key={`${c.id ?? "others"}-${c.name}`} className="space-y-1.5">
              <div className="flex items-center justify-between text-sm">
                <span className="flex items-center gap-2 text-text">
                  <span
                    className="h-2.5 w-2.5 rounded-full"
                    style={{ backgroundColor: c.color }}
                  />
                  {c.name}
                </span>
                <span className="text-text-muted">
                  {formatPeso(c.amount_cents)} · {c.percent}%
                </span>
              </div>
              <div className="h-2 overflow-hidden rounded-full bg-surface">
                <div
                  className="h-full rounded-full"
                  style={{
                    width: `${Math.min(c.percent, 100)}%`,
                    backgroundColor: c.color,
                  }}
                />
              </div>
            </div>
          ))}
        </div>
      </Card>

      {data.overall_budget ? (
        <Link href={`/budgets?month=${month}`} className="block">
          <Card
            className={cn(
              "space-y-3",
              data.overall_budget.max_hit &&
                "border-expense/50 shadow-[0_0_20px_rgba(255,92,122,0.12)]",
            )}
          >
            <div className="flex items-center justify-between gap-3">
              <div>
                <SectionLabel>Monthly maximum</SectionLabel>
                <p className="mt-1 text-sm text-text-muted">
                  {formatPeso(data.overall_budget.spent_cents)} /{" "}
                  {formatPeso(data.overall_budget.available_cents ?? 0)}
                </p>
              </div>
              {data.overall_budget.max_hit ? <MaxHitWarning /> : null}
            </div>
            <ProgressBar
              percent={data.overall_budget.percent ?? 0}
              status={statusToTone(data.overall_budget.status)}
            />
          </Card>
        </Link>
      ) : null}

      {data.budgets.length > 0 ? (
        <Card className="space-y-4">
          <div className="flex items-center justify-between">
            <SectionLabel>Budget status</SectionLabel>
            <Link href={`/budgets?month=${month}`} className="text-sm text-primary">
              See all
            </Link>
          </div>
          <div className="space-y-3">
            {data.budgets.map((b) => (
              <div key={b.category.id} className="space-y-1.5">
                <div className="flex items-center justify-between gap-2 text-sm">
                  <span className="inline-flex items-center gap-2 text-text">
                    {b.category.name}
                    {b.max_hit ? (
                      <MaxHitWarning className="scale-90" label="Maximum reached" />
                    ) : null}
                  </span>
                  <span className="text-text-muted">{b.percent ?? 0}%</span>
                </div>
                <ProgressBar
                  percent={b.percent ?? 0}
                  status={statusToTone(b.status)}
                />
              </div>
            ))}
          </div>
        </Card>
      ) : null}

      <Card className="space-y-4">
        <div className="flex items-center justify-between">
          <SectionLabel>Recent</SectionLabel>
          <Link
            href={`/transactions?month=${month}`}
            className="text-sm text-primary"
          >
            See all
          </Link>
        </div>
        <div className="space-y-3">
          {data.recent.map((tx) => {
            const Icon = categoryIcon(tx.category?.icon);
            const income = tx.type === "income";
            return (
              <button
                key={tx.id}
                type="button"
                onClick={() => openEdit(tx)}
                className="flex w-full items-center gap-3 text-left"
              >
                <div
                  className="flex h-10 w-10 items-center justify-center rounded-xl"
                  style={{
                    backgroundColor: `${tx.category?.color ?? "#7DD8F0"}22`,
                    color: tx.category?.color ?? "#7DD8F0",
                  }}
                >
                  <Icon className="h-5 w-5" />
                </div>
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-medium text-text">
                    {tx.note || tx.category?.name}
                  </p>
                  <p className="text-xs text-text-muted">
                    {recentGroupLabel(tx.occurred_on)}
                  </p>
                </div>
                <p
                  className={cn(
                    "text-sm font-semibold",
                    income ? "text-primary" : "text-expense",
                  )}
                >
                  {income ? "+" : "-"}
                  {formatPeso(tx.amount_cents)}
                </p>
              </button>
            );
          })}
        </div>
      </Card>
    </div>
  );
}

function Header({
  name,
  month,
  onMonth,
}: {
  name: string;
  month: string;
  onMonth: (m: string) => void;
}) {
  return (
    <div className="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 className="text-2xl font-semibold text-text">
          Welcome back, {firstName(name)}!
        </h1>
        <p className="mt-1 text-sm text-text-muted">Track. Manage. Save.</p>
      </div>
      <MonthSwitcher month={month} onChange={onMonth} />
    </div>
  );
}

function StatCard({
  label,
  hint,
  value,
  tone,
  icon,
}: {
  label: string;
  hint: string;
  value: string;
  tone: "primary" | "expense";
  icon: React.ReactNode;
}) {
  return (
    <Card className="space-y-3">
      <div className="flex items-center justify-between">
        <p className="text-sm text-text-muted">{label}</p>
        <div
          className={cn(
            "flex h-9 w-9 items-center justify-center rounded-xl",
            tone === "primary"
              ? "bg-primary-soft text-primary"
              : "bg-expense-soft text-expense",
          )}
        >
          {icon}
        </div>
      </div>
      <p
        className={cn(
          "text-2xl font-semibold",
          tone === "primary" ? "text-primary" : "text-expense",
        )}
      >
        {value}
      </p>
      <p className="text-xs text-text-muted">{hint}</p>
    </Card>
  );
}
