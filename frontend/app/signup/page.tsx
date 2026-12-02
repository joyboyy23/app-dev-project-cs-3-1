"use client";

import { Suspense } from "react";
import { GuestOnly } from "@/components/AuthGuard";
import { SignupForm } from "@/components/AuthForms";
import { Skeleton } from "@/components/ui/Skeleton";
import { AuthProvider } from "@/lib/auth";

export default function SignupPage() {
  return (
    <AuthProvider>
      <Suspense
        fallback={
          <div className="flex min-h-full flex-1 items-center justify-center bg-bg p-6">
            <Skeleton className="h-72 w-full max-w-md" />
          </div>
        }
      >
        <GuestOnly>
          <SignupForm />
        </GuestOnly>
      </Suspense>
    </AuthProvider>
  );
}
