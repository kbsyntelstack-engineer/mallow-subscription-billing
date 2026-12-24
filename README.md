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

Open http://localhost:8000 and sign in as `admin@acme.test` / `password`. The second tenant, `admin@globex.test` / `password`, has two plans but no customers, and demonstrates isolation.

`php artisan serve` answers one request at a time on Windows. To try out the rate limit, stop it and run `node examples/serve.mjs`, which uses four PHP processes on the same port. Then `node examples/rate-limit-check.mjs` sends 150 events and checks that only 120 are counted.

### The sample product

[`examples/merchant-app`](examples/merchant-app) is a small messaging product (React and Node.js) that both demo merchants offer. Their customers sign up, choose a plan, send messages and see their bill, all through this API. It needs Node.js 20.12 or newer, and the billing application running:

```sh
cd examples/merchant-app
npm install
cp .env.example .env
npm start                     # http://localhost:4000
```

Open `http://localhost:4000/?merchant=acme` or `?merchant=globex` to use it as a customer of either merchant. Each has its own plans, accounts and usage.

The demo API keys are `mk_demo_acme_local_only_do_not_use_in_production` and `mk_demo_globex_local_only_do_not_use_in_production`. The seeder refuses to run when `APP_ENV=production`.

## Screens

| Screen | What you can do |
|---|---|
| Dashboard | See usage, projected overage and churn risk; update the totals at once (needs the queue worker) |
| Plans | Create, rename, reprice and archive plans; see the price history |
| Customers | Search and add customers; subscribe them, change their plan or cancel; see their usage and invoices |
| Invoices | See how every amount was calculated |

## API

Base URL `/api/v1`. Authenticate with `Authorization: Bearer <api key>`. The key determines the merchant.

| Method and path | Purpose |
|---|---|
| `POST /usage` | Record a usage event (idempotent, rate-limited) |
| `GET /merchants/{id}/dashboard` | Top customers, projected overage, churn risk, daily trend |
| `GET POST /plans`, `GET PATCH DELETE /plans/{id}` | Manage plans (`DELETE` archives) |
| `GET POST /customers`, `GET /customers/{id}` | Manage customers |
| `POST PUT DELETE /customers/{id}/subscription` | Subscribe, change plan, cancel |
| `GET /customers/{id}/usage` | Usage and cost of the current cycle, up to this moment |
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
| `usage:aggregate` | every 2 minutes | Queue the roll-up of raw events into daily totals |
| `billing:run` | hourly | Queue renewals and invoices that are due |
| `merchant:configure {merchant}` | | Show or change a merchant's terms (below) |
| `merchant:issue-key {merchant} {name}` | | Issue an API key |
| `merchant:revoke-key {prefix}` | | Revoke an API key |

```sh
php artisan usage:aggregate --now                          # run immediately, without the queue (also billing:run)
php artisan usage:aggregate --from=2026-10-01 --now        # rebuild older days from the raw events
php artisan billing:run --now
php artisan merchant:issue-key 1 "Main app"                # prints the key once
php artisan merchant:revoke-key mk_AbCdEfG                 # the first 10 characters of the key
```

Maintenance and troubleshooting:

| Command | Purpose |
|---|---|
| `php artisan migrate:fresh --seed` | Delete **all data**, rebuild the database and create the demo data again |
| `php artisan queue:restart` | Let workers finish and exit after a change of code or `.env`; start them again afterwards |
| `php artisan queue:failed` | List jobs that used up all their attempts |
| `php artisan queue:retry all` | Run the failed jobs again |
| `php artisan cache:clear` | Empty the cache, e.g. after editing the database by hand |
| `php artisan config:clear` | Remove a cached configuration, if a change of `.env` has no effect |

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
php artisan merchant:configure 1 --api-rate-limit=600 --late-arrival-hours=48
```

Each API key has two separate budgets, one for `POST /usage` and one for all other endpoints, so heavy usage traffic never blocks the dashboard. A merchant with several keys gets these limits for each of them. Only we can issue keys, so their number is part of the agreement too.

Merchants cannot change these themselves through the API. The chunk sizes of the queue jobs stay in `.env`: they tune our own workers and are not part of any agreement.

## Tests

```sh
php artisan test
php artisan test --filter=InvoicingTest   # one class; the filter matches any test name containing the text
```

The suite uses in-memory SQLite, so it needs no setup. The sample product has its own: `npm test` in `examples/merchant-app`.

To repeat the measurements with 50 lakh events, on MySQL and in a database you can spare (it takes several minutes):

```sh
php artisan db:seed --class=LoadTestSeeder
```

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
