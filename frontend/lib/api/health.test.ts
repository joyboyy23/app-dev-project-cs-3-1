import { describe, expect, it, vi, beforeEach, afterEach } from "vitest";
import { fetchHealth } from "./health";

describe("fetchHealth via API client", () => {
  beforeEach(() => {
    vi.stubGlobal(
      "fetch",
      vi.fn(async () =>
        new Response(JSON.stringify({ status: "ok" }), {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }),
      ),
    );
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("calls /api/v1/health with credentials", async () => {
    const data = await fetchHealth();
    expect(data).toEqual({ status: "ok" });
    expect(fetch).toHaveBeenCalledWith(
      "/api/v1/health",
      expect.objectContaining({
        method: "GET",
        credentials: "include",
      }),
    );
  });
});
