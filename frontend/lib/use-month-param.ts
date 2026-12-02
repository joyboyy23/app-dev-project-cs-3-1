"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { currentMonth } from "@/lib/month";

export function useMonthParam() {
  const router = useRouter();
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const month = searchParams.get("month") || currentMonth();

  const setMonth = (next: string) => {
    const params = new URLSearchParams(searchParams.toString());
    params.set("month", next);
    router.replace(`${pathname}?${params.toString()}`);
  };

  return { month, setMonth };
}
