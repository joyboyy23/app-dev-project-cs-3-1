# Expense Tracker — Frontend

Next.js App Router UI for **Expense Tracker** (*Track. Manage. Save.*).

## Prerequisites

- Node.js 20+
- Backend API running at `http://127.0.0.1:8000`

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

## Setup

```bash
cd frontend
cp .env.local.example .env.local
npm install
```

`.env.local` should contain:

```
API_URL=http://127.0.0.1:8000
```

## Develop

Always use **127.0.0.1**, not localhost:

```bash
npm run dev -- -H 127.0.0.1
```

Open [http://127.0.0.1:3000](http://127.0.0.1:3000). The Next.js rewrites proxy `/api/*` and `/sanctum/*` to the Laravel API so cookies stay same-origin.

## Budgets UI notes

- Dark theme only. Money is integer centavos via `lib/money.ts`.
- Budgets page: monthly maximum card, Cover it sheet, red max-hit warnings, attention banner.
- Nav Budgets item shows a red attention dot from `GET /budgets/summary` for the current Asia/Manila month.
- Add/Edit transaction sheet handles `monthly_limit_reached` with Stop / Add anyway / Add & move.

## Quality checks

```bash
npm test
npm run lint
npx tsc --noEmit
npm run build
```
