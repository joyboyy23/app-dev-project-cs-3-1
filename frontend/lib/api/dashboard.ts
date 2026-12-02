import { api } from "@/lib/api/client";
import type { DashboardResponse } from "@/lib/api/types";

export function fetchDashboard(month: string) {
  return api.get<DashboardResponse>(`/dashboard?month=${encodeURIComponent(month)}`);
}
