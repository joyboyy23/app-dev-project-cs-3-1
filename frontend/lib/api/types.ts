export type User = {
  id: string;
  name: string;
  email: string;
  currency: string;
  timezone: string;
  last_login_at: string | null;
  created_at: string | null;
  updated_at: string | null;
};

export type Category = {
  id: string;
  name: string;
  type: "expense" | "income";
  icon: string | null;
  color: string;
  sort_order: number;
  archived_at: string | null;
  created_at?: string | null;
  updated_at?: string | null;
};

export type TransactionCategory = {
  id: string;
  name: string;
  color: string;
  icon: string | null;
};

export type BudgetAlert = {
  category_id: string;
  category_name: string | null;
  percent: number;
  status: "warning" | "over" | string;
  remaining_cents: number;
  max_hit?: boolean;
  overage_cents?: number;
};

export type OverallAlert = {
  status: "warning" | "reached" | "over" | string;
  percent: number;
  remaining_cents: number;
  overage_cents: number;
  max_hit: boolean;
  deferred_created: boolean;
  deferred_amount_cents?: number;
};

export type OverallBudget = {
  month: string;
  limit_cents: number | null;
  base_limit_cents: number | null;
  deferred_in_cents: number;
  available_cents: number | null;
  spent_cents: number;
  remaining_cents: number | null;
  percent: number | null;
  status: "ok" | "warning" | "reached" | "over" | null;
  max_hit: boolean;
  overage_cents: number;
  deferred_out_cents: number;
  deferrable_cents: number;
  can_defer: boolean;
  next_month_available_preview_cents: number | null;
  category_limits_total_cents: number;
  deferrals_in: Array<{
    id: string;
    amount_cents: number;
    from_month: string;
    to_month: string;
  }>;
  deferrals_out: Array<{
    id: string;
    amount_cents: number;
    from_month: string;
    to_month: string;
  }>;
};

export type BudgetSummary = {
  attention_count: number;
  overall_max_hit: boolean;
  category_ids_max_hit: string[];
};

export type Transaction = {
  id: string;
  type: "expense" | "income";
  amount_cents: number;
  category_id: string;
  occurred_on: string;
  note: string | null;
  created_at?: string | null;
  updated_at?: string | null;
  deleted_at?: string | null;
  category?: TransactionCategory;
  large_amount?: boolean;
  upcoming?: boolean;
  budget_alert?: BudgetAlert;
  overall_alert?: OverallAlert;
};

export type TransactionListResponse = {
  items: Transaction[];
  day_totals: Record<string, number>;
  next_cursor: string | null;
};

export type DashboardTopCategory = {
  id: string | null;
  name: string;
  color: string;
  amount_cents: number;
  percent: number;
};

export type DashboardResponse = {
  income_cents: number;
  expenses_cents: number;
  net_cents: number;
  spent_percent_of_income: number;
  top_categories: DashboardTopCategory[];
  budgets: BudgetRow[];
  overall_budget: OverallBudget | null;
  recent: Transaction[];
  is_empty: boolean;
};

export type BudgetRow = {
  category: {
    id: string;
    name: string;
    color: string;
    icon: string | null;
  };
  limit_cents: number | null;
  base_limit_cents?: number | null;
  adjustment_in_cents?: number;
  adjustment_out_cents?: number;
  rollover: boolean;
  carry_in_cents: number;
  available_cents: number | null;
  spent_cents: number;
  remaining_cents: number | null;
  percent: number | null;
  status: "ok" | "warning" | "over" | null;
  max_hit?: boolean;
  overage_cents?: number;
  last_month_spent_cents: number;
};
