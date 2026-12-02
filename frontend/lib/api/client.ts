const API_BASE = "/api/v1";

export type ApiErrorBody = {
  error: {
    code: string;
    message: string;
    fields?: Record<string, string[]>;
  };
};

export class ApiError extends Error {
  readonly code: string;
  readonly status: number;
  readonly fields?: Record<string, string[]>;

  constructor(
    status: number,
    body: ApiErrorBody["error"] | { code?: string; message?: string; fields?: Record<string, string[]> },
  ) {
    super(body.message ?? "Request failed");
    this.name = "ApiError";
    this.status = status;
    this.code = body.code ?? "unknown";
    this.fields = body.fields;
  }
}

export function getCookie(name: string): string | null {
  if (typeof document === "undefined") return null;
  const match = document.cookie
    .split("; ")
    .find((row) => row.startsWith(`${name}=`));
  if (!match) return null;
  return decodeURIComponent(match.slice(name.length + 1));
}

export async function ensureCsrf(): Promise<void> {
  await fetch("/sanctum/csrf-cookie", {
    method: "GET",
    credentials: "include",
    headers: { Accept: "application/json" },
  });
}

type HttpMethod = "GET" | "POST" | "PUT" | "PATCH" | "DELETE";

function isMutating(method: HttpMethod): boolean {
  return method !== "GET";
}

function shouldRedirectOn401(): boolean {
  if (typeof window === "undefined") return false;
  const path = window.location.pathname;
  return path !== "/login" && path !== "/signup";
}

export async function apiRequest<T = unknown>(
  method: HttpMethod,
  path: string,
  body?: unknown,
): Promise<T> {
  if (isMutating(method)) {
    await ensureCsrf();
  }

  const headers: Record<string, string> = {
    Accept: "application/json",
  };

  if (body !== undefined) {
    headers["Content-Type"] = "application/json";
  }

  if (isMutating(method)) {
    const xsrf = getCookie("XSRF-TOKEN");
    if (xsrf) {
      headers["X-XSRF-TOKEN"] = xsrf;
    }
  }

  const normalized = path.startsWith("/") ? path : `/${path}`;
  const res = await fetch(`${API_BASE}${normalized}`, {
    method,
    credentials: "include",
    headers,
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });

  if (res.status === 401 && shouldRedirectOn401()) {
    window.location.href = "/login";
    throw new ApiError(401, { code: "unauthenticated", message: "Unauthenticated" });
  }

  if (res.status === 204) {
    return undefined as T;
  }

  const contentType = res.headers.get("content-type") ?? "";
  const isJson = contentType.includes("application/json");
  const data = isJson ? await res.json() : null;

  if (!res.ok) {
    const err =
      data && typeof data === "object" && "error" in data
        ? (data as ApiErrorBody).error
        : { code: "http_error", message: res.statusText || "Request failed" };
    throw new ApiError(res.status, err);
  }

  return data as T;
}
