import { api } from "@/lib/api/client";
import type { BudgetRow } from "@/lib/api/types";

export function listBudgets(month: string) {
  return api.get<{ items: BudgetRow[] }>(
    `/budgets?month=${encodeURIComponent(month)}`,
  );
}

export function upsertBudget(
  categoryId: string,
  month: string,
  body: { limit_cents: number; rollover?: boolean },
) {
  return api.put<{
    category_id: string;
    month: string;
    limit_cents: number;
    rollover: boolean;
  }>(`/budgets/${categoryId}?month=${encodeURIComponent(month)}`, body);
}

export function deleteBudget(categoryId: string, month: string) {
  return api.delete<{ message: string }>(
    `/budgets/${categoryId}?month=${encodeURIComponent(month)}`,
  );
}
