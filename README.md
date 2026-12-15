# Expense Tracker

**Track. Manage. Save.**

A web-based personal finance app for recording income and expenses, organizing them by category, reviewing monthly summaries, and monitoring budget limits. Amounts are in Philippine pesos (PHP); dates use the Asia/Manila time zone.

**Live demo:** [https://expense-web-byhm.onrender.com](https://expense-web-byhm.onrender.com)

## Course project

BSCS 3-1 · Sorsogon State University – Bulan Campus  
Instructor: Ms/Mrs. Ceilo Gabotero

**Members**

- Joenilo Estillero
- John Lloyd Gerebit
- Christian Mark Sta Ana
- Aron Hona
- John Lawrenze Gipanao

## Features

- Account registration, sign-in, sign-out, profile name/password updates, and account deletion
- Add, view, edit, search, filter, and delete income and expense transactions (limited-time undo after delete)
- Create, edit, archive, and restore income and expense categories
- Dashboard for a selected month: income, expenses, net, spending overview, top categories, budget highlights, and recent activity
- Monthly category budgets and an overall spending maximum, with optional unused-budget rollover, “Cover it” transfers, and eligible next-month overspending adjustments
- Optional Quick Add: type a short note (e.g. `lunch 150 jollibee yesterday`); Gemini drafts the fields for review before saving; manual entry always works if AI is unavailable
- Responsive dark UI: side menu on desktop, bottom menu on phone

## Tech stack

| Layer | Technologies |
| --- | --- |
| Frontend | Next.js 16.4.2, React 19.3, TypeScript, Tailwind CSS, TanStack Query, React Hook Form, Zod |
| Backend | Laravel 13.17, PHP 8.3, Laravel Sanctum |
| Database | PostgreSQL (hosted on Supabase) |
| AI | Google Gemini (Quick Add) |
| Hosting | Render |

## Project layout

```
frontend/   # Next.js app (browser UI; proxies /api and /sanctum to Laravel)
backend/    # Laravel API and business rules
```

## Local development

Configure `.env` in `backend/` (and any needed frontend env) for the database and optional `GEMINI_API_KEY` before running.

**Backend**

```bash
cd backend
php artisan serve --host=127.0.0.1 --port=8000
```

**Frontend**

```bash
cd frontend
npm run dev -- -H 127.0.0.1
```

## Scope

Built for one personal account at a time. No shared household accounts, bank sync/import, currency selector, or native mobile app — it is a responsive website with PHP-only amounts.
