import Link from "next/link";

export default function NotFound() {
  return (
    <div className="flex min-h-full flex-1 flex-col items-center justify-center bg-bg px-4 text-center">
      <p className="text-sm tracking-wide text-primary uppercase">404</p>
      <h1 className="mt-2 text-2xl font-semibold text-text">Page not found</h1>
      <p className="mt-2 max-w-sm text-sm text-text-muted">
        That page isn’t here. Let’s get you back to your dashboard.
      </p>
      <Link
        href="/dashboard"
        className="mt-6 rounded-xl bg-primary px-4 py-2.5 text-sm font-medium text-bg"
      >
        Go to dashboard
      </Link>
    </div>
  );
}
