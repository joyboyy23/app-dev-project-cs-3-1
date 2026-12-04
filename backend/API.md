# Expense Tracker API

Base URL: `http://127.0.0.1:8000/api/v1`  
Frontend origin: `http://127.0.0.1:3000`  
Money: integer **centavos** (BIGINT). Months: `YYYY-MM`.

## Error shape

All API errors:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "fields": {
      "amount_cents": "must be > 0"
    },
    "details": {}
  }
}
```

`fields` and `details` are optional. `details` is used for structured payloads such as `monthly_limit_reached`.

| Status | Typical `code` |
| --- | --- |
| 401 | `unauthenticated` |
| 404 | `not_found` |
| 409 | `conflict` / `possible_duplicate` / `monthly_limit_reached` |
| 422 | `validation_failed` / `month_locked` / `deferral_not_allowed` |
| 429 | `too_many_requests` |
| 500 | `server_error` |

## Sanctum SPA login flow

1. `GET http://127.0.0.1:8000/sanctum/csrf-cookie` with `Origin: http://127.0.0.1:3000` and `credentials: include` (cookies).
2. Read `XSRF-TOKEN` cookie; send it as header `X-XSRF-TOKEN` (URL-decoded) on mutating requests.
3. Always send `Origin: http://127.0.0.1:3000` and include cookies.
4. `POST /api/v1/auth/login` or `/auth/signup`, then call authenticated routes.

Thunder Client / Postman: enable cookie jar; set Origin header on every request.

---

## Health

### `GET /health`

```json
{ "status": "ok" }
```

---

## Auth

### `POST /auth/signup`

Body: `{ "name", "email", "password" }` (password min 8).  
Creates user + 8 default categories in one transaction. Returns user (201). Rate limited.

### `POST /auth/login`

Body: `{ "email", "password" }`.  
Failure message: `Invalid email or password`. Rate limited (10 / 15 min per IP+email).

### `POST /auth/logout` (auth)

### `GET /auth/me` (auth)

### `PATCH /me` (auth)

Body: `{ "name" }`

### `POST /me/password` (auth)

Body: `{ "current_password", "new_password" }`

### `DELETE /me` (auth)

Body: `{ "password" }` — hard-deletes the user and cascaded data.

**Example user response**

```json
{
  "id": "…",
  "name": "Ada Lovelace",
  "email": "ada@example.com",
  "currency": "PHP",
  "timezone": "Asia/Manila",
  "last_login_at": "2026-03-02T04:00:00+08:00",
  "created_at": "…",
  "updated_at": "…"
}
```

---

## Categories (auth)

### `GET /categories?type=&include_archived=`

### `POST /categories`

Body: `{ "name", "type": "expense"|"income", "icon", "color" }`

### `PATCH /categories/{id}`

Body: `{ "name?", "icon?", "color?", "sort_order?" }` — type cannot change.

### `POST /categories/{id}/archive`

Expense category named `Others` cannot be archived (422).

### `POST /categories/{id}/unarchive`

---

## Transactions (auth)

### `POST /transactions/parse`

Natural-language quick add (Google Gemini). Does **not** create a transaction.

Body: `{ "text": "lunch 150 jollibee yesterday" }` (required, max 500)

Response:

```json
{
  "type": "expense",
  "amount_cents": 15000,
  "category_id": "…",
  "occurred_on": "2026-03-03",
  "note": "jollibee"
}
```

Errors: `quick_add_unavailable` (503, missing/bad Gemini key or quota), `quick_add_parse_failed` (422).

### `POST /transactions`

Body:

```json
{
  "type": "expense",
  "amount_cents": 1500,
  "category_id": "…",
  "occurred_on": "2026-03-01",
  "note": "Lunch",
  "allow_duplicate": false,
  "acknowledge_limit": false,
  "defer_overage": false
}
```

Headers (optional): `Idempotency-Key: <string>`

Response may include `large_amount`, `upcoming`, `budget_alert` (category warning/over; includes `max_hit`, `overage_cents`), and `overall_alert` when the month has an overall limit at `warning`/`reached`/`over`:

```json
"overall_alert": {
  "status": "over",
  "percent": 110,
  "remaining_cents": -1000,
  "overage_cents": 1000,
  "max_hit": true,
  "deferred_created": false
}
```

Duplicate within 60s → 409 `{ "error": { "code": "possible_duplicate", ... } }`.

Expense that would cross / further exceed the monthly maximum → 409 unless `acknowledge_limit=true` (or `defer_overage=true`, which implies acknowledge):

```json
{
  "error": {
    "code": "monthly_limit_reached",
    "message": "…",
    "details": {
      "month": "2026-03",
      "limit_cents": 10000,
      "available_cents": 10000,
      "spent_before_cents": 9000,
      "spent_after_cents": 11000,
      "overage_after_cents": 1000,
      "can_defer": true,
      "next_month_available_preview_cents": 9000
    }
  }
}
```

`defer_overage=true` creates a deferral for the resulting deferrable overage in the same DB transaction. If deferral is not allowed → 422 `deferral_not_allowed` (expense rolled back). Order: validation → duplicate guard → limit check. A 409 is never stored as an idempotent success.

### `GET /transactions/{id}`

### `PATCH /transactions/{id}`

Same optional flags as create (`acknowledge_limit`, `defer_overage`). Limit check runs only when the edit increases total spending in that month.

### `DELETE /transactions/{id}` — soft delete

### `POST /transactions/{id}/restore` — within 30 days only

### `GET /transactions?month=YYYY-MM&category_id=&type=&q=&limit=&cursor=`

```json
{
  "items": [ /* TransactionResource + category subset */ ],
  "day_totals": { "2026-03-01": -1500 },
  "next_cursor": "…"
}
```

Sorted by `occurred_on desc, created_at desc, id`. Default limit 20, max 100.

---

## Dashboard (auth)

### `GET /dashboard?month=YYYY-MM`

```json
{
  "income_cents": 20000,
  "expenses_cents": 10000,
  "net_cents": 10000,
  "spent_percent_of_income": 50,
  "top_categories": [],
  "budgets": [],
  "overall_budget": null,
  "recent": [],
  "is_empty": false
}
```

`overall_budget` matches `GET /budgets/overall` when a resolvable limit exists; otherwise `null`.

---

## Budgets (auth)

### `GET /budgets?month=YYYY-MM`

One row per active expense category with:

- Existing: `limit_cents`, `rollover`, `carry_in_cents`, `available_cents`, `spent_cents`, `remaining_cents`, `percent`, `status` (`ok`|`warning`|`over`), `last_month_spent_cents`
- Additive: `base_limit_cents`, `adjustment_in_cents`, `adjustment_out_cents`, `max_hit`, `overage_cents`

`limit_cents` remains the resolved base budget. `available_cents` uses the adjusted limit (base + in − out) + carry_in. Category `status` thresholds are unchanged; `max_hit` is separate.

### `PUT /budgets/{category_id}?month=YYYY-MM`

Body: `{ "limit_cents", "rollover?" }` — upsert for that month only.

### `DELETE /budgets/{category_id}?month=YYYY-MM`

Removes that month’s budget row (fallback to earlier months still applies on read).

### `GET /budgets/adjustments?month=YYYY-MM`

Active (non-deleted) adjustments for the month, each with `id`, `month`, `amount_cents`, `from_category`, `to_category`.

### `POST /budgets/adjustments`

Body: `{ "month", "from_category_id", "to_category_id", "amount_cents" }`

Current Asia/Manila month only (else 422 `month_locked`). Both categories must be active expense categories with an exact budget row for that month. Amount cannot exceed source remaining. Returns 201 adjustment object.

### `DELETE /budgets/adjustments/{id}`

Soft-delete (undo). Current month only (`month_locked` otherwise). Other users’ ids → 404.

### `GET /budgets/overall?month=YYYY-MM`

```json
{
  "month": "2026-03",
  "limit_cents": 50000,
  "base_limit_cents": 50000,
  "deferred_in_cents": 0,
  "available_cents": 50000,
  "spent_cents": 12000,
  "remaining_cents": 38000,
  "percent": 24,
  "status": "ok",
  "max_hit": false,
  "overage_cents": 0,
  "deferred_out_cents": 0,
  "deferrable_cents": 0,
  "can_defer": false,
  "next_month_available_preview_cents": null,
  "category_limits_total_cents": 30000,
  "deferrals_in": [],
  "deferrals_out": []
}
```

Overall `status`: `ok` &lt;80%, `warning` 80–99%, `reached` when spent == available, `over` above. `available_cents` may be negative (loan). Lookup: exact month row else most recent earlier row.

### `PUT /budgets/overall?month=YYYY-MM`

Body: `{ "limit_cents" }` — upsert for that month only. Returns the overall payload.

### `DELETE /budgets/overall?month=YYYY-MM`

Removes that month’s overall budget row.

### `POST /budgets/overall/defer?month=YYYY-MM`

Body: `{ "amount_cents?" }` — default = `deferrable_cents`. Current month only; requires an overall limit. Creates a deferral from M → M+1.

### `DELETE /budgets/overall/deferrals/{id}`

Soft-delete undo for a deferral created in the current month.

### `GET /budgets/summary?month=YYYY-MM`

```json
{
  "attention_count": 2,
  "overall_max_hit": true,
  "category_ids_max_hit": ["…"]
}
```

Lightweight payload for the nav attention badge.
