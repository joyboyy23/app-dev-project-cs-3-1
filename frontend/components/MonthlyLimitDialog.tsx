"use client";

import { useEffect, useId, useRef } from "react";
import { Button } from "@/components/ui/Button";
import { formatPeso } from "@/lib/money";
import {
  limitDialogTitle,
  nextMonthPreviewCopy,
  type LimitDetails,
  type LimitDialogOutcome,
} from "@/lib/limit-dialog";

export function MonthlyLimitDialog({
  details,
  entryCents,
  onOutcome,
}: {
  details: LimitDetails;
  entryCents: number;
  onOutcome: (outcome: LimitDialogOutcome) => void;
}) {
  const titleId = useId();
  const stopRef = useRef<HTMLButtonElement>(null);
  const title = limitDialogTitle(details);

  useEffect(() => {
    stopRef.current?.focus();
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        e.preventDefault();
        e.stopPropagation();
        onOutcome("stop");
      }
    };
    document.addEventListener("keydown", onKey, true);
    return () => document.removeEventListener("keydown", onKey, true);
  }, [onOutcome]);

  return (
    <div
      className="fixed inset-0 z-[60] flex items-end justify-center bg-black/70 p-0 md:items-center md:p-4"
      role="presentation"
    >
      <div
        role="alertdialog"
        aria-modal="true"
        aria-labelledby={titleId}
        className="flex w-full max-w-lg flex-col gap-4 rounded-t-2xl border border-border bg-card p-5 md:rounded-2xl"
      >
        <h2 id={titleId} className="text-lg font-semibold text-text">
          {title}
        </h2>
        <dl className="space-y-1.5 text-sm text-text-muted">
          <div className="flex justify-between gap-3">
            <dt>Maximum</dt>
            <dd className="text-text">{formatPeso(details.available_cents)}</dd>
          </div>
          <div className="flex justify-between gap-3">
            <dt>Spent so far</dt>
            <dd className="text-text">
              {formatPeso(details.spent_before_cents)}
            </dd>
          </div>
          <div className="flex justify-between gap-3">
            <dt>This entry</dt>
            <dd className="text-text">{formatPeso(entryCents)}</dd>
          </div>
          <div className="flex justify-between gap-3">
            <dt>Overage after</dt>
            <dd className="text-expense">
              {formatPeso(details.overage_after_cents)}
            </dd>
          </div>
        </dl>

        <div className="flex flex-col gap-2">
          <button
            ref={stopRef}
            type="button"
            className="inline-flex w-full items-center justify-center rounded-xl border border-border bg-surface px-4 py-2.5 text-sm font-medium text-text hover:bg-card"
            onClick={() => onOutcome("stop")}
          >
            Stop
          </button>
          <p className="text-center text-xs text-text-muted">
            Not saved. Your maximum stays safe.
          </p>
          <Button
            variant="ghost"
            className="w-full"
            onClick={() => onOutcome("anyway")}
          >
            Add anyway
          </Button>
          {details.can_defer ? (
            <div className="space-y-1">
              <Button
                className="w-full"
                onClick={() => onOutcome("defer")}
              >
                Add & move {formatPeso(details.overage_after_cents)} to next
                month
              </Button>
              <p className="text-xs text-text-muted">
                {nextMonthPreviewCopy(
                  details.overage_after_cents,
                  details.next_month_available_preview_cents,
                )}
              </p>
            </div>
          ) : null}
        </div>
      </div>
    </div>
  );
}
