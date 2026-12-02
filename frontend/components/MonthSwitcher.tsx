"use client";

import { ChevronLeft, ChevronRight } from "lucide-react";
import { addMonths, formatMonthLabel } from "@/lib/month";

export function MonthSwitcher({
  month,
  onChange,
}: {
  month: string;
  onChange: (month: string) => void;
}) {
  return (
    <div className="flex items-center gap-2">
      <button
        type="button"
        aria-label="Previous month"
        onClick={() => onChange(addMonths(month, -1))}
        className="rounded-lg p-2 text-text-muted hover:bg-surface hover:text-text"
      >
        <ChevronLeft className="h-5 w-5" />
      </button>
      <p className="min-w-[9rem] text-center text-sm font-medium text-text">
        {formatMonthLabel(month)}
      </p>
      <button
        type="button"
        aria-label="Next month"
        onClick={() => onChange(addMonths(month, 1))}
        className="rounded-lg p-2 text-text-muted hover:bg-surface hover:text-text"
      >
        <ChevronRight className="h-5 w-5" />
      </button>
    </div>
  );
}
