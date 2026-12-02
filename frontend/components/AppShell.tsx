"use client";

import { useQuery } from "@tanstack/react-query";
import {
  LayoutDashboard,
  ArrowLeftRight,
  Tags,
  Wallet,
  Settings,
  Plus,
  LogOut,
} from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import type { ReactNode } from "react";
import { logout } from "@/lib/api/auth";
import { fetchBudgetSummary } from "@/lib/api/budgets";
import { AUTH_QUERY_KEY, initialsFromName, useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { currentMonth } from "@/lib/month";
import { queryKeys } from "@/lib/query-keys";
import { useTransactionSheet } from "@/lib/transaction-sheet-context";
import { useQueryClient } from "@tanstack/react-query";

const NAV = [
  { href: "/dashboard", label: "Dashboard", icon: LayoutDashboard },
  { href: "/transactions", label: "Transactions", icon: ArrowLeftRight },
  { href: "/categories", label: "Categories", icon: Tags },
  { href: "/budgets", label: "Budgets", icon: Wallet },
  { href: "/settings", label: "Settings", icon: Settings },
] as const;

export function AppShell({ children }: { children: ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const queryClient = useQueryClient();
  const { data: user } = useAuth();
  const { openCreate } = useTransactionSheet();
  const month = currentMonth();

  const summaryQuery = useQuery({
    queryKey: queryKeys.budgetSummary(month),
    queryFn: () => fetchBudgetSummary(month),
    enabled: !!user,
  });
  const attentionCount = summaryQuery.data?.attention_count ?? 0;

  const onLogout = async () => {
    try {
      await logout();
    } catch {
      // still clear local session
    }
    queryClient.clear();
    queryClient.removeQueries({ queryKey: AUTH_QUERY_KEY });
    router.replace("/login");
  };

  const initials = initialsFromName(user?.name ?? "ET");

  return (
    <div className="flex min-h-full flex-1 bg-bg">
      <aside className="hidden w-60 shrink-0 flex-col border-r border-border bg-surface md:flex">
        <div className="border-b border-border px-5 py-5">
          <p className="text-lg font-semibold tracking-tight text-text">
            Expense Tracker
          </p>
          <p className="mt-1 text-xs text-text-muted">Track. Manage. Save.</p>
        </div>
        <nav className="flex flex-1 flex-col gap-1 p-3">
          {NAV.map((item) => {
            const active = pathname.startsWith(item.href);
            const Icon = item.icon;
            const showBadge =
              item.href === "/budgets" && attentionCount > 0;
            return (
              <Link
                key={item.href}
                href={item.href}
                className={cn(
                  "flex items-center gap-2 rounded-xl border px-3 py-2 text-sm font-medium transition-colors",
                  active
                    ? "border-primary/30 bg-primary-soft text-primary"
                    : "border-transparent text-text-muted hover:bg-surface hover:text-text",
                )}
                aria-label={
                  showBadge ? "Budgets need attention" : undefined
                }
              >
                <span className="relative">
                  <Icon className="h-4 w-4" aria-hidden />
                  {showBadge ? (
                    <span
                      className="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-expense"
                      aria-hidden
                    />
                  ) : null}
                </span>
                {item.label}
              </Link>
            );
          })}
          <button
            type="button"
            onClick={onLogout}
            className="mt-auto flex items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-medium text-text-muted transition-colors hover:bg-expense-soft hover:text-expense"
          >
            <LogOut className="h-4 w-4" aria-hidden />
            Logout
          </button>
        </nav>
        <p className="border-t border-border px-5 py-4 text-xs text-text-muted">
          Track. Manage. Save.
        </p>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-between gap-3 border-b border-border bg-surface px-4 py-3 md:px-6">
          <p className="text-sm font-medium text-text md:hidden">
            Expense Tracker
          </p>
          <div className="ml-auto flex items-center gap-3">
            <button
              type="button"
              onClick={() => openCreate("expense")}
              className="hidden items-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-sm font-medium text-bg hover:opacity-90 md:inline-flex"
            >
              <Plus className="h-4 w-4" aria-hidden />
              Add
            </button>
            <div
              className="flex h-9 w-9 items-center justify-center rounded-full bg-primary-soft text-sm font-semibold text-primary"
              aria-label={`Signed in as ${user?.name ?? "user"}`}
            >
              {initials}
            </div>
          </div>
        </header>

        <main className="flex-1 overflow-auto p-4 pb-28 md:p-6 md:pb-6">
          {children}
        </main>

        <nav className="fixed inset-x-0 bottom-0 z-10 flex border-t border-border bg-surface md:hidden">
          {NAV.map((item) => {
            const active = pathname.startsWith(item.href);
            const Icon = item.icon;
            const showBadge =
              item.href === "/budgets" && attentionCount > 0;
            return (
              <Link
                key={item.href}
                href={item.href}
                className={cn(
                  "flex flex-1 flex-col items-center gap-0.5 px-1 py-2.5 text-[10px] font-medium",
                  active ? "text-primary" : "text-text-muted",
                )}
                aria-label={
                  showBadge ? "Budgets need attention" : undefined
                }
              >
                <span className="relative">
                  <Icon className="h-4 w-4" aria-hidden />
                  {showBadge ? (
                    <span
                      className="absolute -top-0.5 -right-0.5 h-2 w-2 rounded-full bg-expense"
                      aria-hidden
                    />
                  ) : null}
                </span>
                {item.label}
              </Link>
            );
          })}
        </nav>

        <button
          type="button"
          onClick={() => openCreate("expense")}
          aria-label="Add transaction"
          className="fixed right-4 bottom-20 z-20 flex h-14 w-14 items-center justify-center rounded-full bg-primary text-bg shadow-lg md:hidden"
        >
          <Plus className="h-6 w-6" />
        </button>
      </div>
    </div>
  );
}

export function budgetsNeedAttentionBadge(attentionCount: number): boolean {
  return attentionCount > 0;
}
