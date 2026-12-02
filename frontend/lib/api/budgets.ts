import { api } from "@/lib/api/client";
import type {
  BudgetRow,
  BudgetSummary,
  OverallBudget,
} from "@/lib/api/types";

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

export function fetchOverallBudget(month: string) {
  return api.get<OverallBudget>(
    `/budgets/overall?month=${encodeURIComponent(month)}`,
  );
}

export function upsertOverallBudget(month: string, limit_cents: number) {
  return api.put<OverallBudget>(
    `/budgets/overall?month=${encodeURIComponent(month)}`,
    { limit_cents },
  );
}

export function deleteOverallBudget(month: string) {
  return api.delete<{ message: string }>(
    `/budgets/overall?month=${encodeURIComponent(month)}`,
  );
}

export function deferOverallBudget(month: string, amount_cents?: number) {
  return api.post<{
    id: string;
    amount_cents: number;
    from_month: string;
    to_month: string;
    overall: OverallBudget;
  }>(
    `/budgets/overall/defer?month=${encodeURIComponent(month)}`,
    amount_cents !== undefined ? { amount_cents } : {},
  );
}

export function undoDeferral(id: string) {
  return api.delete<{ message: string }>(`/budgets/overall/deferrals/${id}`);
}

export function fetchBudgetSummary(month: string) {
  return api.get<BudgetSummary>(
    `/budgets/summary?month=${encodeURIComponent(month)}`,
  );
}

export function listAdjustments(month: string) {
  return api.get<{
    items: Array<{
      id: string;
      month: string;
      amount_cents: number;
      from_category: {
        id: string;
        name: string;
        color: string;
        icon: string | null;
      };
      to_category: {
        id: string;
        name: string;
        color: string;
        icon: string | null;
      };
      created_at: string | null;
    }>;
  }>(`/budgets/adjustments?month=${encodeURIComponent(month)}`);
}

export function createAdjustment(body: {
  month: string;
  from_category_id: string;
  to_category_id: string;
  amount_cents: number;
}) {
  return api.post<{
    id: string;
    month: string;
    amount_cents: number;
    from_category: { id: string; name: string; color: string; icon: string | null };
    to_category: { id: string; name: string; color: string; icon: string | null };
    created_at: string | null;
  }>("/budgets/adjustments", body);
}

export function undoAdjustment(id: string) {
  return api.delete<{ message: string }>(`/budgets/adjustments/${id}`);
}
