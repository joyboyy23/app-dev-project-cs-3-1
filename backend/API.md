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
    }
  }
}
```

| Status | Typical `code` |
| --- | --- |
| 401 | `unauthenticated` |
| 404 | `not_found` |
| 409 | `conflict` / `possible_duplicate` |
| 422 | `validation_failed` |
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

### `POST /transactions`

Body:

```json
{
  "type": "expense",
  "amount_cents": 1500,
  "category_id": "…",
  "occurred_on": "2026-03-01",
  "note": "Lunch",
  "allow_duplicate": false
}
```

Headers (optional): `Idempotency-Key: <string>`

Response may include `large_amount`, `upcoming`, and `budget_alert` (expenses at warning/over).

Duplicate within 60s → 409 `{ "error": { "code": "possible_duplicate", ... } }`.

### `GET /transactions/{id}`

### `PATCH /transactions/{id}`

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
  "recent": [],
  "is_empty": false
}
```

---

## Budgets (auth)

### `GET /budgets?month=YYYY-MM`

One row per active expense category with `limit_cents`, `rollover`, `carry_in_cents`, `available_cents`, `spent_cents`, `remaining_cents`, `percent`, `status` (`ok`|`warning`|`over`), `last_month_spent_cents`.

### `PUT /budgets/{category_id}?month=YYYY-MM`

Body: `{ "limit_cents", "rollover?" }` — upsert for that month only.

### `DELETE /budgets/{category_id}?month=YYYY-MM`

Removes that month’s budget row (fallback to earlier months still applies on read).
