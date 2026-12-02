import type { ProgressTone } from "@/components/ui/ProgressBar";

export function statusToTone(
  status: "ok" | "warning" | "over" | null | undefined,
): ProgressTone {
  if (status === "warning") return "warning";
  if (status === "over") return "over";
  return "ok";
}
