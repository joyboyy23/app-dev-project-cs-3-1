import { api } from "@/lib/api/client";

export type HealthResponse = { status: string };

export function fetchHealth() {
  return api.get<HealthResponse>("/health");
}
