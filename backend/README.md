# Expense Tracker — Backend

Laravel API for **Expense Tracker** (*Track. Manage. Save.*). JSON API at `http://127.0.0.1:8000/api/v1` with Sanctum SPA cookie auth for a frontend at `http://127.0.0.1:3000`.

## Prerequisites

- PHP 8.3+
- Composer 2
- PostgreSQL 14+
- Extensions: `pgsql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`

## Create databases

```bash
psql -h 127.0.0.1 -U postgres -c "CREATE DATABASE expense_tracker;"
psql -h 127.0.0.1 -U postgres -c "CREATE DATABASE expense_tracker_test;"
```

## Setup

```bash
cd backend
cp .env.example .env
# Edit .env: DB_USERNAME / DB_PASSWORD (and matching values in .env.testing / phpunit.xml)

composer install
php artisan key:generate
php artisan migrate
```

## Run the API

```bash
php artisan serve --host=127.0.0.1 --port=8000
```

Health check: [http://127.0.0.1:8000/api/v1/health](http://127.0.0.1:8000/api/v1/health)

## Tests

```bash
php artisan test
```

Uses database `expense_tracker_test` (see `.env.testing` / `phpunit.xml`).

## Docs

- Endpoint reference: [API.md](API.md)
- Architecture decisions: [../DECISIONS.md](../DECISIONS.md)

## Scheduled jobs

`transactions:purge` runs daily (soft-deleted transactions older than 30 days). In local/dev, run the scheduler with:

```bash
php artisan schedule:work
```
