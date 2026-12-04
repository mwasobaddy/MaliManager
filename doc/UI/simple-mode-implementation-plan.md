# Simple mode — implementation plan and gap analysis

**Status:** proposal for approval · December 2026
**Companions:** [`simple-mode-spec.md`](simple-mode-spec.md) (what to build),
[`simple-mode-product-review.md`](simple-mode-product-review.md) (why)

This document reviews the flow that exists in the codebase today, maps it to the
Simple spec, and recommends where to start. **No application code has been
changed yet.**

---

## 0. Phase 1a — landed in this pass

- `Organization::usesSimpleV2()` + `context.simple_v2` (on by default for
  Simple; set `settings.simple_v2 = false` to roll back).
- `SimpleLayout`, `SimpleSidebar` (Home · Houses · Tenants · Money) and
  `SimpleBottomNav` for phones.
- `/overview` renders `simple/home` for Simple organizations: month switcher,
  collection card, paid/partial/not-paid/vacant grid, attention chips.
- `/tenants` renders `simple/tenants`: active tenancies across houses with
  balance, search, and a link into the existing occupant sheet.
- `AuthLanding` sends a single Simple owner to `{tenant-domain}/overview`
  instead of the central dashboard/picker.
- Feature coverage: `tests/Feature/SimpleWorkspaceTest.php` (7 tests) plus the
  existing mode/dashboard suites. Pro rendering is unchanged.

**Next slice:** record payment as a sheet on Home/tenant (reusing
`tenant.payments.store`), then receipt. After that: houses create sheet,
cross-property tenant add, move-out, charges.

## 0b. Phase 1b — record payment + receipt (landed)

- Unit cards expose **Record payment** when the actor may record; the link
  opens `?pay={lease}` and the server returns a scoped `payment_context`.
- `SimplePaymentSheet` prefills payer, current month, amount and method;
  posts to the existing `tenant.payments.store` endpoint.
- `PaymentController@store` redirects a Simple organization to
  `?receipt={id}`; `SimpleReceiptSheet` renders amount, tenant, unit, period,
  method and reference with Print and WhatsApp actions.
- Caretakers can open the printable receipt for payments in their delegated
  properties; the receipt route now accepts `payment.record` and checks the
  payment's property, not just the organization.
- Still no new money logic: the existing PaymentService and requests do the
  write, and the receipt payload is scoped to accessible properties.

## 0c. Phase 1c — house, tenant, move-out (landed)

- **Add house sheet** on `/properties`: name + area, posting to the existing
  property store action. Branch filters and the branch form are hidden in
  Simple; Pro keeps the page and its branch tools.
- **Add tenant sheet** on `/tenants`: choose a vacant unit, name, phone and
  rent; posts to the existing property-scoped occupant store with
  `record_move_in_payments = false`, so adding a tenant no longer invents a
  first-rent cash payment.
- **Move out sheet** on `/tenants`: shows house/unit, deposit held and
  outstanding, then posts the existing password-confirmed move-out action.
  Both add and move-out return to the tenant book in Simple.
- The tenant book now exposes record-payment and move-out actions per row.

## 0d. Phase 1d — units and monthly charges (landed)

- `/units` renders a Simple units page: house, unit, rent, status and tenant,
  with an add-units sheet (rows or paste a list) posting to a bulk action.
- Home exposes **Add charge** for owners/managers: Water, Garbage, Security,
  Service charge or Other; fixed monthly or one-time; one, many or all
  occupied units, with a total preview.
- Charges are stored as lease additional charges, so RentArrearsService
  includes them immediately. Home expected and the payment-sheet amount add
  fixed extras; outstanding uses the existing arrears calculation.
- Vacant units are skipped rather than charged to nobody.

## 0e. Phase 1e — payment setup, C2B matching, STK (landed)

- Owner **Payment setup** at `/payments/setup`: paybill, till, account
  reference and notes, reusing `UpdatePaymentDetails`. The Simple Money page
  links to it and shows the tenant-facing instructions.
- C2B confirmations now persist the paybill account reference and
  `AutoMatchPayment` matches it to an active unit before falling back to
  phone + exact rent.
- **Per-organization Daraja credentials**: the owner enters environment,
  shortcode, collection type, consumer key/secret and passkey on Payment setup.
  Secrets are encrypted in `organization_mpesa_settings`; rent STK builds the
  password from that organization's shortcode and passkey instead of a global
  platform shortcode.
- Tenant **Pay now**: a rent STK intent is persisted before the Daraja call;
  the callback correlates by CheckoutRequestID, is idempotent, and creates one
  Payment on success. Failures are recorded on the intent.
- The tenant portal exposes Pay now only for an active lease with an
  outstanding balance and a phone number, and only when the platform M-Pesa
  shortcode is configured.
- `/payments` renders the Simple Money page for Simple organizations, with
  this month's receipts and the unmatched M-Pesa queue.

## 0f. Phase 1f — metered charges and charge management (landed)

- The add-charge sheet now supports **Metered**: one unit, previous/current
  reading and rate, with the billable amount computed before save. The charge
  stores reading provenance in `lease_additional_charges.meta`.
- `/charges` lists every fixed and one-time extra with tenant, unit, amount
  and source. Owners can edit name/amount/repeat, pause/resume, or delete.
- Home links to Manage charges; the charge list is phone-friendly and keeps
  the same lease-extras source as the Home totals.

## 0g. Phase 1g — caretaker Today and daily handover (landed)

- A record-only staff member (the caretaker) now lands on **Today** instead of
  the owner Home: units still owing, the payments they recorded today, and a
  cash close, all scoped to their delegated houses.
- **Close the day** stores one `cash_handovers` row per caretaker per day with
  the expected cash, all recorded payments, the counted cash, the discrepancy
  and an optional note. Owners are notified through the existing operational
  notice channel.
- The owner's Money page lists recent handovers with the gap and an
  **Acknowledge** action; acknowledging marks who saw it and when.
- **Report an issue** opens a small sheet that posts to the existing
  maintenance quick-log endpoint.
- Today never receives portfolio totals; the owner Home, reports and payment
  settings stay behind their existing permissions.

## 0h. Phase 1h — unmatched allocation and guided move-out (landed)

- Simple Money now lets an owner **allocate** a suspense M-Pesa receipt to an
  active tenancy through the existing resolve search. Allocation links the
  lease and occupant, marks the money received, and lets it reduce the arrears
  balance; another organization's lease is rejected.
- The move-out sheet is a **three-step wizard**: tenancy review, deposit and
  refund preview per lease, then password confirmation. The underlying
  MoveOutOccupant action and automatic deposit-refund filing are unchanged.

## 0i. Phase 1i — Kiswahili and Simple settings (landed)

- UI language is **per user** (`users.locale`, `en`/`sw`). A small
  `SetLocale` middleware applies it before Inertia shares the Simple
  dictionary (`lang/en/simple.php`, `lang/sw/simple.php`).
- `/settings/workspace` is the Simple settings page: language, payment setup,
  team, charges, plan, profile, notifications and security, each behind its
  existing permission. A caretaker can change language and reach team/charges
  but not payment settings or billing.
- The Simple navigation and the day-to-day screens (Today, Home, Tenants,
  Units, Money, Charges, Payment setup and the main sheets) read Kiswahili or
  English from the same dictionary; English is the fallback.
- A caretaker's phone navigation is Today · Houses · Record · More, matching
  the spec; More opens settings.

## 0j. Phase 1j — tenant portal and outbound language (landed)

- The tenant portal (`searcher/rentals`) now opens with a **balance hero**:
  unit, property, outstanding balance, due date and a Pay now button when the
  organization has Daraja connected. Receipt history lists the last 20
  received payments with a printable receipt link.
- Tenant receipts are person-scoped: a renter can open only payments on their
  own leases.
- Rent reminders and tenant-facing deposit/move-out notices render in the
  recipient's `users.locale` (English or Kiswahili), with English as the
  fallback for persons without an account.
- Profile settings expose the language choice; onboarding asks for it before
  the account is completed.

## 0k. Phase 1k — tenant shell, agreement language and remaining notices (landed)

- Tenant-facing pages now use a dedicated shell with **Home · Payments ·
  Issues · Profile** on the phone, no staff sidebar and no AI assistant.
  `/searcher/rentals` is Home, `/searcher/payments` carries balances, payment
  details and receipts, and receipts render chrome-free for printing.
- Agreement templates carry a **language** (`en`/`sw`). New organizations ship
  an English and a Kiswahili starter; existing organizations receive the
  Kiswahili starter by backfill. The owner can create or edit a template in
  either language, and the tenant portal renders the stored agreement with its
  `{{placeholders}}` resolved.
- Tenant-facing notices now cover the remaining cases: the move-out
  submission confirmation, billing reminders and maintenance status updates
  render in the recipient's language.

## 0l. Phase 1l — offline cash recording and pending sync (landed)

- Every Simple payment now carries a **client UUID**. The server treats a
  replay of the same UUID in the same organization as the same payment, so a
  retry or double tap cannot double-post.
- When the phone is offline (or the request fails), the sheet writes the
  payment to a **local queue**. The Simple shell shows a *Pending sync* banner
  with the waiting rows and a **Sync now** action; reconnecting retries
  automatically.
- Queued payloads send `recorded_offline_at`; the server stores it beside the
  sync time. Today and Money show the offline trail on the payment row.
- The JSON payment endpoint returns the payment id (and a duplicate flag) so
  the sheet and the replay queue can both open the receipt.

## 0m. Phase 1m — offline handover integrity and background sync (landed)

- Today includes the caretaker's **pending offline cash** in the cash-in-hand
  and recorded figures, and the close-day form sends the offline totals. The
  handover stores them separately, so the owner sees what was included before
  the queue reached the server.
- The queue is mirrored to IndexedDB and a minimal service worker replays it
  on a Background Sync event when no tab is focused. The existing online event
  remains the fallback.
- Invalid rows stay in the queue with the server's reason and **Retry** and
  **Discard** actions instead of disappearing.
- When an offline payment finally reaches the server, owners get an
  operational notice naming the tenant, unit, amount, offline time and sync
  time.

## 0n. Phase 1n — limit cleanup (landed)

- A handover records the exact offline payment UUIDs it included. When one
  later reaches the server, it is removed from the handover's offline bucket
  (cash, recorded and count) without changing expected, recorded or counted —
  the expected figures were already honest.
- The tenant **Profile** lives inside the tenant shell now: name, email,
  phone, language and reminder channel, posted through the same profile action
  as central settings.
- Owner-facing operational notices are rendered per owner: handovers,
  late-synced offline payments and move-out submissions now use each owner's
  language instead of a single English body.

## 0o. Phase 1o — signed document share links (landed)

- Receipts and lease agreements now have **7-day signed public links**.
  Opening one needs no account; the URL signature is the grant.
- Owner Money, caretaker Today, the tenant Payments page and the tenant
  agreement card carry a **Copy link / Share on WhatsApp** menu.
- The shared agreement page renders the merged agreement with its terms and
  stays printable; the shared receipt reuses the chrome-free receipt view.
- Expired or tampered links are refused.

## 0p. Phase 1p — partial payments and payment plans (landed)

- Tenant STK now accepts a **partial amount**: the intent stores the requested
  amount and the STK prompt uses the same whole-shilling figure, capped at the
  outstanding balance. The tenant Payments page has an amount field defaulting
  to the next instalment (or the full balance).
- Owners can create a **payment plan** from the tenant book: 2–36 monthly
  instalments, split from the current outstanding balance with the rounding
  cents spread across the first rows. One active plan per lease.
- Received payments (cash, M-Pesa or offline replay) clear the plan oldest
  instalment first; the plan completes when every instalment is paid. The plan
  is a view — `RentArrearsService` remains the source of truth for what is
  owed.

## 0q. Phase 1q — revocable documents and real PDFs (landed)

- Public receipt/agreement links are now database-backed **share tokens**
  with a seven-day expiry. Owners can revoke a link immediately from the
  share menu; the copied link stops working at once.
- The same links serve **server-generated PDFs** through Dompdf. Shared pages
  and the share menu offer Download PDF while keeping browser printing.
- Deleting or editing a payment now **recomputes** an instalment plan from the
  payments recorded since the plan was created, so the schedule cannot drift
  or stay completed after money is removed.

## 0r. Phase 1r — bulk meter round and reading history (landed)

- `/meter-readings` is a Simple meter round: pick a service and date, then
  enter the current reading for any number of units. Previous readings come
  from the last saved reading, so continuity is server-owned.
- Each row creates the usual one-time lease extra plus a `meter_readings`
  row with previous, current, consumption, rate, amount and the charge link.
- The same page shows a reading history with month navigation and a unit
  filter; the charges page links to it.
- Duplicate readings for the same lease, service and date are refused, and a
  caretaker can only read units in their delegated properties.

## 0s. Phase 1s — meter corrections and service defaults (landed)

- Each organization now has `meter_services` defaults: Water, Electricity and
  Gas, each with a unit of measure, default rate and active flag. Owners can
  edit them on the meter page; inactive services leave the round.
- A reading can now be edited (current, rate, date, meter-replaced flag) or
  deleted together with its linked charge. Later readings are recomputed so
  previous/consumption/amount stay continuous.
- A **meter replaced** flag accepts a lower reading and sets that row's
  previous value to zero, keeping a visible reset in the history.

## 0t. Phase 1t — automated C2B registration (landed)

- Saving an organization's Daraja credentials now registers its **C2B
  confirmation and validation URLs** with Daraja, pointing at that
  organization's tenant domain.
- The registration outcome, message, URLs and timestamp are stored on the
  M-Pesa setting. Payment setup shows the status and offers Re-register.
- A registration failure never rolls back saved credentials; it is recorded
  and shown as a warning.
- `/payments/c2b/validate` answers Daraja's validation hook with an accepted
  result, so unregistered paybills can still enqueue confirmations.

## 0u. Phase 1u — per-property overrides and CSV rounds (landed)

- Organization meter services can be overridden per property: unit and default
  rate, with blank fields inheriting the organization value. The meter round
  uses the effective property rate.
- The round exports a CSV template with each eligible unit, previous reading
  and effective rate. Filled rows import as one batch; invalid rows are
  reported together by row and nothing is created until the file is clean.
- Reading history exports as CSV for the current month/unit filter.

## 0v. Phase 1v — tenant statements and sharing (landed)

- `/statements` shows a month of statements for every active tenancy:
  rent, fixed extras, one-time charges, payments received, balance now and
  plan progress.
- Each statement has a revocable share link, a server PDF and the usual
  Copy/WhatsApp/Revoke menu.
- Owners can send the month to every reachable tenant in one action. Account
  holders route by their channel preference; unregistered tenants with a
  phone get SMS. Tenants with no contact are skipped and reported.

## 0w. Phase 1w — scheduled statements and delivery tracking (landed)

- Each organization can auto-send statements on a chosen day (1–28); the
  daily `statements:send-scheduled` command queues last month for those
  organizations and skips months already queued or sent.
- Sending now creates one `statement_deliveries` row per tenancy and queues a
  job per row. The job owns the share token, channel and delivery result.
- The Statements page shows the month's delivery log with status, channel,
  attempts, error and a Retry action for failed or skipped rows.

## 0x. Phase 1x — due-period allocation and closing balances (landed)

- `RentArrearsService::allocationFor()` walks due periods oldest-first and
  applies received money to each. It returns per-period expected, paid,
  remaining and status, plus advance and outstanding.
- `balanceAt()` is the same view as of a date, so a statement can show a true
  opening balance (day before the month), closing balance (month end) and a
  credit when the tenancy is paid ahead.
- Statements now show opening, charges, paid and closing, a rent-period table
  with per-period status, and the same figures in the shared page and PDF.
- Deposits are excluded from statement payments and balances: they are held,
  not earned.

## 0y. Phase 1y — statement letterheads and owner statements (landed)

- Statement letterhead: organization defaults (display name, address, phone,
  email, footer, logo) with per-property overrides. A blank property field
  inherits the organization value; logos live on the public disk under
  `{org-slug}/branding`.
- Tenant statements and their PDFs carry the effective letterhead for the
  property.
- `/owner-statements` shows a month per property: collections by type,
  expenses (with categories), net, closing arrears and occupancy.
- Each property has a revocable owner-statement share link and PDF, with
  the same letterhead and a per-tenancy rent-due / paid / outstanding table.

## 0z. Phase 1z — month-end close (landed)

- Closing a past month writes one `statement_snapshots` row per lease active
  in it: expected, paid, outstanding, advance and the complete statement
  payload. The closed month renders that payload verbatim.
- Later open months take their opening balance from the previous closed
  snapshot; unclosed months stay live.
- Payments cannot be created, edited, deleted or allocated into a closed
  month (including M-Pesa matching). Reopen the month to correct it.
- Only owners can close or reopen. Later closed months block closing or
  reopening an earlier one, and the current/future months cannot close.
- Close and reopen are recorded in the `statements` activity log.
- Ended tenancies with a snapshot still appear on the closed month page.

## 1a. Phase 2a — close-aware reporting and bulk close (landed)

- Owner statements for a closed month read the lease snapshots: collections
  by payment type, tenant rent due / paid / outstanding and arrears are the
  frozen figures. Expenses remain live for that month.
- Rent arrears and ageing now use the latest closed snapshot as their
  expected baseline, adding only post-close rent and utility. A later rent
  edit no longer reprices a closed month.
- The close sheet previews tenancy count, charges, paid and closing balance
  before freezing.
- Owners can close an inclusive range of up to 36 past months in one action;
  already closed months are skipped and later closes are refused upfront.

## 1b. Phase 2b — owner statement freeze and delivery (landed)

- Closing a month also writes an `owner_statement_snapshots` row per
  property, freezing collections, expenses, net, arrears and the tenant
  table. Reopening deletes them.
- Bulk close runs in one transaction, skips already closed months and
  reports which months were skipped.
- The close sheet uses a server-side preview with warnings: month not ended,
  already closed, later close, no tenancies, pending payments.
- Owner statements can be queued per property to every organization owner's
  email, with one delivery row per property, a PDF attachment and a
  revocable share link. The owner statements page shows the delivery log and
  a retry action.
- Organizations can auto-send owner statements on a chosen day; the daily
  `statements:send-owner-scheduled` command queues the previous month.

## 1c. Phase 2c — owner recipients and per-recipient delivery (landed)

- A property can name its own owner-statement recipients: one email or phone
  per line, stored in `settings.owner_recipients`. Blank falls back to the
  organization owner accounts by email.
- Sending creates one delivery row per recipient and channel (`email` or
  `sms`), so a failed recipient does not block the rest and can be retried
  alone. Re-sending replaces the month's current delivery rows.
- Email recipients get the PDF attachment and share link; SMS recipients get
  a short message with the share link.
- The owner statements page has a Recipients sheet per property and a
  delivery log showing channel, address, status, attempts and retry.

## 1d. Phase 2d — letterhead parity and delivery runs (landed)

- Receipts, lease agreements and board packs now use the effective
  letterhead (display name, address, contact, logo and footer), on the
  shared page and the PDF.
- Owner statement PDFs are cached per organization/property/month in
  `storage/app/private/owner-statements`; every email recipient and retry
  reuses the same file. Close/reopen and each send invalidate it.
- Every owner-statement send gets a ULID run id. Re-sending keeps the
  previous delivery rows, so the log is a history rather than a replace.
- Phone deliveries expose a `wa.me` forwarding link for the manager to
  send the statement over WhatsApp manually.

## 1e. Phase 2e — combined statements, fees and delivery runs (landed)

- `/owner-statements` shows a combined card for the month with totals across
  properties, its own revocable share link and a combined PDF that lists
  per-property totals.
- A property can set a management fee percentage in the owner settings
  sheet. Each section now carries management fee and owner distribution
  (collected − expenses − fee); the combined statement sums them.
- The delivery log is grouped by send run. Each run shows sent/failed/queued
  counts and can resend its failed or skipped recipients in one action.
- Owner statement PDFs use the configured filesystem disk (local or S3) and
  are generated under a cache lock, so multiple recipients/workers share one
  file.

## 1f. Phase 2f — combined delivery and fee rules (landed)

- The combined all-property statement can be emailed to the organization's
  owner accounts as its own delivery run, with per-recipient rows and the
  same retry/resend controls.
- Property terms now support a percentage fee, fixed fee, minimum fee, VAT,
  an effective-from date, a monthly reserve and a carried opening balance.
  Each owner section shows fee, reserve, opening balance and distribution.
- Combined PDFs are cached and locked like property PDFs, and the combined
  shared PDF reads the same cache.

## 1g. Phase 2g — carry-forward, fee ranges and combined scheduling (landed)

- When the previous month has a closed owner snapshot, its per-currency
  distribution becomes the next month's opening balance. A manual opening
  balance remains the fallback for months without a prior close.
- Management fee ranges add an until date alongside the from date.
- Combined statements can be sent by email or SMS to owner accounts, and
  scheduled on a chosen day through statements:send-owner-combined-scheduled.
- The combined card has its own schedule controls; delivery runs include
  combined rows with WhatsApp forwarding links.

## 1h. Phase 2h — payouts, fee history and reserve release (landed)

- Owner distributions can be recorded as payouts per property/month/currency
  with method, reference, status and paid date. A paid payout reduces the
  distribution carried into the next opening balance.
- Management fees are a history of date-ranged rules, edited in their own
  sheet; the latest applicable start date wins.
- Reserves hold monthly up to a target, release the excess automatically and
  allow a manual monthly release. Reserve balance carries through snapshots.
- Combined scheduled sending catches up after its send day when the month has
  not been queued or sent.

## 1i. Phase 2i — payout reconciliation and per-currency terms (landed)

- Multiple/partial owner payouts are allowed per property/month/currency;
  existing payouts can be corrected or deleted through the payout routes.
- `/owner-statements/payouts/reconciliation` shows distribution, paid,
  pending, variance and status by property/currency, with CSV export.
- Fee rules and reserve terms can be scoped per currency. Fee rules for the
  same currency cannot overlap, and fee-rule changes are written to the
  statements activity log.
- Combined scheduled sending catches up every month after the last combined
  send through the previous month.

## 1j. Phase 2j — payout editing and reconciliation exports (landed)

- Payout sheet lists recorded payouts for the selected property/currency and
  allows editing or deleting them; new payouts default to the remaining
  distribution.
- Property-level owner statements catch up every month after the last send,
  matching combined scheduling.
- Fee overlap validation treats an all-currency rule as overlapping every
  specific-currency rule.
- Payout reconciliation filters by property and currency and exports CSV or
  PDF with the organization letterhead.

## 1k. Phase 2k — payout history, import and ageing (landed)

- `/owner-statements/payouts/history` lists payouts across properties with
  filters for year, month, property, currency and status, plus CSV export.
- Payout CSV import accepts property slug, period, currency, amount, method,
  reference, status and paid date; a template is downloadable.
- Payout create/update/delete write activity-log entries.
- Reconciliation rows show payout detail, unpaid age in days and an ageing
  bucket.
- Combined and property catch-up are capped at the last 12 months.

## 1l. Phase 2l — payout matching and ageing (landed)

- Payout CSV import records an `owner_payout_imports` row, skips duplicate
  reference/amount/period rows and downloads row-level errors.
- Payout history paginates at 25 rows and shows the latest import summary.
- Reconciliation adds unpaid ageing by bucket and currency, on the page and
  in the PDF.
- Both scheduled catch-up commands accept `--dry-run` to preview without
  queueing.

## 1m. Phase 2m — bank matching and catch-up preview (landed)

- Bank/M-Pesa CSV lines are imported and fuzzy-matched to paid owner payouts
  by amount/currency plus reference and date score; unmatched lines can be
  ignored or rematched.
- Reconciliation ageing uses the oldest lease due date where available,
  falling back to month end.
- Payout import history lists every import with its error CSV.
- A catch-up preview page shows the combined and per-property months the
  schedulers would queue, without queueing them.

## 1n. Phase 2n — bank workspace and queue-from-preview (landed)

- Bank lines can be manually matched to a chosen paid payout or unmatched
  again, in addition to fuzzy auto-matching.
- Bank imports are recorded with matched/unmatched/skipped counts and a
  downloadable error CSV history.
- The catch-up preview can queue its listed property and combined months.
- Ageing exports as its own CSV.

## 1o. Phase 2o — inspection and audit letterheads (landed)

- Inspection pages and server-generated inspection report PDFs use the
  property letterhead: display name, address, contact, logo and footer.
- Inspection PDFs include the structured areas, recommendations and notes.
- Audit-log PDF exports use the organization letterhead.

## 1p. Phase 2p — shareable inspection reports (landed)

- Inspection reports get revocable share links and a public shared page.
- PDFs embed inspection photos as data URIs and include an acknowledgement
  block for inspector, tenant, signature and date.
- Reports can be emailed to the active tenant and organization owners with
  the PDF attached and the share link in the body.

## 1q. Phase 2q — inspection delivery and acknowledgement (landed)

- Inspection reports queue one delivery row per tenant/owner recipient and
  channel (email PDF, SMS link), with attempts and per-row retry.
- Inspection reports capture an acknowledgement name, date and notes, shown
  on the page, shared page and PDF.
- PDF photos are resized/JPEG-compressed and the first photo becomes a cover.
- Inspection delivery log appears on the inspection page.

## 1x. Phase 2x — multi-service meter CSV import (landed)

- Meter CSV templates list every active service with a `service` column.
- Import validates each row independently, creates the valid rows and
  reports the failed rows by line and service instead of rejecting the file.

## 1w. Phase 2w — C2B re-registration on provisioning (landed)

- Enterprise custom-domain provisioning re-registers C2B callback URLs
  when the organization already has Daraja credentials.

## 1v. Phase 2v — per-property meter active flag (landed)

- Meter service overrides can now set `is_active`, so a property can switch
  a service off without disabling it organization-wide.

## 1u. Phase 2u — bank reconciliation hardening (landed)

- Bank matching tolerates up to 1% amount drift (minimum 1.00) and scores
  exact amounts higher.
- Duplicate bank lines are skipped on import.
- Manual match/unmatch/ignore actions write statements activity-log entries.

## 1t. Phase 2t — lease payment schedule PDF (landed)

- Lease view offers a letterheaded payment schedule PDF for the next 12
  due dates, using the current rent.

## 1s. Phase 2s — receipt history pagination (landed)

- Tenant portal rentals and payments pages paginate receipts at 20, so
  history is no longer capped at the last 20.

## 1r. Phase 2r — tenant acknowledgement and inspection runs (landed)

- Tenants see their unit inspection reports at `/searcher/inspections` and
  can acknowledge a report with name and notes.
- Inspection report deliveries carry a run id; the inspection page groups
  them and can resend failed/skipped rows for a run.
- Inspection PDFs are cached and locked per inspection, invalidated on
  regeneration and acknowledgement.
- Photos can carry a caption and sort order; PDFs and the shared page use
  both.

## 1. Recommendation in one paragraph

Do **not** rewrite the data model or fork the product. Keep `Property`, `Unit`,
`Person`, `Occupant`, `Lease` and `Payment` as the source of truth and build a
**mode-rendered Simple surface** on the same tenant URLs, reusing the existing
Actions and Services. Ship it behind an organization flag in **vertical
slices**, starting with the Simple shell + Home + Record payment. Pro pages stay
untouched; Simple becomes a different lens over the same records.

Why this and not a big-bang: the backend already has the hard parts — occupant
move-in/out, bulk additional charges, split utility bills, C2B ingestion, phone
OTP, a tenant portal and `payment.record` scoped to caretakers. The missing
piece is the Simple experience, not the domain.

---

## 2. What already exists (and should be reused)

| Capability | Where it lives | State |
|---|---|---|
| Organization mode (`simple`/`pro`) | `Organization::mode()`, `settings.mode`, `HandleInertiaRequests` | Working, tested |
| Phone or email login + OTP | `OtpController`, `auth/otp`, `LoginRequest` | Working |
| Setup funnel (org → asset → plan → team → review) | `OnboardingController`, `setup/*` | Working, too long for Simple |
| Property card list + dashboard | `PropertyController`, `organisation/properties/*` | Working, Pro-flavoured |
| Units table + add/edit/view **sheets** | `UnitController`, `organisation/unit/index` | Close to Simple |
| Occupants + quick add + move-out **sheets** | `OccupantController`, `organisation/occupants/index` | Close to Simple |
| Occupant move-in/out Actions | `MoveOutOccupant`, `MoveInOccupant`, `OccupantService` | Working |
| Record payment + resolve lease | `PaymentController`, `PaymentService`, `payments/form` | Working, but a **page** |
| C2B ingestion + auto-match (phone + exact rent) | `RecordMpesaC2b`, `AutoMatchPayment`, `C2bController` | Working, no account-ref match |
| Payment details (Till/Paybill/notes) | `settings.payment_details`, `UpdatePaymentDetails`, Billing page | Working, buried in Billing |
| Bulk charges on leases | `BulkCreateLeaseAdditionalCharges`, `LeaseController` | Working |
| Split utility bill across occupied leases | `SplitUtilityBill`, `LeaseController` | Working |
| Utility charges + meter readings | `UtilityCharge`, `UtilityReadingController` | Working, Pro-flavoured |
| Deposit refund + move-out flow | `DepositRefundController`, `formalRefundFlow` | Working, Pro-flavoured |
| Agreement templates + lease agreement text/media | `AgreementTemplate`, `Lease.agreement_text`, media `agreement` | Working, English only |
| Rent reminders (email/SMS) | `SendRentReminder`, `remindBulk` | Working |
| Staff/roles + `payment.record`, `expense.record` | `SubPermissionKey`, `DefaultSubRoles`, `StaffController` | Working |
| Tenant portal (leases, balance, payment details, move-out) | `searcher/rentals`, `Searcher\LeaseController` | Working, no “Pay now” |
| STK push | `InitiateMpesaPayment` / `HandleMpesaCallback` | **Billing only**, not rent |

---

## 3. Gap matrix — spec screen vs code today

| Spec screen | Current implementation | Gap | Reuse |
|---|---|---|---|
| **S1 Welcome + language** | Guest home, onboarding | No language choice; no Simple promise copy | Onboarding shell |
| **S2 Phone OTP** | `OtpController` supports phone/email | Onboarding still asks for password; not phone-first | OTP service |
| **S3 First run** | org → first asset → plan → team → review | Too long; no units/tenant step; plan blocks the first win | `BecomeLandlord`, `PropertyController@create`, `OccupantService` |
| **S4 Home** | Org dashboard (KPIs, charts) | No unit grid with Paid/Partial/Not paid/Vacant; sortable attention list | `RentArrearsService`, `OrganizationDashboardService` queries |
| **S5 Houses** | Properties card grid | Branch filter and Pro branch form leak in | `PropertyController@index` |
| **S6 Add house** | Full page `organisation/properties/create` | Must be a sheet; Simple fields only | `PropertyAssetForm` |
| **S6b Land** | Advanced land pages (sections, leases) | Simple needs basic land only; sections/leases hide | `LandParcelController` |
| **S7 Units** | Table + add/edit sheets | No paste/bulk count; charges section is Pro-flavoured | `UnitController`, `ResponsiveOverlay` |
| **S8 Unit detail** | View sheet | Close | Existing sheet |
| **S9 Add tenant** | Occupant quick/full sheets, property-scoped | Cross-property entry; Simple defaults; agreement choice | `OccupantService::create` |
| **S10 Tenant detail** | Occupant view sheet | Cross-property list | `OccupantPresenter` |
| **S11 Record payment** | Full page `payments/form` | Must be a sheet; amount/month defaults; receipt share | `PaymentService`, `resolve` |
| **S12 Receipt** | Full page `payments/receipt` | Should be a sheet/share surface | Receipt page payload |
| **S13 Charges** | Utility charges + bulk lease charges + split bill | No single “add charge to one/many units” UI | `BulkCreateLeaseAdditionalCharges`, `SplitUtilityBill` |
| **S14 Move-out** | Occupant move-out sheet + deposit refunds module | No 3-step deposit/refund summary; owner approval | `MoveOutOccupant`, `DepositRefund` |
| **S15 Agreement** | Templates + occupant agreement page | No language; no upload/template choice in Simple | `AgreementTemplate`, `Lease` media |
| **S16 Reminders** | Lease remind + bulk | No editable WhatsApp template; channel choice hidden | `SendRentReminder` |
| **S17 Expenses** | Index + full page form | Must be a sheet; Simple categories; caretaker totals | `ExpenseController` |
| **S18 Money** | Payments index (manage-only) + expenses | No Simple ledger; caretaker cannot see index | `PaymentController@index` |
| **S19 Payment setup** | Section inside Billing (subscription page) | Needs its own owner-only page; STK toggle; per-house details | `UpdatePaymentDetails` |
| **S20 Team** | Staff page (email invite) | Phone invite; caretaker landing; no totals | `StaffService` |
| **S21 Caretaker** | No caretaker home; dashboard shows totals | Today list, own collections, no portfolio totals | Delegations + `payment.record` |
| **S22 Tenant home** | `searcher/rentals` | No balance hero, no Pay now, no language | `Searcher\LeaseController` |
| **S23 Tenant pay (STK)** | Missing for rent | New intent + callback + UI | M-Pesa client, billing STK pattern |
| **S24 Settings + language** | Profile/preferences | No language; payment setup location | `settings/*` |

---

## 4. Missing backend (small, additive)

1. **`SimpleHomeService`** — one payload: collection summary, unit statuses
   (paid/partial/not paid/vacant), attention list. Reuses
   `RentArrearsService`; no schema change.
2. **Cross-property tenant index** — occupants are property-scoped today. Add
   a tenant query scoped to accessible properties, reusing `OccupantPresenter`.
3. **Rent STK intents** — a `rent_payment_intents` table (or generalize
   `payment_attempts`) + `InitiateRentStk` / `HandleRentStkCallback`; idempotent
   by `checkout_request_id`, rate-limited, linked to a `Payment` on success.
4. **C2B account-reference matching** — `AutoMatchPayment` currently matches
   only phone + exact rent. Add `bill_ref` matching (unit code / tenant code)
   before phone fallback; leave ambiguity in suspense.
5. **Agreement language** — `agreement_templates.language` (+ optional lease
   `agreement_language`), with EN/SW starter templates. No auto-translation.
6. **Payment details per house (optional)** — org-level today; Simple can start
   org-level, per-property override later.
7. **Caretaker payload gating** — server-side removal of totals/reports for
   non-owners with `payment.record`, not just hidden UI.
8. **Language dictionary** — Simple screens, SMS/WhatsApp templates and
   agreement templates only; full app i18n is a separate project.

No change to `Property`, `Unit`, `Occupant`, `Lease`, `Payment` schemas for the
core flow.

---

## 5. Approach options

### A. Same URLs, mode-rendered pages — **recommended**

`/overview` renders `simple/home` when the org is Simple; `/properties` renders
`simple/houses`; `/payments` renders `simple/money`. New Simple-only routes
(`/tenants`, `/charges`, `/payments/setup`) fill the gaps. One layout switch:
Simple pages use `SimpleLayout`, Pro pages keep `AppLayout`.

- No route duplication or permission drift.
- Mode switching keeps the same bookmark.
- Pro pages untouched; only the controller branch is new.
- Cost: a handful of controllers gain a mode branch; pages are separate files.

### B. Separate `/simple` route group

Strict isolation and a clean prefix, but duplicates routes/middleware, changes
URLs when mode changes, and risks two permission maps drifting. Fallback only.

### C. Conditional rendering inside existing pages

Least new files, but every Pro page becomes a forest of `if (simple)`, and the
Simple UX inherits Pro layout constraints. Not recommended.

### D. Big-bang data-model rewrite (Tenant/Tenancy/Billing)

Not justified. The existing Person/Occupant/Lease model already expresses the
Simple concepts; a rewrite risks money bugs and the Pro product.

**Recommendation: A**, with a `simple_v2` organization flag for pilot rollout
and instant rollback.

---

## 6. Phases and the first slice

### Phase 0 — align and scaffold (1–2 days)

- Approve this approach and the decisions in §8.
- Add `simple_v2` flag (org setting) and a `SimpleLayout`.
- Add a `SimpleModeTest` that asserts the current Pro pages still render and
  the Simple branch is behind the flag.
- No user-facing change.

### Phase 1 — shell, Home, record payment (1–2 weeks)

- `AuthLanding`: Simple owners land on `/overview`, not the central dashboard.
- Sidebar: Simple shows **Home · Houses · Tenants · Money**; hide Leases,
  Deposit refunds, Staff, Roles, Billing, Land parcels, Inspections, Reports,
  Audit, AI, Trash. Keep “Show all features”.
- `OrganizationDashboardController`: Simple → `simple/home` with
  `SimpleHomeService`; Pro → existing dashboard.
- `simple/home`: collection card, month switcher, unit grid, attention list.
- Record payment as a **sheet** on Home/tenant: reuse `tenant.payments.store`
  and `resolve`; default amount/month; receipt sheet.
- Server-side: a caretaker never receives totals (even if the UI is bypassed).
- Tests: Simple landing, grid statuses, payment sheet, receipt, Pro unchanged.

### Phase 2 — houses, units, tenants, move-out, charges (2–3 weeks)

- Houses: Simple page over `PropertyController@index`; add house **sheet**
  reusing `PropertyAssetForm`; hide branch/type/photos.
- Units: bulk add/paste; optional charges; Simple columns.
- Tenants: cross-property index; add tenant sheet (occupant + active lease);
  move-out 3-step sheet reusing `MoveOutOccupant` and deposit refunds.
- Charges: one “Add charge” sheet over `BulkCreateLeaseAdditionalCharges` /
  `SplitUtilityBill`; fixed and metered.
- Expenses: sheet, Simple categories, caretaker records but no totals.
- Agreement: upload/template sheet; language choice (add column); share/print.

### Phase 3 — money infrastructure + tenant portal (2–4 weeks)

- Dedicated owner Payment setup page (move out of Billing).
- C2B account-reference matching; unmatched queue in Simple Money.
- Rent STK: intent table, initiate/callback actions, “Pay now” on tenant portal,
  receipt, failure states, rate limiting.
- Tenant portal balance hero + language + receipts.
- Bank/Paybill manual confirmation.

### Phase 4 — caretaker, language, onboarding (2–3 weeks)

- Caretaker Today home; own collections; handover; no totals.
- Phone invite + caretaker landing.
- Simple onboarding: house → units → tenant, plan/team deferred (see §8).
- EN/SW dictionary for Simple screens and messages; agreement templates.
- Voice pilot behind a flag.

### Phase 5 — land/BNB and polish

- Basic land in Simple; advanced land stays Pro.
- Short-stay lite; full Stays add-on later.
- Simple reports (month summary) and Pro polish.

---

## 7. First PR (what I would actually change)

1. `doc/UI/simple-mode-gap.md` (this document) and the approved decisions.
2. `Organization` flag `simple_v2` (settings, no migration).
3. `SimpleLayout` + `simple` navigation split in `AppSidebar`.
4. `AuthLanding` Simple branch → `/overview`.
5. `OrganizationDashboardController` branch + `SimpleHomeService` + `simple/home`.
6. `SimpleModeTest`: owner sees grid, Pro sees charts, caretaker payload has no
   totals (flagged), mode switch preserves access.
7. No payment sheet in PR 1; it lands in PR 2 so the home can be reviewed first.

Why this order: Home is the product thesis (“who paid, who owes, what is
empty”). If that screen is right, the rest is execution. If it is wrong, we
learn before touching payments.

---

## 8. Decisions needed before coding

1. **Route strategy** — same URLs with mode-rendered pages (recommended) or a
   separate `/simple` group?
2. **Onboarding** — skip plan/team for Simple and defer to a banner after the
   first month (recommended), or keep the current funnel?
3. **Rollout** — `simple_v2` flag on pilot organizations first (recommended) or
   all Simple orgs at once?
4. **Language scope** — Simple labels + SMS + documents first (recommended) or
   full UI translation now?
5. **Caretaker** — allow “collected by me today” for handover (recommended) or
   no money figures at all?
6. **STK fees** — show “M-Pesa charges may apply” and absorb (recommended), or
   pass to tenant as a setting?
7. **BNB** — lite in Simple now (recommended) or add-on only?

---

## 9. Guardrails

- **Pro is the regression suite.** Every phase runs the existing 105 feature
  tests; no Pro page changes unless it is a bug fix.
- **Server-side gating.** A caretaker must not receive totals in props, even if
  the UI is bypassed.
- **Money truth.** Simple hides optional precision, never currency/amount/payer/
  unit/date (see `README.md` §4.5 and `.ai/rules/pages.md`).
- **No duplicate business logic.** Simple pages call the same Actions/Services;
  new code lives in payload adapters and presentation.
- **Idempotency for money.** STK callbacks and C2B retries resolve to one row;
  no double-posting.
- **Rollback.** The `simple_v2` flag returns an organization to the current
  experience without a deploy.

---

## 10. What I would do first, concretely

If you approve approach A and the first three decisions, the first working
change is:

> A Simple organization logs in → lands on a Home that shows this month's
> collection and a grid of units (Paid / Partial / Not paid / Vacant), with the
> sidebar trimmed to Home · Houses · Tenants · Money. Pro organizations see
> exactly what they see today.

That is one controller branch, one service, one page, one layout, one flag and
one test file. Everything else follows the same pattern.
