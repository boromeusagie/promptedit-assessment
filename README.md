# Pixelforge Studio

A small Laravel + Inertia (Vue) app that lets users generate images with the Pixelforge API and pay **Pixelforge's cost + 25%**. Each user sees a price estimate before they submit, then the exact amount they were charged.

- **Live app:** https://promptedit.boromeusagie.com
- **Demo login:** `demo@test.com` / `password` (or register a new account)

## Try it in 1 minute

1. Log in with the demo account.
2. Type a prompt, then pick a size and quality. A price range updates as you type.
3. Click **Generate**. The image appears in **History** without a page reload: *submitting → queued → processing → succeeded*.
4. Click a finished image to view it larger. Each card shows the estimated maximum and the exact amount charged.

Failed or rejected generations show **(not charged)**.

## How it works

```
Browser ──POST /generations──▶ Laravel ──queued job──▶ Pixelforge API
   ▲                              ▲                         │
   └── polls own server (2s) ─────┤◀── signed webhook ──────┘
                                  └◀── scheduled reconcile (every minute)
```

| Concern | Where | What it does |
|---|---|---|
| Pricing | `app/Billing/Cost.php` | Exact decimal math with bcmath, no floats. The cost comes from Pixelforge's token usage × its published rates, then × 1.25. |
| Estimate | `Cost::estimate`, `GET /estimate` | Computes a min/max range from the prompt length, size, quality and number of reference images, using Pixelforge's documented token ranges. The max is the most a user can pay. |
| Submission | `app/Jobs/SubmitGeneration.php` | Queued, so the page responds instantly. It retries rate-limit, overload and network errors with backoff (2s → 60s, 8 tries) and sends the **same idempotency key** each time, so a retry can never create a second image. |
| Webhooks | `app/Http/Controllers/PixelforgeWebhookController.php` | Checks the HMAC signature and timestamp (5-minute window). Each event is stored once, so duplicate webhooks are ignored. |
| Status updates | `Generation::syncFromRemote` | One code path for webhooks and polling. Inside a transaction, a status can only move **forward**, and the cost is recorded once, so an out-of-order or late event can't undo a result or charge twice. |
| Safety net | `pixelforge:poll` in `routes/console.php` | Every minute it re-checks generations that have been stuck for over 2 minutes (max 20 per run, staying under the API rate limit), in case a webhook was missed. |
| UI | `resources/js/Pages/Generations/Index.vue` | Polls only while something is still in progress. A native `<dialog>` is used for the image viewer. |

Money is stored as `decimal(20, 11)`. That holds Pixelforge's 9-decimal cost × 1.25 exactly, so nothing is ever rounded.

## Run it locally

Requirements: PHP 8.3+, Composer, Node 20.19+, Docker.

```bash
cp .env.example .env            # then set PIXELFORGE_API_KEY and PIXELFORGE_WEBHOOK_SECRET
docker compose up -d            # Postgres on localhost:5433
composer install
npm install && npm run build
php artisan key:generate
php artisan migrate --seed      # creates the demo user
```

Then run these in three terminals:

```bash
php artisan serve               # http://localhost:8000
php artisan queue:work          # submits generations to Pixelforge
php artisan schedule:work       # runs the reconcile poll every minute
```

Webhooks need a public URL to reach your machine, for example `cloudflared tunnel --url http://localhost:8000`. Point the Pixelforge webhook at `<tunnel-url>/webhooks/pixelforge`. Without a tunnel the app still works, because the scheduled poll picks up results within about 2–3 minutes.

## Tests

```bash
docker compose exec postgres createdb -U pixelforge pixelforge_test   # once
php artisan test
```

The 10 tests cover:

- The documented pricing example, and that the markup stays exact even below a billionth of a dollar
- The estimate's maximum
- Rejection of bad or expired webhook signatures
- The cost being recorded exactly once
- Out-of-order events never moving a status backwards
- Failed and policy-rejected generations being free
- A webhook arriving before the submit request returns
- Retries reusing the same idempotency key

## Trade-offs and what I'd do next

- **Image links expire** on Pixelforge's side. Next I would copy finished images to our own storage.
- **No spend limits or balance yet.** Users are charged per image. Next I would add per-user budgets and an itemised invoice view.
- **The proxy is trusted on every IP** (`trustProxies('*')`), because the app sits behind Cloudflare. In production I'd restrict it to Cloudflare's IP ranges.
- **More edge-case tests**, for example very long prompts and reference image URLs that fail to load.
