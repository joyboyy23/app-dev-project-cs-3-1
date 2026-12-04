# Deploying Expense Tracker to Render

**Your system is two services and one database.** The browser talks only to the Next.js app. Next proxies `/api` and `/sanctum` to Laravel, which talks to Postgres. This works in your favor: cookies stay same-origin, so Sanctum SPA auth works with no CORS or cookie-domain fights.

```
Browser → expense-web (Render Node) → expense-api (Render Docker, Laravel) → Supabase Postgres
```

Render has no native PHP runtime, so Laravel needs Docker. Next.js uses Render's Node runtime, with no Docker needed. Postgres lives on **Supabase** (not Render’s free DB, which expires after 30 days). Auth stays **Laravel Sanctum** — Supabase is the database only.

---

## Phase 1: Branches (production vs. development)

| Branch | Role |
|---|---|
| `main` | Production. Render auto-deploys from it. Nobody commits directly. |
| `develop` | Integration branch. All work merges here first. |
| `feature/*` | Short-lived work branches cut from `develop`. |

```bash
git checkout main            # use `git branch -M main` first if yours is called master
git pull
git checkout -b develop
git push -u origin develop

# the deployment work itself goes on a feature branch
git checkout -b feature/render-deploy develop
```

On GitHub, go to Settings → Branches and protect `main`: require a pull request before merging. That gives you one gate between "working" and "live".

**Flow:** `feature/x` → PR → `develop` → PR → `main` → Render deploys.

**Production hotfixes:** branch from `main` as `hotfix/...`, PR into `main`, then merge the same fix back into `develop` so branches stay aligned.

---

## Phase 2: Add the deployment files (on `feature/render-deploy`)

### 2.1 `backend/Dockerfile`

```dockerfile
FROM serversideup/php:8.3-fpm-nginx

# Runs migrations and optimizes Laravel on every container start
ENV AUTORUN_ENABLED=true

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .

USER www-data
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist
```

This image bundles nginx and PHP-FPM and includes `pdo_pgsql`. It listens on port **8080**.

### 2.2 `backend/.dockerignore`

```
vendor
node_modules
.env
.env.testing
.git
storage/logs/*
storage/framework/cache/data/*
storage/framework/sessions/*
storage/framework/views/*
```

### 2.3 One-line change in `backend/bootstrap/app.php`

Render sits in front of Laravel, and Next sits in front of that. Trusting the proxies lets Laravel see the real client IP. Your login rate limiter keys on IP, so without this every user shares Next's IP.

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->statefulApi();
    $middleware->trustProxies(at: '*');
})
```

### 2.4 `render.yaml` (repo root)

Pick **unique** service names. The URL becomes `https://<name>.onrender.com`. I use `joyboy-expense-*` below, so rename those.

There is **no** `databases:` block — Postgres is Supabase. `DB_URL` is filled manually in Render (`sync: false`).

```yaml
services:
  - type: web
    name: joyboy-expense-api
    runtime: docker
    plan: free
    branch: main
    dockerfilePath: ./backend/Dockerfile
    dockerContext: ./backend
    healthCheckPath: /api/v1/health
    autoDeployTrigger: commit
    envVars:
      - key: PORT
        value: "8080"
      - key: APP_NAME
        value: Expense Tracker
      - key: APP_ENV
        value: production
      - key: APP_DEBUG
        value: "false"
      - key: APP_TIMEZONE
        value: Asia/Manila
      - key: APP_KEY
        sync: false
      - key: APP_URL
        sync: false
      - key: FRONTEND_URL
        sync: false
      - key: LOG_CHANNEL
        value: stderr
      - key: DB_CONNECTION
        value: pgsql
      - key: DB_URL
        sync: false
      - key: SESSION_DRIVER
        value: database
      - key: SESSION_LIFETIME
        value: "43200"
      - key: SESSION_DOMAIN
        value: "null"
      - key: SESSION_SECURE_COOKIE
        value: "true"
      - key: SESSION_SAME_SITE
        value: lax
      - key: SANCTUM_STATEFUL_DOMAINS
        sync: false
      - key: CACHE_STORE
        value: database
      - key: QUEUE_CONNECTION
        value: database
      - key: HASH_DRIVER
        value: argon2id
      - key: GEMINI_API_KEY
        sync: false
      - key: GEMINI_BASE_URL
        value: https://generativelanguage.googleapis.com/v1beta
      - key: GEMINI_MODEL
        value: gemini-2.5-flash-lite

  - type: web
    name: joyboy-expense-web
    runtime: node
    plan: free
    branch: main
    rootDir: frontend
    buildCommand: npm ci --include=dev && npm run build
    startCommand: npm start
    autoDeployTrigger: commit
    envVars:
      - key: NODE_VERSION
        value: "22"
      - key: API_URL
        sync: false
```

Commit, then merge into `develop` and `main`:

```bash
git add .
git commit -m "chore: add Render deployment (Dockerfile, render.yaml)"
git push -u origin feature/render-deploy
# open PR → develop, merge; then PR develop → main, merge
```

---

## Phase 3: Supabase Postgres

1. In Supabase: **Project Settings → Database → Connection string**.
2. Copy the **Session pooler** URI (pooler host, port **5432**).  
   Do **not** use Transaction mode (port **6543**) — it fights Laravel prepared statements and sessions unless you add PDO workarounds.
3. Append `?sslmode=require` if the URI does not already include SSL.
4. Database name is usually `postgres` (Supabase default). Fine for this app; Laravel migrations create tables in `public`.
5. Do **not** commit the password or URI. Paste into Render only as `DB_URL`.

First API deploy with `AUTORUN_ENABLED=true` runs `php artisan migrate` against Supabase.

Example shape (password redacted):

```
postgresql://postgres.YOUR_REF:YOUR_PASSWORD@aws-0-REGION.pooler.supabase.com:5432/postgres?sslmode=require
```

---

## Phase 4: Deploy on Render

1. Generate your app key locally and copy the full output, including `base64:`:
   ```bash
   cd backend && php artisan key:generate --show
   ```
2. In Render: **New → Blueprint** → connect your GitHub repo → select branch `main`.
3. Render will ask for the `sync: false` values. Fill them like this (using your real names):

| Variable | Value |
|---|---|
| `APP_KEY` | the key from step 1 |
| `APP_URL` | `https://joyboy-expense-api.onrender.com` |
| `FRONTEND_URL` | `https://joyboy-expense-web.onrender.com` |
| `SANCTUM_STATEFUL_DOMAINS` | `joyboy-expense-web.onrender.com` (host only, no `https://`) |
| `DB_URL` | Supabase Session pooler URI + `sslmode=require` |
| `API_URL` | `https://joyboy-expense-api.onrender.com` |
| `GEMINI_API_KEY` | Google AI Studio key for NL quick add |

4. Click apply. The first build takes a few minutes.

**If Render added a suffix to a URL** because the name was taken, open each service, correct the variables above, and let it redeploy. `API_URL` is baked into Next's rewrites at *build* time, which is why the redeploy matters.

---

## Phase 5: Verify

```bash
curl https://joyboy-expense-api.onrender.com/api/v1/health
# {"status":"ok"}
```

Then open the web URL, sign up, add a transaction, and refresh. If you stay logged in, cookies and sessions work.

**Common failures:**
- **419 or login loops:** `SANCTUM_STATEFUL_DOMAINS` doesn't exactly match the frontend host, or `SESSION_DOMAIN` isn't `null`.
- **Frontend gets 500 or 502 on `/api`:** `API_URL` is wrong or missing at build time. Fix it and redeploy.
- **API won't go live:** check that `PORT=8080` is set and read the deploy logs for a missing `APP_KEY` or bad `DB_URL`.
- **DB connection errors:** confirm Session pooler (port 5432), password URL-encoding, and `sslmode=require`.

---

## Phase 6: Daily workflow after launch

```bash
git checkout develop && git pull
git checkout -b feature/my-change
# ...work, test locally: php artisan test / npm test...
git push -u origin feature/my-change
# PR → develop (merge)
# when ready to release: PR develop → main (merge) → Render deploys automatically
```

Local `.env` / `.env.local` stay on your machine. Production env vars stay in Render. Routine code updates do **not** require changing settings.

Optional staging: make a `render.dev.yaml` with `branch: develop` and `-dev` service names, then create a second Blueprint pointing at that file. Be aware of the free-tier cost below before doing this.

---

## Things to know (the honest limits of free tier)

- **Cold starts:** free web services sleep after about 15 minutes idle, and the first request can take around 50 seconds. A cheap paid plan removes this.
- **Database:** Supabase free Postgres persists; you are not using Render’s 30-day free Postgres.
- **`transactions:purge`** (your daily scheduled command) won't run, because Render cron jobs are paid. Nothing breaks, since soft-deleted rows just stay in the table. When you want it, add a Render Cron Job running `php artisan transactions:purge`.
- **Never commit** `.env`, `APP_KEY`, the Supabase connection string, or `GEMINI_API_KEY`. Your `.gitignore` already protects `.env`.
- **Quick add:** Laravel calls Google Gemini server-side (`GEMINI_*` on the API service only). Get a free key at https://aistudio.google.com/apikey. Without the key, Parse returns `quick_add_unavailable`.

Start with Phase 1, and the rest follows in order. If a build fails, paste me the log from Render and we will read it together.
