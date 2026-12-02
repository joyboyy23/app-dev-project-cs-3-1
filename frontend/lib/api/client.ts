import type { FieldValues, Path, UseFormSetError } from "react-hook-form";

const API_BASE = "/api/v1";

export type ApiErrorBody = {
  error: {
    code: string;
    message: string;
    fields?: Record<string, string>;
    details?: Record<string, unknown>;
  };
};

export class ApiError extends Error {
  readonly code: string;
  readonly status: number;
  readonly fields?: Record<string, string>;
  readonly details?: Record<string, unknown>;

  constructor(
    status: number,
    body:
      | ApiErrorBody["error"]
      | {
          code?: string;
          message?: string;
          fields?: Record<string, string>;
          details?: Record<string, unknown>;
        },
  ) {
    super(body.message ?? "Request failed");
    this.name = "ApiError";
    this.status = status;
    this.code = body.code ?? "unknown";
    this.fields = body.fields;
    this.details = body.details;
  }
}

type UnauthorizedHandler = () => void;

let onUnauthorized: UnauthorizedHandler | null = null;

export function setUnauthorizedHandler(handler: UnauthorizedHandler | null) {
  onUnauthorized = handler;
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

export type ApiRequestOptions = {
  body?: unknown;
  headers?: Record<string, string>;
};

export async function apiRequest<T = unknown>(
  method: HttpMethod,
  path: string,
  options: ApiRequestOptions = {},
): Promise<T> {
  const { body, headers: extraHeaders } = options;

  if (isMutating(method)) {
    await ensureCsrf();
  }

  const headers: Record<string, string> = {
    Accept: "application/json",
    ...extraHeaders,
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
    onUnauthorized?.();
    if (typeof window !== "undefined") {
      const next = encodeURIComponent(
        window.location.pathname + window.location.search,
      );
      // Full navigation clears in-memory state after auth loss outside React trees.
      // eslint-disable-next-line @next/next/no-location-assign-relative-destination -- intentional hard redirect on 401
      window.location.assign(`/login?next=${next}`);
    }
    throw new ApiError(401, {
      code: "unauthenticated",
      message: "Unauthenticated",
    });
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
        : {
            code: "http_error",
            message: res.statusText || "Request failed",
          };
    throw new ApiError(res.status, err);
  }

  return data as T;
}

export function applyApiFieldErrors<T extends FieldValues>(
  setError: UseFormSetError<T>,
  fields?: Record<string, string>,
): void {
  if (!fields) return;
  for (const [name, message] of Object.entries(fields)) {
    setError(name as Path<T>, { type: "server", message });
  }
}

export const api = {
  get: <T>(path: string, options?: ApiRequestOptions) =>
    apiRequest<T>("GET", path, options),
  post: <T>(path: string, body?: unknown, options?: Omit<ApiRequestOptions, "body">) =>
    apiRequest<T>("POST", path, { ...options, body }),
  put: <T>(path: string, body?: unknown, options?: Omit<ApiRequestOptions, "body">) =>
    apiRequest<T>("PUT", path, { ...options, body }),
  patch: <T>(path: string, body?: unknown, options?: Omit<ApiRequestOptions, "body">) =>
    apiRequest<T>("PATCH", path, { ...options, body }),
  delete: <T>(path: string, body?: unknown, options?: Omit<ApiRequestOptions, "body">) =>
    apiRequest<T>("DELETE", path, { ...options, body }),
};
