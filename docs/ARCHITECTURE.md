# Architecture

## Overview

```
POST /usage ──> usage_events ──(every 10 min, queued chunks)──> daily_usages ──> dashboard
                     │                                               │
                     └──────(recomputed when a cycle is billed)──────┴──> invoice + lines
```

The write path only appends. Everything derived can be rebuilt from the events.

| Class (`app/Billing`) | Responsibility |
|---|---|
| `UsageRecorder` | Accept or reject an event, idempotently |
| `UsageAggregator` | Events to daily totals |
| `ChargeCalculator` | Proration and overage; pure functions, no I/O |
| `SubscriptionManager` | Subscribe, change plan, cancel, renew |
| `CycleInvoicer` | Finished cycle to invoice, exactly once |
| `PlanCatalog` | Plans, price versions and their cache |
| `MerchantSettings` | The terms agreed with a merchant: rate limits and late window |
| `CustomerUsage` | Usage and cost of one customer's current cycle, from the raw events |
| `MerchantDashboard` | The dashboard figures, for API and web page |
| `ApiKeys` | Issue, check and revoke merchant keys |

Controllers, jobs and commands are thin wrappers around these.

## Schema

```
merchants ─┬─ merchant_api_keys, invoice_sequences, users
           ├─ plans ── plan_versions
           ├─ customers ── subscriptions ── billing_cycles ── billing_cycle_segments ──> plan_versions
           │                                     └─ invoices ── invoice_lines
           └─ usage_events, daily_usages
```

- **`plan_versions`**: prices are never updated in place. A segment and an invoice line point at the exact version that was charged.
- **`billing_cycles` and `billing_cycle_segments`**: a cycle knows its full calendar length and the part that is billed. A plan change splits it into segments. Segments cover a cycle without gaps or overlaps, so each day of usage is billed exactly once.
- **Money** is an integer number of paise. Rates are an integer number of millionths of a rupee, which allows prices such as ₹0.0015 per call. There are no floats in any calculation.
- **All ranges are half-open** (`ends_on` is the first day no longer included), so adjacent ranges share a boundary and lengths are plain subtraction.

Deliberate denormalisation:

- `daily_usages` is a roll-up of `usage_events`.
- `merchant_id` and `customer_id` are repeated on cycles and invoices, to filter by tenant without joins.
- `subscriptions.active_customer_id` is a generated column: MySQL sets it to `customer_id` while `status` is `active`, and to null otherwise. Its unique index is the equivalent of a partial unique index. One active subscription per customer is therefore enforced by the database alone. The application does not check first; it turns the constraint violation into a `409`.

## Holding up with 50 lakh+ usage events

`usage_events` has one unique index and one secondary index, because each index makes every write slower:

| Index | Purpose |
|---|---|
| `unique (merchant_id, idempotency_key)` | Idempotency |
| `(customer_id, usage_date, units)` | Covers the aggregation query; the table itself is never read |

It has no foreign keys. Each insert would lock the parent rows, and MySQL does not support foreign keys on partitioned tables. The customer is checked in the application instead.

`daily_usages` is clustered by `(customer_id, usage_date)` for billing. A covering index that starts with `(merchant_id, usage_date)` serves the dashboard.

### Measured

`LoadTestSeeder` creates 50 lakh events: one merchant, 10,000 customers, 50 days. Measured with MySQL 8.0 and its default 128 MB buffer pool, on 2 vCPUs with 8 GB RAM. Treat the numbers as orders of magnitude.

| Operation | Time |
|---|---|
| Record one event (service call, one connection, durable commit) | 1.2 ms median, 2.2 ms p99 |
| Scheduled aggregation, all 10,000 customers | 0.5 to 0.9 s in 20 jobs |
| Rebuild all 50 days from raw events | 8 to 11 s |
| Renew 10,000 subscriptions and issue 10,000 invoices, one process | 128 s |
| Dashboard, not cached | 1.0 s |
| Dashboard, cached | under 1 ms |

The table took about 480 MB of data and 650 MB of indexes. The dashboard's cost grows with customers and days, not with events, because it only reads `daily_usages`.

### What gives way first, and what to do

1. **The idempotency index no longer fits in memory.** Random keys touch random pages. This was already visible in the load test: bulk loading slowed down as the index outgrew the 128 MB buffer pool. Size the buffer pool to hold the indexes, and recommend time-ordered keys (UUIDv7) to clients.
2. **Old events pile up.** Partition by month and drop old partitions, which is instant, whereas a large `DELETE` is not. Invoices and daily totals remain:

   ```sql
   ALTER TABLE usage_events
     DROP PRIMARY KEY, ADD PRIMARY KEY (id, usage_date),
     DROP INDEX usage_events_merchant_id_idempotency_key_unique,
     ADD UNIQUE (merchant_id, idempotency_key, usage_date)
     PARTITION BY RANGE COLUMNS (usage_date) (
       PARTITION p2026_12 VALUES LESS THAN ('2027-01-01'),
       PARTITION pmax VALUES LESS THAN (MAXVALUE));
   ```

   This is not done yet because it has a price. MySQL requires the partition column in every unique key, so a key would only be unique *per day*. A retry without `occurred_at` just after midnight would count twice. Before partitioning, `occurred_at` has to become mandatory, or the keys have to move to a small table of their own that is pruned after a few days. It is worth it from roughly 10 crore rows, or once a retention policy exists. 50 lakh rows do not need it.
3. **The database cannot absorb the write rate.** Put a durable log (Redis Streams, Kafka) behind the endpoint and insert in batches. The unique index still removes duplicates, so the rest of the system stays the same.
4. **Many thousands of customers per merchant.** Add a monthly roll-up next to the daily one for the dashboard's month comparisons, and move dashboard reads to a replica.

## Idempotency

The unique index is the only mechanism. The event is inserted without looking first, and a duplicate key error means "already recorded". Checking before inserting would let two simultaneous retries through. 60 parallel requests with the same key produced one row, one `201` and 59 `200` responses.

- The original event is compared with the retry. A key reused for a different event is a `409`, not silently dropped usage.
- Keys are compared case-sensitively. MySQL's default collation would treat `evt-a` and `evt-A` as the same event.
- A retry that arrives after the acceptance window still gets a `200` if the first attempt was recorded.

## Aggregation and invoicing

**Aggregation** recomputes totals from the events and writes absolute values. A job that runs twice, or dies halfway and is retried, gives the same result. Adding increments would not. Each merchant's customers are split into chunks of 500, one job each.

**Late events and invoices.** The API stops accepting an event 24 hours after it happened. A cycle is invoiced 24 hours and 5 minutes after it ended. Between those two rules no accepted event can miss its invoice, and neither side needs a lock on the other. The 24 hours are a default that can differ per merchant (`merchants.late_arrival_hours`). Extending it could reopen a period that is already invoiced, so events from before today are also checked against invoiced cycles and refused with `already_invoiced`.

**Exactly one invoice per cycle**, in three layers: the cycle row is locked while billing, its status is checked under that lock, and `invoices.billing_cycle_id` is unique. Four billing processes run in parallel over the same 18 cycles produced 18 invoices, numbered 1 to 18.

**Before billing**, the cycle's usage is recomputed from the raw events, so an invoice never depends on whether the scheduled aggregation ran.

**Failures** are isolated. One bad cycle is reported and fails its job, which is retried, while the other cycles in the chunk are still invoiced. If the scheduler was down, `billing:run` opens every missed cycle, each at the price in force when it began.

## Caching

| Key | Content | TTL | Invalidated by |
|---|---|---|---|
| `plan:{id}:current` | Current price of a plan | 1 hour | `PlanObserver`, `PlanVersionObserver` |
| `plan-version:{id}` | Price of one version | 24 hours | `PlanVersionObserver`, `PlanObserver` (the plan's name may change; the price cannot) |
| `merchant:{m}:settings` | Merchant with its rate limits and late window | 1 hour | `MerchantObserver` |
| `merchant:{m}:customer:{c}` | When the customer was subscribed | 10 min | Subscribe, change plan, cancel |
| `merchant:{m}:dashboard` | Dashboard figures | 1 min | Aggregation, subscribe, change plan, cancel, change of a plan or the merchant |
| `api-key:{hash}` | Which merchant a key belongs to | 1 min | Revoking the key |

**Strategy:** cache-aside. Reads go through `BillingCache` and fall back to the database. Writes never update the cache, they delete the entry. For plans and merchants, model observers do this on every save and delete, so no caller has to remember it.

- The observers run **after the commit**. Before it, a concurrent reader would put the old row straight back.
- `PlanVersion` has its own observer, because a new price is a new version and leaves the plan row untouched.
- Observers do not see bulk updates (`Plan::where(...)->update(...)`) or raw SQL. Change these records through their models.
- The TTL is only a safety net: long for data that cannot change, shorter for data that can, and one minute for API keys, so that a revoked key stops working soon in any case.

**A stale entry cannot cause a wrong invoice.** A reader can still put an old value back just after it was invalidated. So two decisions are always read from the database: which price version a cycle gets, and when a cycle may be invoiced. The cache only answers "what does version 17 cost", and that never changes. In the same spirit, usage is never rejected on the word of the cache: a rejection is confirmed against the database first.

The cache store is Redis (`CACHE_STORE`). Any other Laravel store works too, but with the `database` store a cached lookup is still a query. The cache only holds arrays, because `config/cache.php` rightly forbids unserialising objects.

## The sample product

`examples/merchant-app` shows how a merchant would integrate. Three decisions matter:

- **The API key stays on the Node.js server.** The browser talks only to the product, which decides from the session whose data it may ask for.
- **Usage goes through an outbox.** A message is stored first and reported afterwards, with its id as the idempotency key. After a lost response, an outage or a restart it is simply reported again. At the rate limit the outbox waits as long as `Retry-After` says. Only the traffic test gives up at the limit, to make its effect visible.
- **Sign-up fails as a whole if billing is down**, so there are no accounts without a billing customer.

It keeps its data in a JSON file and its sessions in memory, which is enough for a sample but not for production.

## Security

- The merchant always comes from the API key or the signed-in user, never from the request. Every query starts from that merchant, and records of other merchants answer `404`.
- API keys are random and stored only as a SHA-256 hash.
- Rate limits: two separate ones per API key, for usage and for all other endpoints; sign-in per email address and IP address. `EnforceRateLimit` decides on the atomically increased counter, so parallel requests cannot slip past a limit together.
- Web pages have CSRF protection, a content security policy and escaped output.
- Destructive migration commands are blocked in production.

## Known limits

- The dashboard can be up to ten minutes behind the events.
- Projections assume steady usage. Early in a cycle they rest on few days and swing more.
- There is no way to correct a wrong usage event or credit an invoice yet. Events are append-only, so a correction should become an adjustment record, not an edit.
- Merchants and users are created by seeder or console. There is no sign-up.
