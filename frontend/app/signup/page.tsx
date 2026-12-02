import Link from "next/link";

export default function SignupPage() {
  return (
    <div className="flex min-h-full flex-1 items-center justify-center bg-bg px-4 py-12">
      <div className="w-full max-w-md rounded-2xl border border-border bg-card p-8">
        <p className="text-sm font-medium tracking-wide text-primary">
          Expense Tracker
        </p>
        <h1 className="mt-2 text-2xl font-semibold text-text">Create account</h1>
        <p className="mt-1 text-sm text-text-muted">
          Start tracking your spending in minutes.
        </p>

        <form className="mt-8 space-y-4">
          <div>
            <label
              htmlFor="name"
              className="mb-1.5 block text-sm text-text-muted"
            >
              Name
            </label>
            <input
              id="name"
              type="text"
              autoComplete="name"
              placeholder="Your name"
              className="w-full rounded-xl border border-border bg-surface px-3 py-2.5 text-text outline-none placeholder:text-text-muted focus:border-primary"
            />
          </div>
          <div>
            <label
              htmlFor="email"
              className="mb-1.5 block text-sm text-text-muted"
            >
              Email
            </label>
            <input
              id="email"
              type="email"
              autoComplete="email"
              placeholder="you@example.com"
              className="w-full rounded-xl border border-border bg-surface px-3 py-2.5 text-text outline-none placeholder:text-text-muted focus:border-primary"
            />
          </div>
          <div>
            <label
              htmlFor="password"
              className="mb-1.5 block text-sm text-text-muted"
            >
              Password
            </label>
            <input
              id="password"
              type="password"
              autoComplete="new-password"
              placeholder="••••••••"
              className="w-full rounded-xl border border-border bg-surface px-3 py-2.5 text-text outline-none placeholder:text-text-muted focus:border-primary"
            />
          </div>
          <button
            type="button"
            className="mt-2 w-full rounded-xl bg-primary px-4 py-2.5 font-medium text-bg transition-opacity hover:opacity-90"
          >
            Create account
          </button>
        </form>

        <p className="mt-6 text-center text-sm text-text-muted">
          Already have an account?{" "}
          <Link href="/login" className="text-primary hover:underline">
            Sign in
          </Link>
        </p>
      </div>
    </div>
  );
}
