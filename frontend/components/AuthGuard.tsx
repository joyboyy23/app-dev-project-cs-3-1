"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, type ReactNode } from "react";
import { Skeleton } from "@/components/ui/Skeleton";
import { useAuth } from "@/lib/auth";

export function RequireAuth({ children }: { children: ReactNode }) {
  const { data: user, isLoading, isError } = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();

  useEffect(() => {
    if (isLoading) return;
    if (!user || isError) {
      const next = encodeURIComponent(
        pathname + (searchParams.toString() ? `?${searchParams}` : ""),
      );
      router.replace(`/login?next=${next}`);
    }
  }, [user, isLoading, isError, router, pathname, searchParams]);

  if (isLoading) {
    return (
      <div className="flex min-h-full flex-1 flex-col gap-4 bg-bg p-6">
        <Skeleton className="h-10 w-48" />
        <Skeleton className="h-40 w-full" />
        <Skeleton className="h-40 w-full" />
      </div>
    );
  }

  if (!user) return null;

  return <>{children}</>;
}

export function GuestOnly({ children }: { children: ReactNode }) {
  const { data: user, isLoading, isFetched } = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (isLoading) return;
    if (user) {
      router.replace("/dashboard");
    }
  }, [user, isLoading, router]);

  if (isLoading || (isFetched && user)) {
    return (
      <div className="flex min-h-full flex-1 items-center justify-center bg-bg p-6">
        <Skeleton className="h-72 w-full max-w-md" />
      </div>
    );
  }

  return <>{children}</>;
}
