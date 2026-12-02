import type { ReactNode } from "react";
import { cn } from "@/lib/cn";

export function SectionLabel({
  children,
  className,
}: {
  children: ReactNode;
  className?: string;
}) {
  return (
    <p
      className={cn(
        "text-xs font-medium tracking-[0.14em] text-text-muted uppercase",
        className,
      )}
    >
      {children}
    </p>
  );
}
