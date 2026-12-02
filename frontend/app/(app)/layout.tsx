"use client";

import type { ReactNode } from "react";
import { Suspense } from "react";
import { AppShell } from "@/components/AppShell";
import { RequireAuth } from "@/components/AuthGuard";
import { Skeleton } from "@/components/ui/Skeleton";
import { TransactionSheetHost } from "@/components/TransactionSheet";
import { AuthProvider } from "@/lib/auth";
import { TransactionSheetProvider } from "@/lib/transaction-sheet-context";

function AuthGuardSkeletonFallback() {
  return (
    <div className="flex min-h-full flex-1 flex-col gap-4 bg-bg p-6">
      <Skeleton className="h-10 w-48" />
      <Skeleton className="h-40 w-full" />
    </div>
  );
}

export default function AppLayout({ children }: { children: ReactNode }) {
  return (
    <AuthProvider>
      <TransactionSheetProvider>
        <Suspense fallback={<AuthGuardSkeletonFallback />}>
          <RequireAuth>
            <AppShell>{children}</AppShell>
            <TransactionSheetHost />
          </RequireAuth>
        </Suspense>
      </TransactionSheetProvider>
    </AuthProvider>
  );
}
