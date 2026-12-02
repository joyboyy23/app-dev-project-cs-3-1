import { render, screen, waitFor } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { describe, expect, it, vi, beforeEach } from "vitest";
import { RequireAuth } from "@/components/AuthGuard";
import { AuthProvider } from "@/lib/auth";

const replace = vi.fn();

vi.mock("next/navigation", () => ({
  useRouter: () => ({ replace, push: vi.fn() }),
  usePathname: () => "/dashboard",
  useSearchParams: () => new URLSearchParams(),
}));

vi.mock("@/lib/api/auth", () => ({
  fetchMe: vi.fn(async () => {
    throw Object.assign(new Error("Unauthenticated"), { status: 401 });
  }),
}));

describe("RequireAuth", () => {
  beforeEach(() => {
    replace.mockClear();
  });

  it("redirects unauthenticated users to login", async () => {
    const client = new QueryClient({
      defaultOptions: { queries: { retry: false } },
    });

    render(
      <QueryClientProvider client={client}>
        <AuthProvider>
          <RequireAuth>
            <div>Secret</div>
          </RequireAuth>
        </AuthProvider>
      </QueryClientProvider>,
    );

    await waitFor(() => {
      expect(replace).toHaveBeenCalled();
    });
    expect(replace.mock.calls[0][0]).toMatch(/^\/login\?next=/);
    expect(screen.queryByText("Secret")).toBeNull();
  });
});
