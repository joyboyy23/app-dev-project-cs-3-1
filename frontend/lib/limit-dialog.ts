import { formatPeso } from "@/lib/money";

export type LimitDetails = {
  month: string;
  limit_cents: number;
  available_cents: number;
  spent_before_cents: number;
  spent_after_cents: number;
  overage_after_cents: number;
  can_defer: boolean;
  next_month_available_preview_cents: number | null;
};

export type LimitDialogOutcome = "stop" | "anyway" | "defer";

export function limitDialogTitle(details: LimitDetails): string {
  if (details.spent_before_cents >= details.available_cents) {
    return "You've hit your monthly maximum";
  }
  return "This goes over your monthly maximum";
}

export function nextMonthPreviewWarning(
  previewCents: number | null,
): string | null {
  if (previewCents == null) return null;
  if (previewCents <= 0) {
    return "Next month will start already at its maximum.";
  }
  return null;
}

export function nextMonthPreviewCopy(
  deferAmount: number,
  previewCents: number | null,
): string {
  if (previewCents == null) {
    return `${formatPeso(deferAmount)} will be borrowed from next month.`;
  }
  const strong = nextMonthPreviewWarning(previewCents);
  if (strong) return strong;
  return `Next month's maximum becomes ${formatPeso(previewCents)} (${formatPeso(deferAmount)} is borrowed from it).`;
}

export function overallAlertToastLine(alert: {
  status: string;
  percent: number;
  deferred_created?: boolean;
  deferred_amount_cents?: number;
  overage_cents?: number;
}): string {
  let line = "";
  if (alert.status === "warning") {
    line = `You're at ${alert.percent}% of your monthly maximum.`;
  } else {
    line = "Monthly maximum reached.";
  }
  if (alert.deferred_created && alert.deferred_amount_cents) {
    line += ` ${formatPeso(alert.deferred_amount_cents)} moved to next month.`;
  }
  return line;
}

export function mergePersistFlags(
  current: {
    allowDuplicate?: boolean;
    acknowledgeLimit?: boolean;
    deferOverage?: boolean;
  },
  next: {
    allowDuplicate?: boolean;
    acknowledgeLimit?: boolean;
    deferOverage?: boolean;
  },
) {
  return {
    allowDuplicate: Boolean(current.allowDuplicate || next.allowDuplicate),
    acknowledgeLimit: Boolean(
      current.acknowledgeLimit ||
        next.acknowledgeLimit ||
        next.deferOverage ||
        current.deferOverage,
    ),
    deferOverage: Boolean(current.deferOverage || next.deferOverage),
  };
}
