import { formatPeso } from "@/lib/money";
import type { BudgetAlert } from "@/lib/api/types";

export function budgetAlertMessage(alert: BudgetAlert): string {
  const name = alert.category_name ?? "This category";
  if (alert.status === "warning") {
    return `${name} is at ${alert.percent}%. Still room, just keep an eye on it.`;
  }
  const overBy = Math.abs(alert.remaining_cents);
  return `${name} went ${formatPeso(overBy)} over. Next month is a fresh start.`;
}

export function budgetStatusMessage(params: {
  name: string;
  status: "ok" | "warning" | "over" | null;
  percent: number | null;
  remaining_cents: number | null;
}): string | null {
  if (!params.status || params.status === "ok") return null;
  if (params.status === "warning") {
    return `${params.name} is at ${params.percent ?? 0}%. Still room, just keep an eye on it.`;
  }
  const overBy = Math.abs(params.remaining_cents ?? 0);
  return `${params.name} went ${formatPeso(overBy)} over. Next month is a fresh start.`;
}
