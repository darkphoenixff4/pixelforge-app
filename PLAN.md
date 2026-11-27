# PixelForge take-home: implementation plan

## Context
This is a take-home for PromptEdit: a Laravel 13 + Inertia v3 + Vue app where signed-in users generate images through the Pixelforge API (async, token-priced, unreliable on purpose).

What's being graded, in order: **correct money** (exact cost, never charged twice, failures free), robustness (429/503, failed-after-accepted, duplicate and out-of-order webhooks), UX clarity, code quality.

Stretch goals included: **credit balances + Buy credits** and the **admin report** reconciled against `GET /v1/usage`.

Architecture (user's choice): **spatie/laravel-event-sourcing 7.15** (already installed, `stored_events`/`snapshots` migrations present). Aggregates guard every rule about money and status. Projectors build plain read-model tables for the UI, and those tables can be rebuilt with `event-sourcing:replay`.

New base folder `app/Domain/{Generation,Credits}` (the Spatie convention). This is approved as part of the plan.

## Key decisions
| Topic | Decision |
|---|---|
| Money unit | **Integer nanodollars** (1 USD = 1e9). This matches Pixelforge's 9-decimal strings exactly. Rate `"12.50"`/1M tokens = 12_500 nano/token. Rates are parsed from strings with no floats. |
| Provider cost | `Σ tokens × rate` using the **`rates` snapshot on the generation** (fixed when it's created), not the current pricing. |
| User price | `ceil(provider × 5 / 4)` nanodollars. It's exact at today's rates (every rate in nano is divisible by 4), and the ceil only guards against future rates. Shown as `$0.0123` (4 dp), with the exact value in a tooltip. |
| Estimate | **Expected**: `ceil(mb_strlen/4)` text tokens, exact image (765 × refs) and output tokens, reasoning at the midpoint of the range. **Max**: text × 1.15 (ceil), reasoning at the maximum. The UI shows "≈ $X, at most $Y". |
| Balance hold | Hold the **max** cost when the user submits, then settle at the actual cost on success or release it on failure. This means the balance can't go negative under normal rates. If the actual cost ever exceeds the hold, the user is still charged the actual cost. |
| Pricing source | `GET /v1/pricing` is cached for 1h with `Cache::flexible`. The server is the only place the estimate is calculated: the client calls a debounced estimate endpoint. This also keeps the Unicode character count consistent, because JS `.length` counts UTF-16 code units. |
| Linking webhooks | Send `metadata.generation_uuid` with every request. Webhooks find the aggregate by that value, which also handles a webhook that arrives before the POST has returned. |
| Admin report day | Group by the provider's **`completed_at` UTC date**, which is the same day `/v1/usage` bills on. |
| IDs | **UUID primary keys (`HasUuids`, time-ordered UUIDv7)** for `generations`, `credit_accounts` and `credit_transactions`. These are also the aggregate uuids and the Idempotency-Key, and they appear in URLs without being guessable. `webhook_deliveries` uses Pixelforge's `evt_…` id as its string primary key. **`users` keeps its integer id** because Fortify, sessions and passkeys reference it. It gets a `users.uuid` column for its credit account aggregate. |
| Money type | Our own small `App\Support\Money` (final readonly, an int of nanodollars): `fromDecimalString()`, `toDecimalString()` (9 dp, for reconciliation), `format()` (4 dp for display), `plus()`, `withMarkup()` (ceil). There's no new dependency: the math is integer only, and int64 holds about $9.2bn in nanodollars. A model cast `MoneyCast` maps the `*_nano` bigint columns. |
| Admin | `users.is_admin` boolean + `Gate::define('view-admin-report')`. The seeder creates an admin. |

## Auth and per-user data
- Signup and login **already exist**: Fortify, with registration, password reset, 2FA and passkeys turned on, plus the Vue pages `resources/js/pages/auth/*` and tests in `tests/Feature/Auth`. There's nothing to build here.
- **Trim Fortify to login, register and password reset** (user's decision):
  - In `config/fortify.php`, keep only `registration()` and `resetPasswords()`. Remove `emailVerification()`, `twoFactorAuthentication()` and `passkeys()`.
  - In `app/Models/User.php`, remove `MustVerifyEmail`, `PasskeyUser` and the 2FA trait/columns usage. Drop `verified` from the routes.
  - Delete the Vue pages VerifyEmail, TwoFactorChallenge, ConfirmPassword and settings/Security; the passkey and 2FA components; and the tests for removed features (`EmailVerificationTest`, `VerificationNotificationTest`, `TwoFactorChallengeTest`, `PasswordConfirmationTest`, `SecurityTest`). The user has approved this as part of the decision. Keep the existing passkeys and 2FA migrations; they're harmless.
  - The pages that remain to rebuild in Vuetify are Login, Register, ForgotPassword, ResetPassword and settings/Profile.
- **Email verification**: the deployed app has no real mail, so graders couldn't get past signup. Removing the verification feature above fixes this.
- Every app route sits in `Route::middleware('auth')`. History and Credits query through `$request->user()->generations()` / the user's credit account. Single-generation access goes through `GenerationPolicy` (owner only; covered by a feature test that another user gets 403/404). The admin report is the only page that spans users, and it's behind a gate.

## Domain (event sourcing)

### `GenerationAggregate` (uuid = our generation uuid)
Events (all `ShouldBeStored`):
- `GenerationRequested(userId, prompt, size, quality, referenceImages, expectedCostNano, maxCostNano)`
- `GenerationSubmitted(providerId, rates)`
- `GenerationSubmissionFailed(code, message)`: rejected at submission, or retries ran out
- `GenerationStartedProcessing(startedAt)`
- `GenerationSucceeded(usage, rates, providerCostNano, userCostNano, imageUrl, imageUrlExpiresAt, completedAt)`
- `GenerationFailed(code, message, completedAt)`

There is one entry point, `applyProviderSnapshot(array $generation)`. It is used by both webhooks and polling, and it handles ordering and duplicates:
- Status rank `queued 0 < processing 1 < succeeded/failed 2`. A snapshot at or below the current rank is a no-op. After a terminal state, **nothing** applies.
- The cost is calculated inside the aggregate from the snapshot's `usage` and `rates` (through `PricingCalculator`). This is why the charge happens exactly once: a terminal event can only be recorded once per aggregate.
- If `GenerationSubmitted` hasn't been recorded yet (the webhook raced the POST), take the provider id and rates from the snapshot.

### `CreditAccountAggregate` (uuid = `users.uuid`)
- `CreditsPurchased(amountNano)`, `CreditsReserved(generationUuid, amountNano)`, `ReservationCharged(generationUuid, reservedNano, chargedNano)`, `ReservationReleased(generationUuid, reservedNano)`
- `reserve()` throws `InsufficientCredits` when `balance - reserved < amount`.
- `charge()`/`release()` do nothing unless an open reservation exists for that generation. This makes them idempotent.

### Concurrency
- Jobs that touch a generation use `WithoutOverlapping($uuid)` middleware.
- If two writes still race, Spatie's aggregate-version unique key throws `CouldNotPersistAggregate`. The job retries, and HTTP actions retry once (two Generate clicks at the same moment).

### Projector and reactor
- `GenerationProjector` → `generations` table: uuid, user_id, provider_id, prompt, size, quality, reference_images json, status, failure stage, expected_cost_nano, max_cost_nano, provider_cost_nano, user_cost_nano, usage json, rates json, image_url, image_url_expires_at, error_code, error_message, submitted_at, started_at, completed_at. Indexes: (user_id, created_at) and (status) (status is used by polling).
- `CreditAccountProjector` → `credit_accounts` (user_id, balance_nano, reserved_nano) and `credit_transactions` (user-facing ledger list).
- `SettleCreditsReactor` (queued): when a generation succeeds it charges the account, and when it fails or can't be submitted it releases the hold.
- Projectors are **synchronous**, so the read model updates in the same request.

## Pixelforge integration (`app/Services/Pixelforge/`)
- `PixelforgeClient`: `Http::baseUrl()->withToken()->timeout(15)`. Methods `createGeneration(payload, idempotencyKey)`, `getGeneration(id)`, `pricing()`, `usage(start, end)`. Errors are turned into a `PixelforgeException` that carries `code`, `status` and `retryAfter`.
- `PricingCalculator` (pure functions, unit tested): `estimate(prompt, size, quality, refCount, PricingTable)` → expected and max; `providerCost(usage, rates)`; `userPrice(providerNano)`; decimal string → nano.
- `SubmitGenerationJob` (Redis queue). The Idempotency-Key is the generation uuid, so retries are safe even after a timeout.
  - `rate_limit_exceeded`, `concurrency_limit_exceeded`, `overloaded`, and connection errors or timeouts → `release(retryAfter × backoff)`. Give up when `retryUntil` (+10 min) passes or after `$tries` attempts, then record `GenerationSubmissionFailed`.
  - `content_policy_violation`, `validation_failed`, `daily_limit_exceeded`, `invalid_api_key` → fail immediately with a clear message.
  - 202 → `applyProviderSnapshot` + `GenerationSubmitted`.
- `config/services.php` → `pixelforge.{base_url,api_key,webhook_secret}`, plus `.env.example` entries.

## Webhooks
- `POST /webhooks/pixelforge`, outside the `web` group (no CSRF/session). Registered in `bootstrap/app.php` / `routes/webhooks.php`.
- `VerifyPixelforgeSignature` middleware: parse `t=…,v1=…`, compute the HMAC over `t.rawBody`, compare with `hash_equals`, allow 300s of clock tolerance. Respond 400 when it fails.
- Controller: `webhook_deliveries` table with `UNIQUE(event_id)` (type, generation id, payload, attempt, received_at, processed_at). Insert with `insertOrIgnore`. Only a **new** row dispatches `ProcessPixelforgeEventJob`. `ping` is acknowledged with 204. Always respond with 204 quickly.
  - The dedup happens in two layers: the unique event id drops repeated deliveries, and the aggregate ignores repeated or regressing status changes. The second layer also covers polling reporting the same terminal state.
- Polling fallback: `generations:reconcile` runs every minute from `routes/console.php`. It handles non-terminal generations with no update for 2+ min (and those with a provider_id) by calling `getGeneration` and then `applyProviderSnapshot`. The scheduler container already runs `schedule:work`.

## HTTP + UI (Wayfinder, Inertia v3, **Vuetify 4** + `vuetify-inertia-link`, already registered in `resources/js/app.ts`)
- New pages use Vuetify: `v-form`/`v-textarea`/`v-select`/`v-combobox` for the form, `v-chip` for status, `v-img` with an `#error` slot for expired URLs, and `v-data-table` for the admin report.
- **Tailwind removal is incomplete.** `resources/css/app.css` still has `@import 'tailwindcss'`, but the package is gone, so the build may break. Every starter-kit page, layout and component still uses Tailwind classes and the shadcn-style components in `resources/js/components/ui/*`, which are built on Tailwind. Port to a Vuetify `v-app` layout with an app bar and a nav drawer (Generate / History / Credits / Admin):
  - Auth pages: Login, Register, ForgotPassword, ResetPassword.
  - Settings: Profile.
  - Then delete `components/ui/*`, the old layouts and components, `components.json`, `Welcome.vue` (redirect `/` to login/generate) and the Tailwind import.
- `GET /generate` (`GenerationController@create`): form (prompt with character count, size and quality selects, up to 4 reference URLs), a live estimate from `GET /generations/estimate` (debounced `useHttp`), and the balance with Buy credits. The submit button is disabled with a message when the user can't afford the max cost.
- `POST /generations` (`StoreGenerationRequest` validates size/quality enums, prompt ≤4000, refs ≤4 http(s) URLs). An action class reserves credits, records `GenerationRequested`, then dispatches the submit job. Redirects to history with a flash message.
- `GET /generations` (history): paginated cards showing status badge, prompt, size/quality, estimate vs actual (user price), image (or "expired" placeholder after `image_url_expires_at`), and a readable error. `usePoll(3000)` runs only while any row is non-terminal.
- `POST /credits` (Buy credits): fixed packs $5/$10/$25 → `CreditsPurchased`. Credits page with the ledger.
- `GET /admin/report` (gate): table per day × user (generations, credits charged, provider cost, profit) with totals. A per-day comparison panel checks our provider cost against `/v1/usage` (fetched live, cached 5 min), shows ✓ or Δ, and lists unreconciled generations (still pending). Covers the last 30 days.
- Dashboard redirects to Generate. Sidebar nav entries go in `AppSidebar.vue`.
- PHP enums: `GenerationStatus`, `ImageSize`, `ImageQuality`, mirrored as TS types.

## Tests (Pest, `Http::fake`, `Queue::fake`, Spatie `Aggregate::fake()->given()->when()->assertRecorded()`)
- Unit `PricingCalculator`: the docs' worked example max = `0.373875000`, the docs' succeeded example cost, the markup, decimal parsing, the Unicode character count.
- Aggregate: succeeded charges once; succeeded then processing → stays succeeded; succeeded twice → one event; failed → no cost; webhook before submit.
- Credit account: reserve, charge, release; not enough credits; double settle does nothing.
- Feature webhook: bad, missing or stale signature → 400; valid → 204; the same event id twice → one job and one charge.
- Feature submit job: 429 with Retry-After → released; 400 policy → failed and hold released; 503 then 202 → submitted with the same Idempotency-Key.
- Feature: generate is blocked without balance; Buy credits; admin gate; report totals.

## Order of work
1. Config, money/pricing calculator + tests.
2. Aggregates, events, projectors, migrations (`generations`, `credit_accounts`, `credit_transactions`, `webhook_deliveries`, `users.uuid`/`is_admin`) + aggregate tests.
3. Client + submit job + webhook + reconcile command + tests.
4. UI pages (Generate, History, Credits, Admin report).
5. Test with real keywords through a tunnel. Deploy to Laravel Cloud (MySQL, queue worker, scheduler, separate API key + webhook secret). Leave a few generations on it.

## Verification
- `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, phpstan.
- Local: `podman-compose up -d`, `npm run dev`, a tunnel (cloudflared/expose) → set the key's webhook URL. Prompts with `[fail]`, `[duplicate]`, `[slow]`, `[overloaded]`, `[blocked]`. Check history status, holds and charges, the dashboard delivery log (all 2xx), and that duplicates show one charge.
- Resend an old event from the dashboard → no change. Admin report daily provider cost == `/v1/usage` `cost_usd`.
