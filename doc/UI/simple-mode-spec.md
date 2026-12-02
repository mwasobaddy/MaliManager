# Simple mode — screen-by-screen spec

**Status:** draft for build · December 2026
**Audience:** product, design and engineering
**Companion:** [`simple-mode-product-review.md`](simple-mode-product-review.md) (why),
[`README.md`](README.md) (mock/port conventions)

This spec covers the Simple workspace: owners (landlords) and caretakers, plus
the tenant-facing portal that makes “Pay now” possible. It is deliberately
independent of the current code.

---

## 0. Decisions taken from the interview

| Topic | Decision |
|---|---|
| **Caretaker access** | Separate login. Can record collections and expenses, sees unit-level balances, **cannot see portfolio totals, reports, bank details or settings**. |
| **Payments** | Cash, M-Pesa Till (Buy Goods), M-Pesa Paybill, C2B, bank app → Till/Paybill, Paybill → bank account. Owner sets up collection details once; tenants get an **STK push** from “Pay now”. |
| **Portfolio** | Multiple buildings with mixed bedsitters, 1BR, 2BR. Units carry an optional type; buildings do not need branches in Simple. |
| **Short stays / BNB** | Basic manual bookings in Simple; calendar sync, OTA, dynamic pricing and guest messaging are Pro / add-on. Do not force a one-room host into Pro. |
| **Land parcels** | Basic land asset in Simple (rent, tenant, payments). Subdivisions, documents, GIS and long leases are Pro. Do **not** make the asset itself a higher tier. |
| **Agreements** | Tenant may sign a landlord-written English agreement. Offer **English / Kiswahili / both** for templates; upload existing documents. |
| **Devices** | Tecno, Itel and similar Android phones; low RAM, intermittent data. No heavy charts, server-side PDFs, offline cash entry. |
| **Voice** | Pilot, opt-in, confirm-before-save. Not in the navigation and never in the money path without confirmation. |
| **Spend** | Compound cleaning, caretaker, repairs, SMS bundles. Simple needs recording, not approvals or budgets. |

---

## 1. Principles

1. **Four destinations, one primary action per screen.** Owner: Home · Houses ·
   Tenants · Money. Caretaker: Today · Houses · Record · More. Tenant: Home ·
   Payments · Issues · Profile.
2. **Month is the unit of work.** “December rent”, not “billing period”. No date
   pickers unless the user is choosing a move-in or move-out date.
3. **Plain words.** House, unit, tenant, rent, deposit, balance, paid, not paid,
   vacant. Never lease, occupant, ledger, allocation, suspense, reconciliation
   in Simple copy (the concepts can exist behind the screen).
4. **Money truth in every mode.** Currency, amount, payer, unit and date are
   never hidden by Simple/Pro. Only optional precision is.
5. **Phone-first.** 44px targets, 16px inputs, numeric keypads for money,
   bottom sheets, no hover-only actions, no drag-and-drop.
6. **Offline-tolerant.** A cash payment must record without a connection and
   sync later, with a visible “Pending sync” state.
7. **Language is per user and per document.** UI and SMS in English or
   Kiswahili; an agreement can be in either, or both.
8. **Trust is the feature.** Every money action is attributed, reversible and
   confirmed with the tenant, unit and month visible.

---

## 2. Roles and permissions

| Capability | Owner | Caretaker | Tenant |
|---|---|---|---|
| Add/edit houses, units, rents | ✅ | — | — |
| Add tenant | ✅ | ✅ (unit rent only) | — |
| See unit + tenant balance | ✅ | ✅ (to collect) | own only |
| Record cash / M-Pesa reference | ✅ | ✅ | — |
| See portfolio totals, reports, owner statement | ✅ | **—** | — |
| See “collected by me today” for handover | ✅ | ✅ | — |
| Record expense | ✅ | ✅ (own entries) | — |
| See expense totals | ✅ | **—** | — |
| Move out | ✅ | request → owner approves | request |
| Change rent, deposit, payment details | ✅ | — | — |
| Refund / delete a payment | ✅ | — | — |
| Upload/create agreement | ✅ | upload only | sign/view |
| Invite staff | ✅ | — | — |
| Pay rent (STK / details) | — | — | ✅ |
| Report an issue | — | ✅ | ✅ |

**Caretaker copy:** “You can record what tenants pay. Totals and reports stay
with the owner.” If a caretaker taps a hidden total, show a small explanation,
not a permission error.

---

## 3. Navigation

### Owner (phone)
Bottom bar: **Home · Houses · Tenants · Money**. Avatar → Settings, Team,
Payment setup, Language, Help.

### Owner (tablet/desktop)
Same four sections in the sidebar; the Home grid becomes the landing page.
No branch filter in Simple — a house switcher at most.

### Caretaker
Bottom bar: **Today · Houses · Record · More**. “Record” opens Record payment.
No Money tab, no totals. More → Handover, Issues, Language, Help.

### Tenant
**Home · Payments · Issues · Profile.** No totals, no other units.

---

## 4. Screens

Each screen lists purpose, entry points, fields, copy, edge cases and the Pro
delta. Copy is English first; Kiswahili is in the glossary and needs native
review before ship.

**Screen map**

| ID | Screen | Primary user |
|---|---|---|
| S1 | Welcome + language | all |
| S2 | Sign in (phone OTP) | all |
| S3 | Owner first run | owner |
| S4 | Owner home — this month | owner |
| S5 | Houses list | owner, caretaker |
| S6 | Add / edit house | owner |
| S6b | Land parcel (basic) | owner |
| S7 | Units + bulk add | owner |
| S8 | Unit detail | owner, caretaker |
| S9 | Add tenant (move-in) | owner, caretaker |
| S10 | Tenant detail | owner, caretaker |
| S11 | Record payment | owner, caretaker |
| S12 | Receipt | owner, caretaker |
| S13 | Charges (one / many / metered) | owner |
| S14 | Move-out | owner |
| S15 | Agreement | owner, tenant |
| S16 | Reminders | owner |
| S17 | Expenses | owner, caretaker |
| S18 | Money (owner) | owner |
| S19 | Payment setup | owner |
| S20 | Team — invite caretaker | owner |
| S21 | Caretaker today | caretaker |
| S22 | Tenant home | tenant |
| S23 | Tenant pay (STK) | tenant |
| S24 | Settings + language | all |

---


### S1. Welcome and language

**Purpose:** choose a language and explain the promise in one sentence.

**Entry:** first open, or from Settings.

**Layout:** logo, one headline, two language cards (English / Kiswahili), one
primary button, “I already have an account”.

**Copy**
- EN: “Manage your houses, know who has paid, and remind the rest.”
- SW: “Simamia nyumba zako, jua amelipa nani, na wakumbushe wengine.”
- Button: “Continue” / “Endelea”.
- Small: “You can change this later.” / “Unaweza kubadilisha baadaye.”

**Edge cases**
- Device language detected; preselect but do not auto-advance.
- Returning user goes straight to sign-in.
- Language change later applies to UI and new messages, not past documents.

**Pro delta:** none; language is available in both modes.

---

### S2. Sign in with phone

**Purpose:** identify the user without email or passwords.

**Fields**

| Field | Type | Required | Notes |
|---|---|---|---|
| Country | fixed +254 | yes | Show flag and prefix |
| Phone | tel, 9 digits | yes | Strip leading 0; validate Safaricom/Airtel/Telkom ranges loosely |
| Code | 6 digits | yes | 5-minute expiry, resend after 30s |

**Copy**
- “What is your phone number?” / “Namba yako ya simu ni gani?”
- “We sent a code to 0712 345 678.” / “Tumetuma msimbo kwa 0712 345 678.”
- “Resend code” / “Tuma tena”.
- Errors: “That code is not correct. Try again.” / “Msimbo si sahihi. Jaribu tena.”

**Edge cases**
- No SMS: offer “Send code on WhatsApp” fallback.
- Shared phone: allow, but never show another user’s data without re-auth;
  switching accounts requires OTP.
- New phone: OTP to the new number plus owner approval if the user is a tenant
  or caretaker.
- Too many attempts: 5 per 15 minutes, then wait with a timer.
- Existing tenant invited by SMS lands here; after OTP, go to Tenant home.

**Pro delta:** none.

---

### S3. Owner first run (under 5 minutes)

**Purpose:** get to a first house and a first rent record without a setup
wizard hangover.

**Steps**
1. “What should we call you?” — first name only.
2. “What do you manage?” — Rentals / Short stays / Land (multi-select chips).
3. “Add your first house” — name + area; “How many units?” optional.
4. “Add units” — quick rows or paste a list; rent per unit.
5. “Add your first tenant” — optional; skip is allowed.
6. Done: “You’re ready. Record your first payment.”

**Fields (house)**
`name` (required, 2–60 chars), `area` (required, free text, e.g. “Kahawa
Wendani”), `units_count` (optional, 1–200).

**Copy**
- “Start with one house. You can add the rest later.”
- “You can skip this step.” / “Unaweza kuruka hatua hii.”
- Progress: “1 of 4” with a thin bar, not a stepper that traps.

**Edge cases**
- Resume after abandoning; save drafts locally.
- “I have many houses” → allow adding houses before units.
- No units yet: Home shows an empty state with “Add units”.
- Owner already has an account: skip to add house.

**Pro delta:** Pro onboarding adds branches, property types, team invites and
import. Simple never asks for them.

---

### S4. Owner home — “This month”

**Purpose:** answer “who has paid, who owes, what is empty” in one screen.

**Entry:** app open, bottom-bar Home.

**Layout (top to bottom)**
1. Greeting + month switcher (`‹ December 2026 ›`).
2. Collection card: **Collected KES 118,000 of 156,000**; “12 of 18 units
   paid”; a thin progress bar.
3. Attention chips: “4 not paid · 2 partial · 1 vacant”; tapping filters the
   grid.
4. Unit grid, 2-up on phones: unit name, tenant first name, status chip,
   amount due/paid. Sorted “needs attention first”, with a “By unit” toggle.
5. Quick actions: **Record payment · Add charge · Add expense · Remind**.
6. “Needs attention” list: unmatched M-Pesa, cash to confirm, 10+ days overdue.

**Copy**
- “Who has paid this month?” / “Nani amelipa mwezi huu?”
- Status: **Paid / Partial / Not paid / Vacant** · **Amelipa / Amelipa kiasi /
  Hajalipa / Tupu**.
- Empty: “No units yet. Add your first house.” / “Hakuna vyumba bado. Ongeza
  nyumba yako ya kwanza.”

**Edge cases**
- Month with no charges: show rent only and “No extra charges this month”.
- Tenant moved in mid-month: show “Moved in 12 Dec” and the prorated amount if
  the owner chose proration.
- Owner has one house: hide the house filter.
- Caretaker: no collection card, no totals; “Your collections today” only
  (see S22).

**Pro delta:** KPI trends, arrears ageing, branch filter, collection rate by
property, owner statement link. Simple never shows charts.

---

### S5. Houses list

**Purpose:** pick a building or add one.

**Layout:** cards: name, area, “18 units · 16 occupied”, this month’s status
(“4 not paid” for owner; “4 to collect” for caretaker). Add button.

**Copy:** “Your houses” / “Nyumba zako”; “Add house” / “Ongeza nyumba”.

**Edge cases:** zero houses → empty state with a single CTA; archived houses
hidden behind “Show archived”; caretaker sees only assigned houses.

**Pro delta:** branch grouping, portfolio filters, per-house P&L.

---

### S6. Add / edit house

**Fields**

| Field | Type | Required | Notes |
|---|---|---|---|
| Name | text | yes | “Kahawa Apartments” |
| Area | text | yes | Free text; suggest nearby areas |
| Type | chips | yes | Residential / Short stay / Land (default Residential) |
| Units | number | no | Creates rows after save; can be skipped |
| Photo | image | no | Compressed; not required |

**Copy**
- “Which house is this?” / “Hii ni nyumba gani?”
- “Area or estate” / “Eneo au mtaa”.
- Helper: “Use the name your tenants know.” / “Tumia jina wapangaji
  wanalijua.”

**Edge cases**
- Duplicate name in the same area: warn, allow.
- Land selected: switch to the land fields (S6b), no units.
- Short stay selected: units get nightly rate option; calendar features are
  Pro (S7).
- Archive, never hard-delete, when there is history.

**Pro delta:** branch, property type master data, map link, photos gallery,
amenities, owner splits.

---

### S6b. Land parcel (Simple)

**Fields:** name, area/location, size (acres), use (rental / farming /
development), rent amount, frequency (month / season / year), tenant/farmer
name + phone, start date (optional), notes.

**Copy:** “Land parcel” / “Shamba”; “Who uses it?” / “Nani anaitumia?”

**Edge cases:** no tenant yet → “Vacant land”; rent frequency other than month;
part-year payments; documents are Pro.

**Pro delta:** subdivisions/plot numbers, GIS/map, documents, long leases,
agent commission, utilities.

---

### S7. Units and bulk add

**Purpose:** create the rent roll quickly.

**Layout:** grouped by house; row: unit name, type, rent, status, tenant.
Primary action “Add units”.

**Add units**
- Mode A: quick rows (name, type optional, rent).
- Mode B: “Add 10 units” with prefix + start number (A1…A10).
- Mode C: paste a list (`A1`, `A2`, `B1`), one per line.
- Charges: “Apply to all new units” checklist (water, garbage, security).

**Fields**

| Field | Type | Required | Notes |
|---|---|---|---|
| Unit name | text | yes | Unique per house |
| Type | chips | no | Bedsitter, 1BR, 2BR, Shop, Short stay |
| Rent | money | yes | KES, numeric keypad; defaults by type if set |
| Deposit | money | no | Default = rent |
| Charges | checkboxes | no | From house defaults |

**Copy**
- “Add units” / “Ongeza vyumba”.
- “Paste a list” / “Bandika orodha”.
- “The rent for A1” / “Kodi ya A1”.

**Edge cases**
- Duplicate unit name: block with a clear message.
- Rent 0: allow with confirmation (“Is this rent-free?”).
- 200-unit cap per house (Simple); beyond that, suggest import/Pro.
- Short stay: show “Nightly rate” instead of monthly rent; booking list is
  manual in Simple.

**Pro delta:** unit types master data, amenities, photos, floor plans, bulk
import, blocks/floors.

---

### S8. Unit detail

**Purpose:** the single place to act on a unit.

**Layout:** header (unit, house, status), rent + deposit, tenant card,
charges this month, meter reading, actions: **Record payment · Add charge ·
Add tenant / Move out · Photos · Notes**.

**Copy:** “Unit A-12” / “Chumba A-12”; “Occupied by Daniel” / “Inakaliwa na
Daniel”.

**Edge cases:** vacant → add tenant; occupied → move out first; unpaid balance
→ warn before archiving; short stay → bookings list.

**Pro delta:** unit photos gallery, amenities, inspection history, maintenance
history, lease documents.

---

### S9. Add tenant (move-in)

**Purpose:** create the tenancy without saying “lease”.

**Entry:** unit detail, Tenants tab, Home empty state.

**Fields**

| Field | Type | Required | Default / validation |
|---|---|---|---|
| Phone | tel | yes | Used for OTP and receipts; normalize to +254 |
| First name | text | yes | |
| Last name | text | no | |
| ID number | text | no | Masked after save |
| Unit | select | yes | Vacant units only; preselect if from unit |
| Rent | money | yes | From unit; changing warns |
| Deposit | money | no | Default = rent |
| Move-in date | date | yes | Today |
| Due day | select | yes | 1st (options 1–10, “Last day”) |
| Charges | checkboxes | no | Inherit from unit |
| Agreement | choice | no | Upload / template / skip |
| Notes | text | no | Free text |

**Copy**
- “Who is moving in?” / “Nani anahamia?”
- “Their phone number” / “Namba yao ya simu”.
- Helper: “We’ll send them a welcome SMS with their balance and how to pay.”
- “Add tenant” / “Ongeza mpangaji”.
- Success: “Daniel is in B-03. Next: send the agreement or record the first
  payment.”

**Edge cases**
- Phone already belongs to a tenant: offer “Use existing person”, do not
  duplicate.
- Unit occupied: block, link to current tenant.
- Rent differs from unit: warn “This is different from the unit rent.”
- Deposit 0: confirm.
- Future move-in: allow; show “Starts 01 Jan”.
- No smartphone: still add; SMS instructions work without the app.
- Shared phone: allow one phone on two tenancies with a warning.
- Caretaker: can add a tenant using the unit rent/deposit defaults; cannot override terms; owner is notified.

**Pro delta:** co-tenants, guarantor, lease term/renewal, escalation, notice
period, custom clauses, references, screening.

---

### S10. Tenant detail

**Purpose:** collect, communicate, move out, find the agreement.

**Layout:** name + phone, unit + house, balance card (due / paid / balance),
this month’s charges, payment history, agreement card, actions: **Record
payment · Remind · Move out · Call/WhatsApp**.

**Copy:** “Daniel Otieno” / “Balance: KES 14,000” / “Salio: KES 14,000”;
“Paid this month” / “Amelipa mwezi huu”.

**Edge cases:** no payments yet; partial; overpayment credit; tenant with two
units (Pro); moved-out tenant → read-only history.

**Pro delta:** lease timeline, renewals, amendments, documents, statements,
co-tenant management.

---

### S11. Record payment

**Purpose:** the most-used screen; under 10 seconds.

**Entry:** unit tile, tenant, Home quick action, caretaker “Record”.

**Fields**

| Field | Type | Required | Default / notes |
|---|---|---|---|
| Who paid | search | yes | Prefilled from unit/tenant; search name, unit or phone |
| Amount | money | yes | Prefilled with balance; numeric keypad |
| Method | chips | yes | Cash / M-Pesa / Bank / Other |
| Date | date | yes | Today |
| Month | month picker | yes | Current month; “Which month?” |
| Reference | text | conditional | Required for M-Pesa/bank if manual; optional for cash |
| Received by | read-only | yes | Logged-in user |
| Notes | text | no | Pro-only in Simple? Keep hidden in Simple |
| Proof | image | no | Receipt photo |

**Copy**
- “How much did they pay?” / “Wamelipa kiasi gani?”
- “Cash or M-Pesa?” / “Taslimu au M-Pesa?”
- “Which month is this for?” / “Hii ni ya mwezi gani?”
- Success: “Payment recorded. Share the receipt?” / “Malipo yameandikwa.
  Tuma risiti?”

**Edge cases**
- Amount > balance: allow, show credit.
- Amount < balance: mark partial; show remaining.
- Duplicate M-Pesa code: warn and link to the existing payment.
- Future month: allow prepayment.
- No tenant: “Unmatched payment” → owner suspense (Pro lite: caretaker
  cannot allocate).
- Offline: save with “Pending sync”; receipt number generated locally.
- Wrong month: allow correction; audit trail.
- Caretaker cash: owner notified; end-of-day handover.

**Pro delta:** split allocations across charges/months, auto-match, bulk
record, payment plans, write-offs, owner statements.

---

### S12. Receipt

**Purpose:** proof the tenant can keep and share.

**Layout:** house/unit, tenant, amount, month, method, date, received by,
receipt number; buttons **Share on WhatsApp · Print · Done**.

**Copy:** “Receipt” / “Risiti”; “Share” / “Tuma”; “Print” / “Chapisha”.

**Edge cases:** no phone → print; shared phone → share to tenant’s number;
partial payment receipt states “Partial payment”; reversal creates a credit
note, never edits the original.

**Pro delta:** branded receipts, PDF templates, bulk receipts, email.

---

### S13. Charges (one or many units)

**Purpose:** add water, garbage, security, service charge or a one-off.

**Entry:** Home quick action, unit detail, house detail.

**Fields**

| Field | Type | Required | Notes |
|---|---|---|---|
| Charge | chips | yes | Water, Garbage, Security, Electricity, Service, Other |
| Amount | money | yes | Per unit |
| Applies to | choice | yes | This unit / Selected units / All units |
| Fixed or metered | choice | yes | Metered shows readings |
| Previous / current reading | number | conditional | Metered only |
| Rate | money | conditional | Per m³/kWh or flat |
| Month | month | yes | Current |
| Tenant pays directly | toggle | no | Excludes from rent balance |

**Copy**
- “What is this charge for?” / “Malipo haya ni ya nini?”
- “Who should pay it?” / “Nani anapaswa kulipa?”
- “Water for all 12 units” / “Maji kwa vyumba vyote 12”.

**Edge cases**
- Charge already exists: warn/merge.
- Current reading < previous: block with a clear message.
- Vacant unit: exclude by default; allow “owner pays”.
- Metered without readings: allow flat amount.
- Mid-month move-in: prorate or full month, owner chooses.
- Tenant pays electricity directly: show as “paid directly”, not a balance.

**Pro delta:** utility catalog, meter routes, bulk readings, allocations,
recurring templates, service-charge schedules.

---

### S14. Move-out

**Purpose:** close a tenancy without losing money or history.

**Flow (3 steps)**
1. **When** — move-out date (today), final meter reading if metered, reason
   (optional), notice received (yes/no).
2. **Money** — rent due to date, unpaid charges, deposit held, deductions
   (amount + reason + photo), refund amount. Buttons: “Full month / Prorate /
   Waive” for the final month.
3. **Confirm** — summary, “Mark unit vacant”, “Send final statement”,
   “Refund by Cash / M-Pesa”.

**Copy**
- “When is the tenant leaving?” / “Mpangaji anaondoka lini?”
- “Deposit held: KES 28,000. Deductions: KES 3,500. Refund: KES 24,500.”
- “Unit will be vacant.” / “Chumba kitakuwa tupu.”

**Edge cases**
- Balance > deposit: keep amount owed; allow later payment; do not block
  move-out.
- Refund not paid yet: status “Refund pending”; reminder.
- Mid-month: proration choice, default prorate.
- Dispute: note + photo; owner decides.
- Re-let before refund: allowed; refund tracked separately.
- Caretaker: can start, owner approves.

**Pro delta:** inspection report, damage assessment, approval workflow, refund
payouts, notice letters, deposit interest (rare).

---

### S15. Agreement

**Purpose:** give them a document without forcing a legal product.

**Entry:** tenant creation or tenant detail.

**Choice:** “I already have one” (photo/PDF) or “Create one”.

**Create fields:** language (English / Kiswahili / Both), landlord name +
phone, tenant name + phone + ID, house/unit, rent, deposit, due day, start
date, end date (optional), notice period, utilities included, house rules,
extra terms.

**Sign:** owner signs with a finger; tenant signs on the same phone or via an
SMS link; or “Print and sign later”.

**Copy**
- “Do you already have an agreement?” / “Una mkataba tayari?”
- “Choose the language” / “Chagua lugha”.
- “We’ll prepare it. You can edit before sharing.”
- “This is a template, not legal advice.” (small print)

**Edge cases**
- Tenant cannot sign now: save as draft, remind.
- Uploaded document in a different language: record the document language.
- Low literacy: “Read aloud” (TTS) in the chosen language; pilot.
- Landlord-written English agreement: upload and attach; do not force a
  template.
- Name/ID mismatch: warn.
- Stored PDF must be shareable on WhatsApp and printable.

**Pro delta:** clause library, e-signature audit trail, renewals, per-property
templates, stamp duty reminders, bilingual legal review.

---

### S16. Reminders

**Purpose:** ask for money politely without a phone call.

**Entry:** Home “Remind”, tenant detail, unpaid chip.

**Template (editable)**
- EN: “Hi Daniel, a gentle reminder for December rent at B-03. KES 14,000 is
  still outstanding. Pay via M-Pesa Till 123456, account B-03. Thank you.”
- SW: “Habari Daniel, kumbusho la kodi ya Desemba ya B-03. KES 14,000
  imebaki. Lipa kupitia M-Pesa Till 123456, akaunti B-03. Asante.”

**Channels:** WhatsApp (opens the app, free), SMS (shows “about KES 1 per
message”), both. Send now only; scheduling is Pro.

**Copy:** “Send a reminder” / “Tuma kumbusho”; “Edit before sending” /
“Hariri kabla ya kutuma”.

**Edge cases:** already paid today → block with “Already paid”; partial →
remaining amount; no phone → prompt; wrong number → edit; tenant opted out →
respect it; WhatsApp not installed → SMS fallback.

**Pro delta:** automatic schedules, escalation, delivery reports, bulk
reminders, statement attachments.

---

### S17. Expenses

**Purpose:** remember what was spent, without accounting.

**Fields:** description, amount, date, category (Repairs, Cleaning, Caretaker,
Water, Electricity, Security, Other), house (optional), paid by (owner /
caretaker), receipt photo, notes.

**Copy:** “What did you spend on?” / “Umetumia kwa nini?”; “Add receipt
photo” / “Ongeza picha ya risiti”.

**Edge cases:** no receipt; split across houses (Pro); recurring (reminder
only in Simple); caretaker records but does not see totals; edit within 24h,
otherwise owner.

**Pro delta:** approvals, budgets, recurring templates, P&L, exports.

---

### S18. Money (owner)

**Purpose:** a light ledger of payments and expenses, not accounting.

**Layout:** month switcher; totals (collected, expenses, net); tabs
**Payments · Expenses · Unmatched**; search; export (CSV) maybe hidden in
Simple? Keep “Share statement” instead.

**Copy:** “Money this month” / “Pesa mwezi huu”.

**Edge cases:** unmatched M-Pesa queue; cash handover from caretaker; refunds;
negative net.

**Pro delta:** reconciliation, owner statements, approvals, exports, P&L.

---

### S19. Payment setup (owner)

**Purpose:** let tenants pay without the owner chasing codes.

**Entry:** Settings → Payments; first-run banner “Set up payments”.

**Step 1 — Where should tenants pay?**
- M-Pesa Till (Buy Goods) — shortcode.
- M-Pesa Paybill — shortcode + account rule.
- Bank account — bank, account name, number, instructions.
- Cash only.

**Step 2 — Account reference**
- Default: unit name (A-12). If duplicates across houses, prefix house code
  (SUN-A12). Show the tenant exactly what to type.

**Step 3 — Test**
- “Send a KES 1 test” (or skip). Show success/failure plainly.

**Step 4 — STK**
- Toggle: “Let tenants pay from the app” (requires Daraja). Explain: “The
  tenant taps Pay now and enters their M-Pesa PIN.”

**Copy**
- “Where should tenants pay?” / “Wapangaji walipe wapi?”
- “We’ll test with KES 1.” / “Tutajaribu kwa KES 1.”
- “Tenants will see these details on their phone.”

**Edge cases**
- Paybill/Till not C2B-enabled: guide, don’t dead-end.
- Wrong shortcode: test fails with a specific message.
- Multiple houses with different paybills: Simple allows per-house override;
  Pro allows many accounts and splits.
- Bank → M-Pesa: no extra setup, same Till/Paybill.
- Paybill → bank account: manual confirmation/CSV in Simple; API in Pro.
- Caretaker cannot view or edit these details.
- Fees: show “M-Pesa charges may apply” before STK; never surprise the tenant.

**Pro delta:** multiple accounts, reconciliation rules, payouts, owner splits,
API keys, webhooks.

---

### S20. Team — invite caretaker

**Purpose:** separate login, limited view.

**Fields:** phone, name, houses assigned, permissions (fixed caretaker role).

**Copy:** “Invite your caretaker” / “Alika mhudumu wako”; “They can record
payments but won’t see totals.”

**Edge cases:** caretaker already has an account; multiple owners; remove
access (revokes sessions); caretaker also a tenant (separate roles, warn).

**Pro delta:** custom roles, delegations per asset, audit exports.

---

### S21. Caretaker — Today

**Purpose:** collect and report, without exposing the business.

**Layout:** “Today” with assigned houses; units to collect (name, balance);
primary **Record payment**; “Report an issue”; “Collected by you today” for
handover (no portfolio totals).

**Copy:** “Today’s collections” / “Makusanyo ya leo”; “Record what you
received” / “Andika ulichopokea”.

**Edge cases:** offline cash; owner notification per collection; handover
summary; discrepancy note; cannot edit rent or move out without owner.

**Pro delta:** routes, GPS check-in, multiple caretakers, approvals.

---

### S22. Tenant — Home

**Purpose:** “How much do I owe, and how do I pay?”

**Layout:** greeting; balance card (due / paid / balance); **Pay now**;
payment details (Till/Paybill/bank with copy buttons); receipts; agreement;
report an issue; contact caretaker.

**Copy:** “You owe KES 14,000 for December” / “Unadaiwa KES 14,000 kwa
Desemba”; “Pay now” / “Lipa sasa”.

**Edge cases:** no balance → “You are up to date”; partial; moved out →
history only; no smartphone → SMS instructions; language switch.

**Pro delta:** statements, lease documents, renewal requests, multiple units.

---

### S23. Tenant — Pay (STK)

**Flow**
1. Tap **Pay now** → amount (default balance, editable for partial) → phone
   (prefilled, masked) → “Send request”.
2. “Check your phone and enter your M-Pesa PIN.”
3. Waiting state with countdown and “Resend”.
4. Success → receipt + “Paid” status; failure → reason + alternatives
   (Till/Paybill details, “I have paid” with code).

**Copy**
- “Enter your M-Pesa PIN to pay KES 14,000 to Sunrise Apartments.”
- “Do not share your PIN with anyone.” / “Usimpe mtu yeyote PIN yako.”
- Failure: “M-Pesa did not complete. Try again, or pay via Till 123456,
  account B-03.”

**Edge cases:** insufficient funds, cancelled, timeout, wrong PIN, duplicate
tap (idempotency), phone offline, tenant phone ≠ payer phone, amount changed
after push, M-Pesa downtime. Rate-limit 3 attempts / 10 minutes. Never store
the PIN.

**Pro delta:** saved cards/bank, split payments, auto-receipt to owner,
payment plans.

---

### S24. Settings and language

**Purpose:** the few things an owner changes.

**Sections:** Profile, Language (English/Kiswahili), Payments, Team, Charges
defaults, Agreement template, Subscription, Help/WhatsApp support, Sign out.

**Copy:** “Settings” / “Mipangilio”; “Language” / “Lugha”; “Get help” /
“Pata msaada”.

**Edge cases:** language change does not translate past documents; payment
changes require owner; subscription grace period; data export (owner only).

**Pro delta:** AI settings, integrations, audit, billing details, branding.

---

## 5. Payments and reconciliation

### 5.1 Methods

| Method | Setup | Tenant action | Match |
|---|---|---|---|
| Cash | none | hand to caretaker/owner | recorded by staff; receipt |
| M-Pesa Till | shortcode | Buy Goods → Till → amount | C2B callback; account ref/phone |
| M-Pesa Paybill | shortcode + account | Paybill → account (unit) | C2B; account ref first |
| C2B | same as above | any M-Pesa | callback |
| Bank app → Till/Paybill | none extra | bank sends to M-Pesa | same C2B |
| Paybill → bank account | bank details | bank transfer | manual/CSV (Simple) |
| STK | Daraja | “Pay now” → PIN | callback + receipt |

### 5.2 Matching rules (in order)

1. Exact account reference (unit code / tenant code).
2. Phone number matches the tenant and amount matches balance.
3. Amount matches one unique unpaid month.
4. Otherwise → **Unmatched** queue; owner sees suggestions; one-tap allocate.
5. Never auto-delete or auto-refund; reversals create a credit note.

### 5.3 Failure and edge states

- Timeout → “We did not get confirmation. Check M-Pesa, then tap ‘I have
  paid’ with the code.”
- Duplicate code → link to existing; do not double-count.
- Partial → mark partial; balance remains.
- Overpay → credit; next month applies automatically (show it).
- Reversal → owner-only; audit.
- Fees → show “M-Pesa charges may apply”; decide absorb/pass per org.

---

## 6. Agreements and language

- UI language is per user; document language is per document.
- Template options: English, Kiswahili, Both (side by side or two pages).
- Upload existing landlord-written agreements; do not force a template.
- Sign on screen or send an SMS link; print for paper.
- Read-aloud (TTS) in the chosen language is an accessibility pilot.
- Legal disclaimer; the landlord remains responsible.
- Kiswahili copy must be reviewed by a native speaker before ship.

---

## 7. Land parcels and short stays — tiering opinion

| Asset | Simple | Pro / add-on |
|---|---|---|
| **Land parcel** | name, area, size, use, rent, tenant, payments | subdivisions, plot numbers, GIS, documents, long leases, agent commission |
| **Short stay / BNB** | mark a unit “Short stay”, manual bookings, nightly rate, guest name/phone, check-in/out, payment | calendar, availability, OTA sync, dynamic pricing, guest messaging, cleaning turnover, tourism levy |

**Opinion:** do not gate the *asset*; gate the *operations*. A landlord with one
land parcel or one BNB should not be pushed into Pro. Basic land belongs in
Simple; full BNB operations are a paid add-on available in both modes.

---

## 8. AI and voice

- No “AI assistant” destination in Simple.
- Highest value, lowest risk: parse an M-Pesa SMS to prefill a payment.
- Then: smart defaults, duplicate/occupancy checks, reminder drafts.
- Voice: opt-in pilot on Record payment and Add tenant notes; English and
  Kiswahili; always show a confirmation with the number and name; never save
  money silently; works online only at first.
- Measure word error rate, task time and money errors with 10 real users;
  stop if money errors exceed 5%.
- Privacy: audio not retained; transcripts deleted after confirmation.

---

## 9. Offline and low-end devices

- Cash payments, expenses and notes queue locally; show “Pending sync”.
- Receipt numbers generated offline with a device prefix; server reconciles.
- Photos compress to ~200KB before upload; retry in the background.
- Server-side PDFs; no heavy charts; no video.
- Cache the Home screen and unit list for the last month.
- Never block a record on connectivity.

---

## 10. Copy glossary (EN / SW)

| English | Kiswahili |
|---|---|
| House | Nyumba |
| Unit / room | Chumba |
| Tenant | Mpangaji |
| Landlord | Mwenye nyumba |
| Caretaker | Mhudumu |
| Rent | Kodi |
| Deposit | Depositi / amanati |
| Balance | Salio |
| Paid | Amelipa |
| Not paid | Hajalipa |
| Partial | Amelipa kiasi |
| Vacant | Tupu |
| Due date | Tarehe ya malipo |
| Receipt | Risiti |
| Reminder | Kumbusho |
| Move out | Kuhama |
| Agreement | Mkataba |
| Water | Maji |
| Garbage | Taka |
| Security | Ulinzi |
| Electricity | Umeme |

Avoid: lease, occupant, ledger, allocation, suspense, reconciliation, accrual,
invoice, statement (unless explained).

---

## 11. Edge-case catalogue (must be designed, not discovered)

- Owner has 1 unit vs 200; one house vs several.
- Mixed types in one building; rent differs by type.
- Unit vacant / occupied / short stay / land.
- Tenant has no smartphone; shared phone; phone changes.
- Two tenants with the same name; one phone on two tenancies.
- Partial, overpayment, prepayment, duplicate M-Pesa code, reversal.
- Cash recorded by caretaker; owner disputes; handover discrepancy.
- Move-out with unpaid rent > deposit; refund pending; re-let before refund.
- Mid-month move-in/out; proration choice.
- Meter reading lower than previous; meter skipped; shared meter.
- Charge already exists; vacant unit charge; tenant pays utility directly.
- Payment setup wrong shortcode; C2B not enabled; STK timeout; offline.
- Agreement upload unreadable; language mismatch; tenant cannot sign.
- Language switch mid-tenancy; document in the other language.
- Offline record then duplicate online; sync conflict.
- Owner deletes a caretaker; caretaker has pending cash.
- SMS cost/opt-out; WhatsApp not installed.

---

## 12. Success metrics

- Time to first recorded payment (target < 5 minutes from signup).
- % of units with a payment recorded by day 10.
- Reminder → payment within 48 hours.
- STK success rate (target > 70%); unmatched rate (< 5%).
- Caretaker handover discrepancies per month.
- Weekly active owners; month-2 retention.
- Support contacts per 100 owners.

---

## 13. Build sequence

**MVP (Simple, one month):** phone OTP, houses, units, tenants, cash + manual
M-Pesa record, receipts, Home grid, fixed charges, move-out, reminders,
EN/SW, offline cash.

**Phase 2:** payment setup, C2B matching, STK + tenant portal, caretaker
logins, expenses, agreement upload/template, land basic.

**Phase 3:** short-stay lite, voice pilot, statements, bulk meter readings,
SMS bundles, read-aloud.

**Pro (separate track):** leases, renewals, reports, roles, imports,
inspections, AI drafting, owner statements, BNB full.

---

## 14. Open decisions

1. Caretaker sees “collected by me today” or no money at all? (Spec assumes
   own-today only, for handover.)
2. Who pays M-Pesa/STK charges — owner absorbs, or show and pass to tenant?
3. BNB: lite in Simple, or add-on only? (Spec assumes lite in Simple.)
4. Land documents in Simple or Pro only? (Spec: Pro.)
5. SMS bundles: owner pays per message, or prepaid pack?
6. Who signs the agreement first — landlord or tenant?
7. Is the tenant portal optional or the default? (Spec: optional; SMS works
   without it.)
8. Do we support feature phones via USSD/SMS at launch, or smartphones only?
