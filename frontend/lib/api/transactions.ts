import { api } from "@/lib/api/client";
import type { Transaction, TransactionListResponse } from "@/lib/api/types";

export function listTransactions(params: {
  month?: string;
  category_id?: string;
  type?: "expense" | "income";
  q?: string;
  limit?: number;
  cursor?: string;
}) {
  const q = new URLSearchParams();
  if (params.month) q.set("month", params.month);
  if (params.category_id) q.set("category_id", params.category_id);
  if (params.type) q.set("type", params.type);
  if (params.q) q.set("q", params.q);
  if (params.limit) q.set("limit", String(params.limit));
  if (params.cursor) q.set("cursor", params.cursor);
  const qs = q.toString();
  return api.get<TransactionListResponse>(`/transactions${qs ? `?${qs}` : ""}`);
}

export type TransactionWriteBody = {
  type: "expense" | "income";
  amount_cents: number;
  category_id: string;
  occurred_on: string;
  note?: string | null;
  allow_duplicate?: boolean;
  acknowledge_limit?: boolean;
  defer_overage?: boolean;
};

export type QuickAddDraft = {
  type: "expense" | "income";
  amount_cents: number;
  category_id: string;
  occurred_on: string;
  note: string | null;
};

export function parseQuickAdd(text: string) {
  return api.post<QuickAddDraft>("/transactions/parse", { text });
}

export function createTransaction(
  body: TransactionWriteBody,
  idempotencyKey?: string,
) {
  return api.post<Transaction>("/transactions", body, {
    headers: idempotencyKey
      ? { "Idempotency-Key": idempotencyKey }
      : undefined,
  });
}

export function updateTransaction(
  id: string,
  body: Partial<TransactionWriteBody>,
) {
  return api.patch<Transaction>(`/transactions/${id}`, body);
}

export function deleteTransaction(id: string) {
  return api.delete<{ message: string }>(`/transactions/${id}`);
}

export function restoreTransaction(id: string) {
  return api.post<Transaction>(`/transactions/${id}/restore`);
}
