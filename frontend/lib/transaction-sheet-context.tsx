"use client";

import {
  createContext,
  useCallback,
  useContext,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import type { Transaction } from "@/lib/api/types";

type SheetState =
  | { mode: "closed" }
  | { mode: "create"; type?: "expense" | "income"; nonce: string }
  | { mode: "edit"; transaction: Transaction; nonce: string };

type Ctx = {
  state: SheetState;
  openCreate: (type?: "expense" | "income") => void;
  openEdit: (transaction: Transaction) => void;
  close: () => void;
};

const TransactionSheetContext = createContext<Ctx | null>(null);

export function TransactionSheetProvider({ children }: { children: ReactNode }) {
  const [state, setState] = useState<SheetState>({ mode: "closed" });

  const openCreate = useCallback((type: "expense" | "income" = "expense") => {
    setState({ mode: "create", type, nonce: crypto.randomUUID() });
  }, []);

  const openEdit = useCallback((transaction: Transaction) => {
    setState({ mode: "edit", transaction, nonce: crypto.randomUUID() });
  }, []);

  const close = useCallback(() => setState({ mode: "closed" }), []);

  const value = useMemo(
    () => ({ state, openCreate, openEdit, close }),
    [state, openCreate, openEdit, close],
  );

  return (
    <TransactionSheetContext.Provider value={value}>
      {children}
    </TransactionSheetContext.Provider>
  );
}

export function useTransactionSheet() {
  const ctx = useContext(TransactionSheetContext);
  if (!ctx) {
    throw new Error("useTransactionSheet must be used within provider");
  }
  return ctx;
}
