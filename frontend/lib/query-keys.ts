export const queryKeys = {
  me: ["auth", "me"] as const,
  categories: (opts?: { include_archived?: boolean }) =>
    ["categories", opts ?? {}] as const,
  transactions: (filters: Record<string, unknown>) =>
    ["transactions", filters] as const,
  dashboard: (month: string) => ["dashboard", month] as const,
  budgets: (month: string) => ["budgets", month] as const,
  overallBudget: (month: string) => ["budgets", "overall", month] as const,
  budgetSummary: (month: string) => ["budgets", "summary", month] as const,
  budgetAdjustments: (month: string) =>
    ["budgets", "adjustments", month] as const,
};

export function invalidateFinanceQueries(
  invalidate: (filters?: { queryKey: readonly unknown[] }) => unknown,
) {
  invalidate({ queryKey: ["transactions"] });
  invalidate({ queryKey: ["dashboard"] });
  invalidate({ queryKey: ["budgets"] });
  invalidate({ queryKey: ["categories"] });
}
