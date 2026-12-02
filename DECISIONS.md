# Expense Tracker — Architecture Decisions

## Stack

| Layer | Choice | Notes |
| --- | --- | --- |
| Backend | **Laravel 13** | PHP 8.3+, Sanctum for SPA cookie auth |
| Tests | **PHPUnit** (not Pest) | Ships with the skeleton; keep Feature/Unit suites |
| Database | **PostgreSQL** | Connection name: `pgsql` (`DB_CONNECTION=pgsql`) |
| Frontend | **Next.js 16 App Router** | SPA talks to Laravel via Next rewrites on `127.0.0.1` only |
| Money | **BIGINT centavos** | Store amounts as integer centavos (e.g. ₱12.50 → `1250`); never floats |
| Timezone | **Asia/Manila** | `APP_TIMEZONE=Asia/Manila` → `config/app.php` |
| Auth | **Sanctum SPA** | Cookie/session auth; `SANCTUM_STATEFUL_DOMAINS=127.0.0.1:3000`; Next rewrites proxy `/api` to Laravel |
| Password hashing | **argon2id** | `HASH_DRIVER=argon2id` via published `config/hashing.php` |
| UI theme | **Dark theme only** | No light-mode toggle in v1 |

## Local URLs

- API: `http://127.0.0.1:8000` (`APP_URL`)
- Frontend: `http://127.0.0.1:3000` (`FRONTEND_URL`)
- Session cookie domain: `127.0.0.1` (`SESSION_DOMAIN`)
- CORS: allow `FRONTEND_URL` with credentials

## Databases

- App: `expense_tracker`
- Tests: `expense_tracker_test` (PHPUnit + `.env.testing`; not SQLite memory — needed for partial unique indexes later)

## Domain schema (Step 2)

- **UUID PKs** on all domain tables via `App\Support\HasUuids` (users, categories, transactions, budgets, idempotency_keys). Sessions `user_id` is uuid (nullable, indexed, no FK). Sanctum `personal_access_tokens` uses `uuidMorphs('tokenable')`.
- **Category archive** uses `archived_at` (not SoftDeletes). Partial unique index: `(user_id, type, lower(name)) WHERE archived_at IS NULL`.
- **Transaction → category** FK uses `ON DELETE RESTRICT` so categories with history cannot be hard-deleted.
- **Money** columns: `amount_cents` / `limit_cents` as `BIGINT` with CHECK constraints (`amount_cents > 0`, `limit_cents >= 0`).
- **Budget month** stored as `DATE` constrained to day = 1 (`EXTRACT(DAY FROM month) = 1`).
- **Default category icons** (short string names for UI mapping): expense — `food`, `car`, `receipt`, `bag`, `dots`; income — `wallet`, `gift`, `coins`. Seeded by `App\Support\DefaultCategories::seedFor(User)` on signup (caller wraps in transaction).

## API resources

- `JsonResource::withoutWrapping()` — responses are flat objects/arrays, not `{ "data": ... }`.

## Auth testing

- Sanctum’s RequestGuard caches the user on the app singleton between HTTP calls in PHPUnit. After logout (or when asserting guest), tests call `actingAsGuest()` / `forgetGuards()` so the next request re-resolves from the session.

## Budgets / rollover

- `BudgetCalculator` computes carry-in on read only (never stored). `carry_in(M) = rollover(M) ? max(0, available(M-1) - spent(M-1)) : 0`. Overspend does not create negative carry. Walk-back capped at 24 months.
- `BudgetReporter` builds the GET `/budgets` and dashboard budget lists via the calculator.

## Budget rules

### Adjustments ("Cover it")

- `budget_adjustments` move limit from one expense category to another within a single calendar month. Soft-delete = undo.
- Only the current Asia/Manila month can create or undo adjustments (`month_locked` 422 otherwise).
- Both categories need an **exact** budget row for that month (fallback alone is not enough).
- Source remaining = available − spent after existing adjustments; amount cannot create source overspend. Checks + insert use a DB transaction with `lockForUpdate`.
- `limit_cents` / `base_limit_cents` remain the resolved base budget row. Effective limit = base + adjustment_in − adjustment_out. `available_cents` uses the effective limit. Rollover walks use adjusted available.

### `max_hit`

- Extra boolean; does **not** change category `status` thresholds (`ok` &lt;80%, `warning` 80–100%, `over` &gt;100%).
- Category: `max_hit` when spent ≥ available and (available &gt; 0 or spent &gt; 0). `overage_cents` = max(0, spent − max(0, available)).

### Overall maximum / deferrals (loan semantics)

- `overall_budgets` store a per-month overall spending cap (lookup: exact month else most recent earlier row).
- `available(M) = limit(M) − deferred_in(M)`. Available may be **negative** (loan); never silently clamped. Percent = 100 when available ≤ 0.
- Overall `status`: `ok` &lt;80%, `warning` 80–99%, `reached` when spent == available, `over` when spent &gt; available. `max_hit` for `reached`/`over`.
- Deferrals (`budget_deferrals`) move overage from current month M to M+1 as an explicit loan. Soft-delete = undo; **current month only**. If later edits shrink overage below deferred, keep the deferral for Undo.
- Category rollover is independent of overall max/deferrals. `GET /budgets/summary` drives the nav attention badge. Dashboard adds `overall_budget` (null when no limit).

### Transaction monthly-limit hooks

- Expense create/edit may return 409 `monthly_limit_reached` with `error.details` unless `acknowledge_limit=true`. `defer_overage=true` implies acknowledge and creates a deferral in the same DB transaction; if deferral is not allowed, 422 `deferral_not_allowed` rolls back the expense.
- Order: validation → duplicate guard → limit check. 409 responses are never stored as idempotent successes. `ApiError` may include optional `details` alongside `fields`.

## Sessions in tests

- `SESSION_DRIVER=file` in `phpunit.xml` / `.env.testing` so login/logout cookie+session behavior works across HTTP calls.

## Frontend (v1)

- Path is `frontend/` (repo root), same convention as `backend/`.
- API error `fields` are `Record<string, string>` (single message per field), matching `ApiExceptionHandler` / API.md — not Laravel’s default `string[]`.
- `formatPeso` always shows two decimals with thousands separators (`₱1,250.00`).
- `parseToCents` strips commas, rejects >2 decimal places; integer math only.
- Category icon strings from the API map to lucide via `lib/icons.ts` (`food`, `car`, `receipt`, `bag`, `dots`, `wallet`, `gift`, `coins`; fallback `Circle`).

## API errors

All API errors use a single envelope:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "...",
    "fields": { "amount_cents": "must be > 0" },
    "details": {}
  }
}
```

`fields` and `details` are optional. Handled in `App\Exceptions\ApiExceptionHandler` / `ApiError` (wired from `bootstrap/app.php`).
