import { cn } from "@/lib/cn";

export type ProgressTone = "ok" | "warning" | "over";

const tones: Record<ProgressTone, string> = {
  ok: "bg-primary",
  warning: "bg-amber",
  over: "bg-expense",
};

export function ProgressBar({
  percent,
  status = "ok",
  className,
}: {
  percent: number;
  status?: ProgressTone;
  className?: string;
}) {
  const width = Math.min(Math.max(percent, 0), 100);

  return (
    <div
      className={cn("h-2 w-full overflow-hidden rounded-full bg-surface", className)}
      role="progressbar"
      aria-valuenow={percent}
      aria-valuemin={0}
      aria-valuemax={100}
    >
      <div
        className={cn("h-full rounded-full transition-[width]", tones[status])}
        style={{ width: `${width}%` }}
      />
    </div>
  );
}
