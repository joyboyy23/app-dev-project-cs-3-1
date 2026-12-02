"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";

const NAV = [
  { href: "/dashboard", label: "Dashboard" },
  { href: "/transactions", label: "Transactions" },
  { href: "/categories", label: "Categories" },
  { href: "/budgets", label: "Budgets" },
  { href: "/settings", label: "Settings" },
] as const;

function NavLink({
  href,
  label,
  active,
}: {
  href: string;
  label: string;
  active: boolean;
}) {
  return (
    <Link
      href={href}
      className={`rounded-xl px-3 py-2 text-sm font-medium transition-colors ${
        active
          ? "bg-primary-soft text-primary"
          : "text-text-muted hover:bg-surface hover:text-text"
      }`}
    >
      {label}
    </Link>
  );
}

export default function AppLayout({ children }: { children: ReactNode }) {
  const pathname = usePathname();

  return (
    <div className="flex min-h-full flex-1 bg-bg">
      {/* Desktop sidebar */}
      <aside className="hidden w-60 shrink-0 flex-col border-r border-border bg-surface md:flex">
        <div className="border-b border-border px-5 py-5">
          <p className="text-lg font-semibold tracking-tight text-text">
            Expense Tracker
          </p>
        </div>
        <nav className="flex flex-1 flex-col gap-1 p-3">
          {NAV.map((item) => (
            <NavLink
              key={item.href}
              href={item.href}
              label={item.label}
              active={pathname.startsWith(item.href)}
            />
          ))}
          <button
            type="button"
            className="mt-auto rounded-xl px-3 py-2 text-left text-sm font-medium text-text-muted transition-colors hover:bg-expense-soft hover:text-expense"
          >
            Logout
          </button>
        </nav>
        <p className="border-t border-border px-5 py-4 text-xs text-text-muted">
          Track. Manage. Save.
        </p>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        {/* Top bar */}
        <header className="flex items-center justify-between border-b border-border bg-surface px-4 py-3 md:px-6">
          <p className="text-sm font-medium text-text md:hidden">
            Expense Tracker
          </p>
          <div className="ml-auto flex h-9 w-9 items-center justify-center rounded-full bg-primary-soft text-sm font-semibold text-primary">
            ET
          </div>
        </header>

        <main className="flex-1 overflow-auto p-4 pb-24 md:p-6 md:pb-6">
          {children}
        </main>

        {/* Mobile bottom tabs */}
        <nav className="fixed inset-x-0 bottom-0 z-10 flex border-t border-border bg-surface md:hidden">
          {NAV.map((item) => {
            const active = pathname.startsWith(item.href);
            return (
              <Link
                key={item.href}
                href={item.href}
                className={`flex flex-1 flex-col items-center gap-0.5 px-1 py-2.5 text-[10px] font-medium ${
                  active ? "text-primary" : "text-text-muted"
                }`}
              >
                <span
                  className={`h-1 w-1 rounded-full ${
                    active ? "bg-primary" : "bg-transparent"
                  }`}
                />
                {item.label}
              </Link>
            );
          })}
        </nav>
      </div>
    </div>
  );
}
