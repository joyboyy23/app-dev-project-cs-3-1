"use client";

import { OctagonAlert } from "lucide-react";
import { cn } from "@/lib/cn";

export function MaxHitWarning({
  className,
  label = "Maximum reached",
}: {
  className?: string;
  label?: string;
}) {
  return (
    <div
      className={cn(
        "inline-flex items-center gap-2 rounded-xl bg-expense-soft px-2.5 py-1.5 text-expense",
        "shadow-[0_0_16px_rgba(255,92,122,0.22)]",
        "motion-safe:animate-pulse",
        className,
      )}
      aria-label={label}
    >
      <OctagonAlert className="h-4 w-4 shrink-0" aria-hidden />
      <span className="text-xs font-medium">{label}</span>
    </div>
  );
}
