# Subscription billing and usage metering

A multi-tenant Laravel 13 backend. Merchants define plans, their customers subscribe and send usage events, and each finished billing cycle becomes an invoice: base price plus overage, prorated by day.

- [Design decisions, scaling to 50 lakh+ events, caching](docs/ARCHITECTURE.md)
- Postman: [collection](docs/postman_collection.json) and [environment](docs/postman_environment.json); import both and select the environment
- [Prompt log](prompts/)

## Run it

You need PHP 8.4+, Composer, MySQL 8 and Redis. The Redis client (Predis) is installed by Composer, so no PHP extension is needed. Without Redis, set `CACHE_STORE=database`; everything works, only slower. No Node build step is required.

```sh
composer install
cp .env.example .env          # skip if you already have one; set the DB_* values
php artisan key:generate      # skip if APP_KEY is already set
php artisan migrate --seed    # creates about three months of demo data
php artisan serve
```

Then, in two more terminals, start the queue worker and the scheduler:

```sh
php artisan queue:work
php artisan schedule:work
```

Open http://localhost:8000 and sign in as `admin@acme.test` / `password`. The second tenant, `admin@globex.test` / `password`, is empty and demonstrates isolation.

The demo API key is `mk_demo_acme_local_only_do_not_use_in_production`. The seeder refuses to run when `APP_ENV=production`.

## API

Base URL `/api/v1`. Authenticate with `Authorization: Bearer <api key>`. The key determines the merchant.

| Method and path | Purpose |
|---|---|
| `POST /usage` | Record a usage event (idempotent, rate-limited) |
| `GET /merchants/{id}/dashboard` | Top customers, projected overage, churn risk, daily trend |
| `GET POST /plans`, `GET PATCH DELETE /plans/{id}` | Manage plans (`DELETE` archives) |
| `GET POST /customers`, `GET /customers/{id}` | Manage customers |
| `POST PUT DELETE /customers/{id}/subscription` | Subscribe, change plan, cancel |
| `GET /invoices`, `GET /invoices/{id}` | Read invoices |

Recording usage:

```sh
curl -X POST http://localhost:8000/api/v1/usage \
  -H "Authorization: Bearer mk_demo_acme_local_only_do_not_use_in_production" \
  -H "Idempotency-Key: order-1001" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{"customer_id": 1, "units": 250, "occurred_at": "2026-12-24T10:15:00+05:30"}'
```

`occurred_at` is optional and defaults to now. Responses:

| Status | Meaning |
|---|---|
| 201 | Recorded |
| 200 with `Idempotent-Replayed: true` | Already recorded; not counted again |
| 409 `idempotency_conflict` | The key was used for a different event |
| 422 `event_too_old`, `event_in_future`, `not_subscribed`, `already_invoiced` | The event could not be billed |
| 404 `unknown_customer` | No such customer at this merchant |
| 429 | Over the merchant's limit, by default 120 requests per minute per API key |

A client that produces more than that should add up its calls and send them in one event through `units` (see assumption 12).

## Commands

| Command | Schedule | Purpose |
|---|---|---|
| `usage:aggregate` | every 10 minutes | Queue the roll-up of raw events into daily totals |
| `billing:run` | hourly | Queue renewals and invoices that are due |
| `merchant:configure {merchant}` | | Show or change a merchant's terms (below) |
| `merchant:issue-key {merchant} {name}` | | Issue an API key |
| `merchant:revoke-key {prefix}` | | Revoke an API key |

Add `--now` to the first two to run them without the queue, which is handy in a demo. `usage:aggregate --from=2026-01-01` rebuilds older days.

## Terms per merchant

These are stored on the merchant, so they can follow its sales agreement. New merchants get the defaults.

| Setting | Default |
|---|---|
| Usage requests per minute, per API key | 120 |
| Other API requests per minute, per API key | 300 |
| How late a usage event may arrive | 24 hours |

```sh
php artisan merchant:configure 1                          # show
php artisan merchant:configure 1 --usage-rate-limit=6000  # change, effective immediately
```

Each API key has two separate budgets, one for `POST /usage` and one for all other endpoints, so heavy usage traffic never blocks the dashboard. A merchant with several keys gets these limits for each of them. Only we can issue keys, so their number is part of the agreement too.

Merchants cannot change these themselves through the API. The chunk sizes of the queue jobs stay in `.env`: they tune our own workers and are not part of any agreement.

## Tests

```sh
php artisan test
```

The suite uses in-memory SQLite, so it needs no setup.

## Assumptions

The brief leaves these open. Each is a deliberate choice.

**Billing**

1. Cycles follow the calendar (month, quarter or year). "Started mid-cycle" therefore means after the first day of the month, quarter or year.
2. Billing is in arrears: one invoice after the cycle ends, containing base price and overage.
3. Proration is by day, and the first day counts in full. It applies to the base price **and** the included units.
4. A plan change takes effect for the whole of the current day. Each part of the cycle is billed with its own price, allowance and rate, and unused allowance does not carry over between the parts. This stops an upgrade on the last day from erasing overage that already happened. It also keeps the calculation deterministic: with one combined allowance there would be no clear rule for which plan's rate applies to the overage.
5. Changing to a plan with another interval (monthly to yearly) ends the current cycle early, prorated, and starts a prorated new one.
6. A price change applies from each customer's next cycle. The running cycle keeps the price it started with.
7. A cancellation takes effect at the end of the day.
8. Money is rounded half up to the paisa on each invoice line. Fractions of an included unit are rounded up, in the customer's favour.
9. Taxes, payments and currencies without two decimals are out of scope.

**Usage**

10. A day is the merchant's calendar day, in the merchant's time zone.
11. Events may arrive up to 24 hours late, or as long as agreed with the merchant. Invoices are issued only after that window has closed, so an accepted event always reaches its invoice.
12. An event may cover an interval, with its calls added up in `units`. The interval must not cross midnight in the merchant's time zone, and `occurred_at` must lie inside it: all units of an event count towards that one day, and so towards one invoice and one plan. This cannot be checked from a single timestamp, so it is the client's responsibility.

**Dashboard**

13. "Top 5 this month" is the calendar month to date. The allowance percentage refers to the customer's current billing cycle.
14. Projected overage extends each customer's average daily usage to the end of the cycle and prices it exactly like an invoice.
15. Churn risk compares completed days of this month with the same days of last month. Comparing a partial month with a full one would flag every customer in the first half of each month. Exactly 50% is not flagged, and neither are cancelled customers.

## Before going to production

- Set `QUEUE_CONNECTION=redis`. Rate limits, job locks, API keys and plan lookups depend on the Redis cache, so monitor it like the database.
- Run several `queue:work` processes under a supervisor, and `schedule:run` every minute from cron.
- Set `APP_ENV=production` and `APP_DEBUG=false`, and configure trusted proxies if TLS ends at a load balancer.
- Alert on the `failed_jobs` table. A cycle that cannot be invoiced ends up there without blocking the others, and `billing:run` picks it up again every hour.
