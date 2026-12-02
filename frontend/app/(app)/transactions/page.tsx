"use client";

import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import { useEffect, useMemo, useState } from "react";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { toast } from "sonner";
import { MonthSwitcher } from "@/components/MonthSwitcher";
import { Button } from "@/components/ui/Button";
import { EmptyState } from "@/components/ui/EmptyState";
import { Skeleton } from "@/components/ui/Skeleton";
import { listCategories } from "@/lib/api/categories";
import {
  deleteTransaction,
  listTransactions,
  restoreTransaction,
} from "@/lib/api/transactions";
import type { Transaction } from "@/lib/api/types";
import { cn } from "@/lib/cn";
import { categoryIcon } from "@/lib/icons";
import { formatPeso } from "@/lib/money";
import { currentMonth } from "@/lib/month";
import { invalidateFinanceQueries } from "@/lib/query-keys";
import { useTransactionSheet } from "@/lib/transaction-sheet-context";
import { useQueryClient } from "@tanstack/react-query";

function dayHeader(date: string): string {
  const d = new Date(`${date}T12:00:00`);
  return d.toLocaleDateString("en-US", {
    weekday: "short",
    month: "short",
    day: "numeric",
    timeZone: "Asia/Manila",
  });
}

export default function TransactionsPage() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const queryClient = useQueryClient();
  const { openCreate, openEdit } = useTransactionSheet();

  const month = searchParams.get("month") || currentMonth();
  const qParam = searchParams.get("q") || "";
  const typeParam = (searchParams.get("type") || "all") as
    | "all"
    | "expense"
    | "income";
  const categoryId = searchParams.get("category_id") || "";

  const [search, setSearch] = useState(qParam);

  useEffect(() => {
    setSearch(qParam);
  }, [qParam]);

  useEffect(() => {
    const t = window.setTimeout(() => {
      if (search === qParam) return;
      const params = new URLSearchParams(searchParams.toString());
      if (search) params.set("q", search);
      else params.delete("q");
      if (!params.get("month")) params.set("month", month);
      router.replace(`${pathname}?${params.toString()}`);
    }, 300);
    return () => window.clearTimeout(t);
  }, [search, qParam, pathname, router, searchParams, month]);

  const setParam = (key: string, value: string) => {
    const params = new URLSearchParams(searchParams.toString());
    if (!value || value === "all") params.delete(key);
    else params.set(key, value);
    if (!params.get("month")) params.set("month", month);
    router.replace(`${pathname}?${params.toString()}`);
  };

  const filters = {
    month,
    q: qParam || undefined,
    type: typeParam === "all" ? undefined : typeParam,
    category_id: categoryId || undefined,
  };

  const listQuery = useInfiniteQuery({
    queryKey: ["transactions", filters],
    queryFn: ({ pageParam }) =>
      listTransactions({ ...filters, limit: 20, cursor: pageParam }),
    initialPageParam: undefined as string | undefined,
    getNextPageParam: (last) => last.next_cursor ?? undefined,
  });

  const { data: categories = [] } = useQuery({
    queryKey: ["categories", {}],
    queryFn: () => listCategories(),
  });

  const items = useMemo(
    () => listQuery.data?.pages.flatMap((p) => p.items) ?? [],
    [listQuery.data],
  );
  const dayTotals = listQuery.data?.pages[0]?.day_totals ?? {};

  const grouped = useMemo(() => {
    const map = new Map<string, Transaction[]>();
    for (const item of items) {
      const list = map.get(item.occurred_on) ?? [];
      list.push(item);
      map.set(item.occurred_on, list);
    }
    return [...map.entries()];
  }, [items]);

  const onDelete = async (tx: Transaction) => {
    await deleteTransaction(tx.id);
    invalidateFinanceQueries((f) => queryClient.invalidateQueries(f));
    toast("Transaction deleted", {
      duration: 10_000,
      action: {
        label: "Undo",
        onClick: async () => {
          await restoreTransaction(tx.id);
          invalidateFinanceQueries((f) => queryClient.invalidateQueries(f));
          toast.success("Restored");
        },
      },
    });
  };

  const hasFilters = Boolean(qParam || categoryId || typeParam !== "all");

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-text">Transactions</h1>
          <p className="mt-1 text-sm text-text-muted">
            Your day-by-day activity.
          </p>
        </div>
        <MonthSwitcher
          month={month}
          onChange={(m) => setParam("month", m)}
        />
      </div>

      <div className="flex flex-col gap-3 md:flex-row">
        <input
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Search notes or categories"
          className="w-full rounded-xl border border-border bg-surface px-3 py-2.5 text-sm text-text outline-none placeholder:text-text-muted focus:border-primary md:max-w-xs"
        />
        <select
          value={typeParam}
          onChange={(e) => setParam("type", e.target.value)}
          className="rounded-xl border border-border bg-surface px-3 py-2.5 text-sm text-text"
          aria-label="Filter by type"
        >
          <option value="all">All</option>
          <option value="expense">Expense</option>
          <option value="income">Income</option>
        </select>
        <select
          value={categoryId}
          onChange={(e) => setParam("category_id", e.target.value)}
          className="rounded-xl border border-border bg-surface px-3 py-2.5 text-sm text-text"
          aria-label="Filter by category"
        >
          <option value="">All categories</option>
          {categories.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name}
            </option>
          ))}
        </select>
      </div>

      {listQuery.isLoading ? (
        <div className="space-y-3">
          <Skeleton className="h-20 w-full" />
          <Skeleton className="h-20 w-full" />
        </div>
      ) : listQuery.isError ? (
        <EmptyState
          title="Couldn’t load transactions"
          action={
            <Button variant="secondary" onClick={() => listQuery.refetch()}>
              Retry
            </Button>
          }
        />
      ) : items.length === 0 ? (
        <EmptyState
          title={
            hasFilters
              ? "No matches. Try a different word or category."
              : "Nothing here yet. Add your first expense."
          }
          action={
            !hasFilters ? (
              <Button onClick={() => openCreate("expense")}>Add expense</Button>
            ) : undefined
          }
        />
      ) : (
        <div className="space-y-6">
          {grouped.map(([day, rows]) => (
            <section key={day} className="space-y-2">
              <div className="flex items-center justify-between">
                <p className="text-sm font-medium text-text">{dayHeader(day)}</p>
                <p
                  className={cn(
                    "text-sm font-medium",
                    (dayTotals[day] ?? 0) >= 0 ? "text-primary" : "text-expense",
                  )}
                >
                  {formatPeso(dayTotals[day] ?? 0)}
                </p>
              </div>
              <div className="space-y-2">
                {rows.map((tx) => {
                  const Icon = categoryIcon(tx.category?.icon);
                  const label = tx.note || tx.category?.name || "Transaction";
                  const income = tx.type === "income";
                  return (
                    <button
                      key={tx.id}
                      type="button"
                      onClick={() => openEdit(tx)}
                      onContextMenu={(e) => {
                        e.preventDefault();
                        void onDelete(tx);
                      }}
                      className="flex w-full items-center gap-3 rounded-2xl border border-border bg-card p-3 text-left hover:border-primary/30"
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
                        <div className="flex items-center gap-2">
                          <p className="truncate font-medium text-text">
                            {label}
                          </p>
                          {tx.upcoming ? (
                            <span className="rounded-md bg-surface px-1.5 py-0.5 text-[10px] tracking-wide text-cyan uppercase">
                              Upcoming
                            </span>
                          ) : null}
                        </div>
                        <p className="text-xs text-text-muted">
                          {tx.category?.name}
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
            </section>
          ))}

          {listQuery.hasNextPage ? (
            <Button
              variant="secondary"
              className="w-full"
              loading={listQuery.isFetchingNextPage}
              onClick={() => listQuery.fetchNextPage()}
            >
              Load more
            </Button>
          ) : null}
        </div>
      )}
    </div>
  );
}
