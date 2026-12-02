"use client";

export default function GlobalError({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  return (
    <div className="flex min-h-full flex-1 flex-col items-center justify-center bg-bg px-4 text-center">
      <h1 className="text-2xl font-semibold text-text">Something went wrong</h1>
      <p className="mt-2 max-w-sm text-sm text-text-muted">
        {error.message || "An unexpected error occurred."}
      </p>
      <button
        type="button"
        onClick={reset}
        className="mt-6 rounded-xl bg-primary px-4 py-2.5 text-sm font-medium text-bg"
      >
        Try again
      </button>
    </div>
  );
}
