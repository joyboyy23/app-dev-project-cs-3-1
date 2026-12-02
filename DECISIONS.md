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

## Deferred (later steps)

- Categories / transactions migrations and models
- UUID primary keys on domain tables (`App\Support\HasUuids` is ready; users table left as bigint `id` for now)
- Sessions `user_id` UUID-ready change when users switch to UUIDs
- API `/api/v1` versioning

## API errors

All API errors use a single envelope:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "...",
    "fields": { "amount_cents": "must be > 0" }
  }
}
```

Handled in `App\Exceptions\ApiExceptionHandler` (wired from `bootstrap/app.php`).
