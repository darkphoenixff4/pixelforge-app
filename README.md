# PixelForge App

A Laravel, Inertia and Vue app for generating images through the Pixelforge API, built as a take-home assessment for PromptEdit. Users buy credits, see what a prompt will cost before submitting it, and are charged exactly what each generation cost plus a 25% markup. Failed generations are free.

**Live demo:** https://pixelforge-sample-app-develop-3spwyo.laravel.cloud

## Features

- **Generate.** Write a prompt, choose a size and quality, and add up to four reference image URLs. A live estimate shows the expected cost and the most it can cost, and the submit button is disabled when the user can't afford the maximum.
- **History.** Every generation with its live status (queued, retrying, processing, succeeded or failed), its estimated and actual cost, the image, and a plain-language reason when something goes wrong. The page polls only while something is still in progress.
- **Credits.** Balance, held and available credit, a "Buy credits" button ($5, $10 or $25, a fake purchase), and a paginated ledger with running totals in two views:
  - **Balance:** purchases and charges.
  - **Available:** also shows holds and releases.
- **Admin report.** For admins only. Charged, provider cost and profit per day and per user for the last 30 days. Each day's provider cost is checked against Pixelforge's `GET /v1/usage`, with a ✓ or the exact difference. A list shows generations Pixelforge has accepted that haven't finished yet.

## How the money works

Getting every cost exactly right came first.

- **No floating point anywhere.** Amounts are `brick/math` `BigDecimal` values wrapped in `App\Support\Money`. They're stored as `decimal(20,9)`, which matches Pixelforge's 9-decimal prices exactly.
- **Cost is calculated from usage, not trusted.** When a generation succeeds, `PricingCalculator` multiplies the reported token usage by the rates Pixelforge fixed for that generation. The user price is that cost plus 25%, rounded up to the next nanodollar.
- **Hold, then settle.** Submitting holds the estimated *maximum*. On success the actual price is charged and the hold is released. On any failure the hold is released and nothing is charged. Available credit is the balance minus what's held.
- **Display is truncated, storage is exact.** The UI shows 4 decimal places, truncated. Hover over an amount to see all 9.
- **Up-front estimates come from the server only.** The browser asks a debounced estimate endpoint, so there's one implementation of the pricing rules. This also avoids JavaScript counting characters differently from PHP.

## Reliability

The app is built with **event sourcing** (`spatie/laravel-event-sourcing`). Every change is an event, and two aggregates enforce the rules about money and status:

- `GenerationAggregate` takes a generation from queued to processing to succeeded or failed.
  - It ignores a status at or below the current one.
  - Once a generation has succeeded or failed, it ignores everything after.
  - So an out-of-order or repeated webhook can't move a generation backwards, and it can't succeed twice.
- `CreditAccountAggregate` can only charge or release a hold that's still open. A charge can therefore never be recorded twice.

The `generations`, `credit_accounts` and `credit_transactions` tables are read models built by projectors, and they can be rebuilt from the events.

How each of Pixelforge's failure modes is handled:

| Situation | What happens |
|---|---|
| Webhook delivered twice | The event id (`evt_…`) is the primary key of `webhook_deliveries`. A repeat is counted, answered with 204, and not processed again. |
| Webhooks out of order | Status ranks in the aggregate. A late "processing" after "succeeded" does nothing. |
| Webhook arrives before our submit request returns | The generation's id is sent as metadata, so the webhook finds it either way. |
| Webhook never arrives | `generations:reconcile` runs every minute. It asks Pixelforge about any accepted generation that hasn't changed for 2 minutes. |
| Bad or stale signature | `VerifyPixelforgeSignature` checks the HMAC-SHA256 with `hash_equals` and rejects timestamps more than 5 minutes off, with a 400. |
| 429 or 503 when submitting | `SubmitGenerationJob` retries with the same Idempotency-Key, honouring `Retry-After`, for up to 10 minutes. The History card shows "Pixelforge busy – retrying (attempt N)". |
| Retries run out | The generation fails with a clear message, and the hold is released. |
| Rejected outright (content policy, validation) | Fails straight away with Pixelforge's message, and the hold is released. |
| Fails after being accepted | Recorded as failed, and the hold is released. Failures are free. |
| Submit job lost (worker crash) | `generations:reconcile` gives up on any generation that never reached Pixelforge after 15 minutes, so credit is never held forever. |

## Tech stack

- **Backend:** Laravel 13 on PHP 8.5, Fortify (login, registration and password reset), `spatie/laravel-event-sourcing`, `spatie/laravel-data` and `brick/math`.
- **Frontend:** Inertia v3 with Vue 3 and TypeScript, and Element Plus.
  - Wayfinder generates typed route helpers.
  - PHP enums are generated as TypeScript by `php artisan enum:to-typescript`.
  - Both generators run from Vite plugins, so their output is never committed.
- **Infrastructure:** MySQL, and Redis locally or the database driver in production. Laravel Cloud hosts it.
- **Tests:** Pest, with about 380 feature and unit tests.

## Project layout

| Path | Contents |
|---|---|
| `app/Aggregates` | `GenerationAggregate` and `CreditAccountAggregate`: the rules about status and money |
| `app/StorableEvents` | The events those aggregates record |
| `app/Projectors` | Build the read-model tables from events |
| `app/Reactors/SettleCreditsReactor.php` | Charges or releases credit when a generation finishes |
| `app/Services/Pixelforge` | `ApiClient` (HTTP, errors, pricing cache) and `PricingCalculator` |
| `app/Jobs` | `SubmitGenerationJob` (submit and retry) and `ProcessPixelforgeWebhookJob` |
| `app/Http/Controllers/Webhooks` | The webhook endpoint: verify, deduplicate, queue |
| `app/Console/Commands/Generations/ReconcileCommand.php` | The every-minute safety net |
| `app/Support/Money.php` | The money type |
| `resources/js/pages` | Inertia pages: `generations`, `credits`, `admin`, `auth` and `settings` |
| `resources/js/models` | TypeScript classes for each record, converting to and from the JSON the API sends |

## Running locally

You need Podman (or Docker) with Compose, a current Node (developed on Node 26) and pnpm. MySQL, Redis, PHP, the queue worker and the scheduler all run in containers.

1. Copy the environment file:
   ```bash
   cp .env.example .env
   ```
2. Fill in `.env`:
   - `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET`: use a **local** Pixelforge key, separate from the deployed one.
   - Optionally `ADMIN_EMAIL` and `ADMIN_PASSWORD`. Locally they default to `admin@example.com` / `password`.
3. Start the containers:
   ```bash
   podman-compose up -d          # or: docker compose up -d
   ```
4. Install PHP dependencies, generate the app key, and create and seed the database:
   ```bash
   podman exec pixelforge-app_app_1 composer install
   podman exec pixelforge-app_app_1 php artisan key:generate
   podman exec pixelforge-app_app_1 php artisan migrate --seed
   ```
5. Start the frontend:
   ```bash
   pnpm install
   pnpm dev
   ```

The app runs at http://localhost:8000.

To receive webhooks locally, expose port 8000 with a tunnel such as Expose, ngrok or Cloudflare Tunnel. Then set your local key's webhook URL in the Pixelforge dashboard to `https://<tunnel>/webhooks/pixelforge`.

## Testing

```bash
podman exec pixelforge-app_app_1 php artisan test --compact
npx vue-tsc --noEmit
podman exec pixelforge-app_app_1 vendor/bin/pint --dirty
```

The tests use a separate `pixelforge_testing` database. `phpunit.xml` sets both `<env>` and `<server>` values with `force="true"`. The container's own environment variables would otherwise point the tests at the development database.

### Manual testing on a running instance

Pixelforge lets a prompt force a specific behaviour with keywords:

| Keyword | Expected result |
|---|---|
| `[fail]` | Fails after being accepted. No charge, and the hold is released. |
| `[duplicate]` | Webhooks are delivered twice. One charge. |
| `[blocked]` | Rejected by content policy. Fails immediately, with no charge. |
| `[overloaded]` | 503s on submit. The card shows retrying, then succeeds or fails after 10 minutes, with no charge on failure. |
| `[slow]` | Stays in processing longer, then succeeds. |

Afterwards, the admin report's reconciliation should show ✓ for the day, once Pixelforge's usage has caught up.

## Deployment (Laravel Cloud)

- **Build commands:**
  ```
  composer install --no-dev --optimize-autoloader
  corepack enable && pnpm install --frozen-lockfile
  pnpm build
  php artisan optimize
  ```
- **Deploy command:** `php artisan migrate --force`
- **App cluster:**
  - Flex compute, with scale to zero **off**, so the queue worker never sleeps.
  - The scheduler on.
  - One background process: `php artisan queue:work --tries=3 --max-time=3600`.
- **Environment:**
  - `QUEUE_CONNECTION`, `CACHE_STORE` and `SESSION_DRIVER` set to `database`;
  - `INERTIA_SSR_ENABLED=false`;
  - a **separate** production Pixelforge key and webhook secret;
  - `ADMIN_EMAIL` and `ADMIN_PASSWORD`.
- **After the first deploy:**
  - Run `php artisan db:seed --force` to create the admin. It refuses to run in production without `ADMIN_PASSWORD`.
  - Point the production key's webhook at `/webhooks/pixelforge`.

## Design decisions and trade-offs

- **Event sourcing for a small app.** It's more ceremony than plain models. In return, "never charge twice" and "ignore out-of-order events" are enforced in one place, the aggregates, instead of being spread across controllers and jobs. Every change to money also has a full audit trail.
- **Hold the maximum, not the expected cost.** Users can't overspend while a generation is running, so the balance never goes negative. The cost is that available credit briefly dips by more than the final charge.
- **Retry for 10 minutes, then give up.** Users aren't left waiting indefinitely. A busy Pixelforge produces a clear failure with nothing charged, rather than a generation that's queued forever.
- **Report days are UTC.** That's the day `/v1/usage` bills on, so the reconciliation compares like with like.
- **Laravel Data structure caching is off.** `cache.serializable_classes` is `false`, which would turn cached objects back into incomplete classes. For about a dozen Data classes, the speed-up isn't worth it.
- **No email in the deployed demo.** Password reset works, but without a mail provider the email is only written to the log.
