import type { ProgressTone } from "@/components/ui/ProgressBar";
import { formatPeso } from "@/lib/money";

export type BudgetStatusLike =
  | "ok"
  | "warning"
  | "over"
  | "reached"
  | null
  | undefined;

export function statusToTone(status: BudgetStatusLike): ProgressTone {
  if (status === "warning") return "warning";
  if (status === "over" || status === "reached") return "over";
  return "ok";
}

export function overallStatusMessage(params: {
  status: BudgetStatusLike;
  overage_cents: number;
}): string | null {
  if (params.status === "reached") {
    return "You've reached your monthly maximum. Time to pause, or move the extra to next month.";
  }
  if (params.status === "over") {
    return `You're ${formatPeso(params.overage_cents)} over your monthly maximum.`;
  }
  return null;
}

export function attentionNames(params: {
  overall_max_hit: boolean;
  categoryNames: string[];
}): string[] {
  const names = [...params.categoryNames];
  if (params.overall_max_hit) {
    names.unshift("Monthly maximum");
  }
  return names;
}
