# Prompt 21

- Tool: Claude
- Date: 24 December 2026

---

I believe we can build a Redis-backed Cache-Aside layer in Laravel for Plan and Merchant pricing and configuration lookups using a 24-hour TTL (86400s). Build a centralized cache service with deterministic cache keys powered by Cache::remember() so reads hit Redis first and fall back to the database on a miss. Attach Eloquent model observers on Plan and Merchant (saved and deleted events) to automatically invalidate the corresponding cache keys via Cache::forget() on any CRUD write, preventing race conditions from updating cache directly in controllers. Finally, refactor the billing aggregation/invoicing job, rate limiter, and dashboard endpoints to read plan pricing and merchant configs through this cache service instead of querying Eloquent directly, and add tests verifying cache hits, misses, and automatic invalidation upon updates or deletions.
Does make sense? How it improve the performance?
