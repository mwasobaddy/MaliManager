# Simple mode — product review and intent

**Status:** draft for review · December 2026
**Scope:** the Simple workspace (landlords and caretakers) vs Pro (agencies and
organisations). This is product intent, not an implementation spec; the mock
kit in this folder is the visual reference.

**Build spec:** [`simple-mode-spec.md`](simple-mode-spec.md) turns this review
into screens, fields, copy, edge cases and the Pro delta.
**Implementation:** [`simple-mode-implementation-plan.md`](simple-mode-implementation-plan.md)
maps the current code to the spec and sequences the build.

---

## 1. The persona

A small landlord or an on-site caretaker in Kenya. Typically:

- 1–30 units: a compound of bedsitters, a plot with several blocks, or one
  apartment building.
- 45–65 years old, low familiarity with business software, often more
  comfortable in Swahili than English.
- Uses a mid-range Android phone, WhatsApp and M-Pesa daily; may not use email.
- Thinks in questions, not modules: **“Who has paid? Who owes? Which house is
  empty? What did I spend on the repair? When did this tenant leave?”**
- May share the phone or the login with a caretaker who collects cash.
- Fears losing data, charging the wrong tenant, or being embarrassed in front
  of a tenant by a system they do not understand.

Simple is not “Pro with fewer menus.” It is a different job.

---

## 2. Verdict on the proposed flow

The lifecycle is right:

> property → units → tenants → money → move-out → agreement

But the **order and the objects** are built for someone who thinks in modules.

1. **Six setup steps before the first useful moment.** The first win is not
   “I created a utility billing product.” It is “I recorded that B-3 paid
   14,000” or “I can see who has not paid.” The flow delays that win behind
   property, billing, unit, attachment, tenant and agreement. Most users will
   abandon before step 4.
2. **“Utility billing” and “agreement” are treated as modules.** For this
   persona they are attributes of a unit or a tenant, not destinations. The
   phrase *“create a unit and maybe attach utility billing per unit or even
   create another one”* is the tell: if the designer is unsure whether to
   attach or create another, the user has no chance.

Simple should expose: **collect rent, know who owes, know what is empty,
record a repair, move someone out.** Everything else is optional.

---

## 3. Step-by-step review

| Step | What it feels like | Problem | Recommendation |
|---|---|---|---|
| **1. Create property** | “I have one building. Why city, branch, type, map link?” | Modelled like a portfolio asset, not “my house.” Branch/type/photos are agency concepts. | Ask **name + area** only. Allow “just start with units.” Everything else later. |
| **2. Create utility billing** | “Billing? I want to add water 500 and garbage 200.” | A separate catalog created *before* units. Electricity is often paid directly by the tenant, which the model does not express simply. | Rename to **Monthly charges**. Define them on the property with defaults; units inherit. Per charge: amount, **fixed or metered**, **tenant pays directly?** |
| **3. Unit + attach billing (or another one)** | “Attach? Another one? Which one?” | Two abstractions and a many-to-many decision at the worst moment. | Merge into **Add units**: rows of unit name + rent, plus a charges section with **Apply to all units** and **Customise this unit**. No “attach.” |
| **4. Add tenant** | “This is the important part.” | It arrives fourth, after abstract setup. Tenant and lease are separate objects but one event in their head. | **Add tenant to a unit** in one form: name, phone, rent, deposit, move-in date, due day. Create the tenancy silently. Offer “Add another.” |
| **5. Move out** | “They left. Final water reading, keys, deposit.” | Listed before the agreement, which is backwards. Risky moment handled by a button. | Guided 3 steps: **final date + reading → deposit deductions/balance → mark vacant.** Keep history. Then add the next tenant. |
| **6. Upload/create agreement** | “I have paper in a drawer, or a WhatsApp PDF.” | Treated as a flow step when it is an optional attachment at move-in. Creating a legal document is intimidating. | Optional at tenant creation: **Take photo / Upload / Use a template.** One-page bilingual template, share as PDF/WhatsApp. No e-signature in Simple. |

### Missing from the flow — and more important than the agreement

- **Record a payment in under 10 seconds** (cash or M-Pesa), with a shareable
  receipt.
- **“Who has paid / who owes” for this month** — ideally a grid of units, not
  a filtered table.
- **Add a charge to one or many units** (“water 500 for all 12 units”, or
  per-unit readings).
- **A polite WhatsApp reminder**, prefilled and editable.
- **A simple expense record** (repair, caretaker salary) — not approvals and
  budgets.
- **Deposit held / refunded** at move-out.

---

## 4. Simple vs Pro

| Job to be done | Simple | Pro |
|---|---|---|
| **Home** | This month: paid, partial, not paid, vacant. One tap to record. | KPIs, trends, arrears ageing, branch filter, collection rate |
| **Properties** | Name + area; list of houses | Branches, property types, portfolio analytics, P&L |
| **Units** | Status, rent, monthly charges, optional photos | Unit types, amenities, bulk import, inspections |
| **Tenants** | Name, phone, unit, rent, deposit, balance, move out | Lease lifecycle, renewals, escalations, amendments, co-tenants, guarantors |
| **Charges** | Water/garbage/security, fixed or metered, apply to one/many | Utility catalog, meter routes, bulk readings, allocations, service charges |
| **Payments** | Cash/M-Pesa record, receipt, reminder | Reconciliation, suspense, auto-match, allocations, owner statements |
| **Expenses** | Simple record + receipt photo | Approvals, budgets, recurring templates, P&L |
| **Agreements** | Photo/upload + one-page template | Clause library, e-signature, renewals, per-property templates |
| **Move-out** | Date, final reading, deposit deduction, vacant | Inspection report, damage assessment, refund workflow, notices |
| **Reports** | Maybe a “this month” summary only | Eight datasets, board packs, CSV |
| **Staff** | Optional caretaker with limited access | Roles, delegations, audit log |
| **Multi-property** | Simple list | Consolidated, branches, owner splits |
| **Notifications** | WhatsApp/SMS reminder button | In-app, digests, board packs |
| **Import/export** | “Paste a list” of units/tenants | CSV import/export |
| **Audit/trash** | Hidden under settings | Full audit log, restore |
| **AI** | **Not in navigation** (optional mic/parse helpers) | Assistant, drafting, summaries, inspections |

---

## 5. What they need and do not need

**Need**

- Rent roll: who paid, who owes, who is partial.
- Vacant units.
- Record payment quickly; share a receipt.
- A WhatsApp reminder they can edit.
- Monthly charges on one or many units.
- Deposit held, deposit refunded.
- Move-out with final reading and deductions.
- Tenant phone and next of kin.
- A printable/shareable agreement.
- Swahili, large buttons, offline tolerance.

**Do not need**

- Leases as a top-level page.
- Inspections.
- Reports, board packs, P&L, arrears ageing buckets.
- Roles and permissions.
- Audit log.
- Branches.
- CSV import/export.
- AI settings, chat assistants.
- A dashboard of charts.
- E-signature.
- Accounting integrations.

---

## 6. Do they need AI?

Honest answer: **not as a feature, and not as a chat assistant in the sidebar.**
This persona will not pay for “AI,” will not trust a chatbot with money, and may
not read English well enough to enjoy a conversation with one.

Narrow, invisible uses that are genuinely valuable, ranked by risk:

1. **Parse an M-Pesa SMS to prefill a payment** (payer, amount, code, date).
   Highest value, lowest risk; preferably rules-based rather than an LLM.
2. **Smart defaults and guardrails** — suggest rent/charges from the unit, warn
   “B-3 already paid this month,” prevent a duplicate tenant in an occupied
   unit. Removes thinking without asking for trust.
3. **Draft a reminder in polite Swahili/English**, editable before sending.
   Templates cover most of this.
4. **Voice entry** (“B-3 amelipa elfu kumi na nne”) — potentially transformative
   for low literacy, but accents, connectivity and trust make it a pilot. A
   misheard 14,000 vs 40,000 loses the user permanently.
5. **Photo-to-text** for agreements or meter readings — assistive only, always
   confirmed.

Do **not** build for Simple: a chat assistant, AI reports, AI inspections,
predictive default scoring, or automatic reminders without review. Any AI that
touches money must be confirm-first, undoable, and silent when offline.

Frame it as **“less typing”** and **“don’t let me make a mistake,”** not as
“AI.” Put a mic or “paste M-Pesa message” affordance where the work happens;
never a destination called “AI assistant.”

---

## 7. Product cautions

- **“Simple” can sound condescending.** Consider **“Everyday”** and **“Full”**,
  or **“Landlord”** and **“Agency.”** The label is the first thing an older
  user sees.
- **Mode must be a lens, not a cage.** If a Simple user needs to inspect a
  deposit deduction or print an agreement, do not tell them “that’s Pro.” Let
  them do it in context (“Show details”) without switching the whole
  workspace.
- **One data model.** Mode changes navigation, density and optional fields —
  never the truth of a record.

---

## 8. The Simple flow to ship

1. **Add house** — name + area. “How many units?” optional.
2. **Add units** — quick rows; optional monthly charges with defaults and
   “apply to all.”
3. **Add tenant** — name, phone, unit, rent, deposit, due day; optional
   agreement photo or template.
4. **Home** — a grid of units: **Paid / Partial / Not paid / Vacant.** Tap a
   unit → record payment → share receipt.
5. **Charges** — “Water 500 → all units” or per-unit readings; add to this
   month.
6. **Move out** — final reading, deposit deduction, balance, vacant.
7. **Remind** — WhatsApp button with an editable message.

Four tabs on a phone: **Home · Units · Tenants · Money** (settings behind the
avatar). Agreement and charges live *inside* the unit/tenant, not as top-level
modules.

---

## 9. Non-negotiable boundaries when implementing mode inside overlays

These are the rules to carry into the real app. They apply to every create,
edit and view overlay.

### 9.1 Money and identity fields stay in both modes

Hiding `currency` is only safe if the org is single-currency; if multi-currency
is enabled, it must be promoted to both. Same for amount, payer, unit and date.
**Hide optional precision, not truth.**

### 9.2 Edit is not Create

Edit sheets should hide immutable facts (property, unit, occupancy) rather than
showing them disabled. Simple and Pro edit the same editable set — otherwise a
user who switches mode cannot fix their own record.

### 9.3 View is the same truth

Pro may add technical metadata (IDs, IP, timestamps) but Simple must not see a
different story. If Simple cannot see something important, link to the property
dashboard rather than silently dropping it.

### 9.4 Mode inside overlays — what is allowed to differ

| Overlay | Stays in Simple | Pro only |
|---|---|---|
| Add property | name, city, branch, address, units name + rent | location link, property type, photos, unit type/billing |
| Record payment | payer, amount, method, date, status, currency | reference, rent period, notes |
| Record expense | asset, category, amount, date, currency | unit, notes, receipt |
| New inspection | title, unit, date, photos | AI-hint notes |
| Add unit | property, name, rent, frequency | type, utility charges, photos |
| View unit | status, rent, deposit, photos | internal reference |
| Audit entry | actor, action, resource, description | IP, user agent |

Rules:

- If a Pro-only field becomes required by a plan or org setting (e.g.
  multi-currency), promote it to both — conditional on data, not mode.
- Every hidden field needs a Pro affordance nearby (“More details”, the
  property dashboard) so Simple users are never stuck.
- Test the Simple path end to end: a Simple user must complete the task without
  switching modes.

---

## 10. Open questions

1. **Who holds the phone** — owner or caretaker? One shared login, or separate
   logins where the caretaker records collections but does not see totals?
2. **How is rent paid today** — cash, personal M-Pesa, Till/Paybill? Should
   tenants pay through the app, or is it only the landlord’s record?
3. **Portfolio shape** — one compound or several buildings? Individual water
   meters, or shared/fixed water?
4. **Agreements** — do tenants sign a written agreement today, and who writes
   it? Would a one-page bilingual template be used?
5. **Language and device** — Swahili by default or English? What phones, and
   would they use a microphone if it saved typing?
6. **Willingness to pay** — what do they pay for today (caretaker, accountant,
   notebook, SMS), and for what would they pay monthly?
