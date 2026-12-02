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
  rollover: boolean;
  carry_in_cents: number;
  available_cents: number | null;
  spent_cents: number;
  remaining_cents: number | null;
  percent: number | null;
  status: "ok" | "warning" | "over" | null;
  last_month_spent_cents: number;
};
