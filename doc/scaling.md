# Scaling past 100k requests/day

Single-DB tenancy, one MySQL, database-backed sessions/cache/queues.
That stack is fine to ~100k requests/day (~1.2 rps average, ~25 rps
peaks). This note records what slows down first, what is blocked on
infra we do not have yet, and what is already done.

## What slows down first

1. **Shared-MySQL contention.** Sessions (a write per request), cache,
   and queue polling all hit the same InnoDB instance as reads. Queue
   latency grows before anything errors: digests, board packs, and rent
   reminders arrive late.
2. **Unbounded report datasets.** `rent_collection` prices every due
   date per lease; `arrears_ageing` walks every active lease (plus two
   extra queries per overdue lease via `firstOverdueDate`). A
   10k-lease org times out a single request and holds a DB connection
   while doing it — that is the realistic route to pool exhaustion
   (MySQL defaults to ~151 connections): slow endpoints, not request
   count, cause the 500 cascade.
3. **Uncached listings.** The API emits `Cache-Control: public,
   max-age=60, s-maxage=300`, but with no CDN in front, browsers ignore
   `s-maxage` and every hit boots full Laravel. Scrapers are the
   cheapest DoS vector; per-IP throttles are the only shield.
4. **Serial nightlies.** `metrics:snapshot` walks every org in one
   process at 01:00 — linearly slower forever.

## Blocked: needs infra we do not have

Redis is not installed, there is no CDN account, and there is no
second web server. Until then these stay documented-not-done:

- **Sessions/cache/queues to Redis.** `config/` already supports
  `REDIS_*`; it is env-only once a Redis instance exists. This is the
  single highest-leverage change: it takes ~80% of the contention off
  MySQL in one deploy.
- **CDN in front.** Listings already emit cache headers; point a CDN
  at `/api/*` and the scraper problem mostly disappears.
- **Horizontal web tier.** Blocked on shared storage first: uploads
  live on local disk (`storage/app/public`), so a second web server
  serves broken images until media moves to S3-compatible storage.
- **Read replicas / Octane.** Not needed before the three above; the
  app is stateless except local disk.

## Done, no Redis required

- **Bounded reports.** The three heavy datasets (`rent_collection`,
  `arrears_ageing`, `property_pl`) cache per org+branch+range for
  5 minutes (`Cache::remember`, database store today, Redis
  transparently later). Fresh DB rows are at most 5 minutes stale.
- **Hot-path indexes verified.** `leases(organization_id,status)`,
  `payments(lease_id,status)` + `(organization_id,paid_on)`,
  `units(property_id,status)`, `jobs(queue)`, `activity_log(tenant,
  created_at)`, `notifications(user,read)`, `api_keys(prefix)` all
  carry indexes. Checked 2026-12-01; re-check after new tables land.
- **Callback throttles.** Both M-Pesa callbacks (`billing` and C2B
  rent) sit behind `throttle:60,1` — generous enough for Safaricom
  retries, tight enough to blunt floods. API throttles stay at
  30/min anonymous, 120/min keyed.
- **Queue visibility.** `queue:watch --max=N` exits non-zero with a
  log line when the backlog crosses N — point uptime monitoring at
  it. The failed-jobs dashboard (platform → Operations) already
  shows and retries dead jobs.
- **Quota instead of silent drops.** The v1 API answers 429 with
  `quota_per_day`, `resets_at`, and an upgrade hint, never a bare
  rate-limit.
