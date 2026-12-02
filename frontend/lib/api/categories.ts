import { api } from "@/lib/api/client";
import type { Category } from "@/lib/api/types";

export function listCategories(params?: {
  type?: "expense" | "income";
  include_archived?: boolean;
}) {
  const q = new URLSearchParams();
  if (params?.type) q.set("type", params.type);
  if (params?.include_archived) q.set("include_archived", "true");
  const qs = q.toString();
  return api.get<Category[]>(`/categories${qs ? `?${qs}` : ""}`);
}

export function createCategory(body: {
  name: string;
  type: "expense" | "income";
  icon: string;
  color: string;
}) {
  return api.post<Category>("/categories", body);
}

export function updateCategory(
  id: string,
  body: Partial<{ name: string; icon: string; color: string; sort_order: number }>,
) {
  return api.patch<Category>(`/categories/${id}`, body);
}

export function archiveCategory(id: string) {
  return api.post<Category>(`/categories/${id}/archive`);
}

export function unarchiveCategory(id: string) {
  return api.post<Category>(`/categories/${id}/unarchive`);
}
