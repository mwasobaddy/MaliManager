# UI Renovation Catalog

Page inventory for the MaliManager UI renovation. Groups every page by
audience and gate, maps each mock to its real page file, and tracks progress.

Companion documents:

- `README.md` — the implementer's guide (read first)
- `simple-mode-product-review.md` — persona, Simple flow review, Simple vs Pro
  table, AI stance, and the non-negotiable mode boundaries
- `simple-mode-spec.md` — screen-by-screen Simple flow: fields, copy, edge
  cases and the exact Pro delta
- `simple-mode-implementation-plan.md` — current-code gap analysis, approach
  options, phases and the first PR
- `_shared/mock.css` / `mock.js` — the mock kit
- `_shared/components.html` — component anatomy
- `../reimagined/NN-*.md` — feature-level proposals the mocks visualise
- `ui-design-system2.md` (repo root) — canonical visual language

---

## 1. Roles & permissions (the gates)

### Platform roles (spatie, central domain — `app/Enums/PlatformRole.php`)

| Role | Sees |
|---|---|
| `admin` | Everything central: dashboard platform tabs, users, organizations, plans, subscription payments, platform expenses, roles, property types, audit, trash, assistant |
| `organization-owner` | Central dashboard + their organization(s) as owner (all sub-permissions) |
| `searcher` | Central dashboard, searcher portal (rentals, maintenance, assistant) |
| `occupant` | Central dashboard, searcher portal |

Central modules are additionally gated by `can:*` permission checks
(`user.manage`, `organization.manage`, `plan.manage`, `subscription.manage`,
`platform-expense.manage`, `manage roles`, `property-type.manage`,
`view audit`, `viewAnyAudit`, …).

### Organization sub-roles (per org — `sub_roles` table, bundles in `DefaultSubRoles.php`)

| Sub-role | Bundle | Page reach |
|---|---|---|
| **Landlord** (owner) | All `SubPermissionKey` cases | Everything, plus owner-only surfaces (billing, AI settings, security policy) |
| **Caretaker** | Property manage (picker) · occupants (m/c/e) · units (m/e) · land parcels (m/c/e) · leases (m/e) · maintenance (m/c/e) · staff (m/c/e) · payment.record · expense.record · ai.use | Daily operations + record money + team |
| **Agent** | Property manage/edit · units (m/e) · occupants manage · land parcels manage · leases manage · ai.use | Listing and viewing; **no financial operations** |
| **Auditor** | audit.view · billing.view | Read-only: audit, reports, billing |

### Mode — the Simple/Pro lens (org-level, NOT a role)

`organizations.settings.mode` = `simple` | `pro`, chosen at `become-landlord`,
switchable by owners (Security policy), shared via `HandleInertiaRequests`.
Mode trims navigation and density only — **routes are never gated by mode**;
sub-roles still gate which modules a user reaches inside either mode.
See `shell/ui.html` and `app-sidebar.tsx` (`SIMPLE_TITLES`).

---

## 2. Tenant org app — page × sub-role matrix

S = Simple mode applies · P = Pro mode applies · ✅ full · ◐ partial · — none

| Mock | Real page file | Landlord | Caretaker | Agent | Auditor | Mode |
|---|---|---|---|---|---|---|
| `org/overview` | `organisation/dashboard.tsx` | ✅ | ✅ | ✅ | ✅ | S/P |
| `org/properties-index` | `organisation/properties/index.tsx` | ✅ | ✅ (picker) | ✅ | — | S/P |
| `org/properties-create` | `organisation/properties/create.tsx` (now a sheet on the index) | ✅ (owner) | — | — | — | S/P |
| `org/property-dashboard` | `organisation/properties/dashboard.tsx` | ✅ | ✅ | ✅ | — | S/P |
| `org/units` | `organisation/unit/index.tsx` | ✅ | ✅ | ✅ | — | S/P |
| `org/utilities` | `organisation/utilities/index.tsx` | ✅ | ✅ | — | — | S/P |
| `org/land-parcels` | `organisation/land-parcels/{index,create,edit,show}.tsx` | ✅ | ✅ (no delete) | ✅ view | — | S/P |
| `org/occupants` | `organisation/occupants/{index,agreement}.tsx` | ✅ | ✅ | ✅ | — | S/P |
| `org/leases` | `organisation/leases/index.tsx` | ✅ | ✅ | ✅ | — | S/P |
| `org/payments` | `organisation/payments/{index,form,receipt}.tsx` | ✅ | ◐ record | — | — | S/P |
| `org/deposit-refunds` | `organisation/deposit-refunds/index.tsx` | ✅ | ◐ request-side | — | — | S/P |
| `org/expenses` | `organisation/expenses/{index,form}.tsx` | ✅ | ◐ record | — | — | S/P |
| `org/maintenance` | `organisation/maintenance/{index,notes}.tsx` | ✅ | ✅ | — | — | S/P |
| `org/inspections` | `organisation/inspections/{index,create,show}.tsx` | ✅ | ✅ | — | — | S/P |
| `org/reports` | `organisation/reports/{index,print}.tsx` | ✅ | — | — | ✅ | S/P |
| `org/agreement-templates` | `organisation/agreement-templates/{index,form}.tsx` | ✅ | — | — | — | S/P |
| `org/assistant` | `organisation/assistant/{index,history,conversation}.tsx` | ✅ | ✅ | ✅ | ✅ | S/P |
| `org/drafting` | `organisation/drafting.tsx` | ✅ | — | — | — | S/P |
| `org/ai-settings` | `organisation/ai-settings/index.tsx` | ✅ (owner) | — | — | — | P-lean |
| `org/notifications` | `organisation/notifications/index.tsx` | ✅ | ✅ | ✅ | ✅ | S/P |
| `org/audit` | `organisation/audit/{index,show}.tsx` | ✅ | — | — | ✅ | P-lean |
| `org/roles` | `organisation/roles/index.tsx` | ✅ | — | — | — | P-lean |
| `org/staff` | `organisation/staff/index.tsx` | ✅ | ✅ | — | — | S/P |
| `org/billing` | `organisation/billing/show.tsx` | ✅ (owner) | — | — | ✅ | S/P |
| `org/trash` | `organisation/trash/index.tsx` | per-module | ◐ | ◐ | — | P-lean |

`P-lean` = page ships the mode toggle, but Simple and Pro render identically
(single admin-grade layout); the mock notes this explicitly.

---

## 3. Single-mode areas (the toggle shows "no difference")

| Mock | Real page file(s) | Route(s) | Gate | Phase |
|---|---|---|---|---|
| `searcher/rentals` | `searcher/rentals.tsx` | `searcher.rentals` | auth | 3 |
| `searcher/maintenance` | `searcher/maintenance.tsx` | `searcher.maintenance.*` | auth (active lease) | 3 |
| `searcher/assistant` | `searcher/assistant/*` | `searcher.assistant.*` | auth + `aiUse` | 3 |
| `settings/profile` | `settings/profile.tsx`, `settings/security.tsx` | `profile.edit`, `security.edit` | auth | 3 |
| `settings/preferences` | `settings/appearance.tsx`, `notifications.tsx`, `personal-ai.tsx` | `appearance.edit`, `settings.notifications.edit`, `settings.personal-ai.edit` | auth + verified | 3 |
| `central/dashboard` | `platform/dashboard.tsx` + `dashboard.tsx` | `dashboard`, `platform.dashboard` | auth + `admin`/metrics | 4 |
| `central/users` | `platform/users/index.tsx` | `platform.users.*` | `user.manage` etc. | 4 |
| `central/organizations` | `platform/organizations/index.tsx` | `platform.organizations.*` | `organization.manage` | 4 |
| `central/plans` | `platform/plans/index.tsx` | `platform.plans.*` | `plan.manage` | 4 |
| `central/subscription-payments` | `platform/subscription-payments/index.tsx` | `platform.subscription-payments.*` | `subscription.manage` | 4 |
| `central/expenses` | `platform/expenses/index.tsx` | `platform.expenses.*` | `platform-expense.manage` | 4 |
| `central/roles` | `platform/roles/index.tsx` | `platform.roles.*` | `manage roles` | 4 |
| `central/property-types` | `platform/property-types/index.tsx` | `platform.property-types.*` | `property-type.manage` | 4 |
| `central/audit` | `platform/audit/index.tsx` | `platform.audit.*` | `view audit` | 4 |
| `central/trash` | `platform/trash/index.tsx` | `platform.trash.*` | per-module delete gates | 4 |
| `central/assistant` | `platform/assistant/*` | `platform.assistant.*` | `admin` + `aiUse` | 4 |
| `auth/login` | `auth/login.tsx`, `auth/otp.tsx`, `auth/two-factor-challenge.tsx` | `login`, Fortify OTP/2FA | guest | 4 |
| `auth/password` | `auth/forgot-password.tsx`, `reset-password.tsx`, `confirm-password.tsx` | Fortify password flow | guest | 4 |
| `auth/onboarding` | `auth/onboarding.tsx`, `verify-email.tsx`, `suspended.tsx` | `onboarding`, `suspended` | guest | 4 |
| `setup/wizard` | `setup/first-asset.tsx`, `property.tsx`, `parcel.tsx`, `team.tsx`, `review.tsx` | `tenant.setup.*`, `onboarding.first-asset` | owner, org.active | 4 |
| `setup/plan` | `setup/plan.tsx` | `onboarding.plan` | owner | 4 |
| `public/welcome` | `welcome.tsx` | `home` | guest | 4 |
| `public/guest-home` | `guest/home.tsx` | `guest.home` | auth | 4 |
| `public/guest-listing` | `guest/listing.tsx` | `guest.listings.show` | auth | 4 |
| `setup/become-landlord` | `setup/become-landlord.tsx` | `guest.become-landlord.*` | auth | 4 |
| `public/errors` | `errors/{403,404,429,500}.tsx` (+ `ErrorPage.tsx`) | error pages | any | 4 |

---

## 4. Mock manifest — status board

One mock per row; near-duplicates are consolidated (variant notes live inside
each mock). Update the checkbox when a mock lands and is reviewed.

> **Automated review (last pass):** all 52 HTML pages pass at 1440 light + dark
> and 390 mobile — no horizontal scroll, no table clipping, no topbar overflow,
> no duplicate shell injection. Screens and probes: sheet at 90vh on phones and
> tablets (bottom drawer ≤1023px), sheet body scrolls with a pinned footer,
> search/filter row, breadcrumbs on every shell page (root-prefixed), bulk bars
> above the table, `page-action` collapse, phone pill radii, reports KPI cards +
> scrollable tabs + period sheet, and create/view sheets for properties,
> payments, expenses, inspections, maintenance, audit, units, occupants,
> leases, staff, roles and the central tables. User sign-off gates below stay
> unchecked on purpose — they are for you, not the build.

### Phase 0 — Foundation ✅
- [x] `_shared/mock.css`, `_shared/mock.js`, `_shared/components.html`
- [x] `shell/ui.html`
- [x] Review gate 1 passed (user sign-off on tokens + shell)

### Phase 1 — Org daily drivers ✅
- [x] `org/overview`
- [x] `org/properties-index`
- [x] `org/properties-create`
- [x] `org/property-dashboard`
- [x] `org/units`
- [x] `org/occupants`
- [x] `org/leases`
- [x] `org/payments`
- [x] `org/expenses`
- [x] `org/maintenance`
- [x] `org/utilities`
- [ ] Review gate 2 passed (user sign-off on the 11 daily-driver mocks)

### Phase 2 — Money & governance ✅
- [x] `org/deposit-refunds`
- [x] `org/inspections`
- [x] `org/reports`
- [x] `org/audit`
- [x] `org/trash`
- [x] `org/roles`
- [x] `org/staff`
- [x] `org/billing`
- [ ] Review gate 3 passed (user sign-off on the 8 governance mocks)

### Phase 3 — AI & self-service ✅
- [x] `org/assistant`
- [x] `org/drafting`
- [x] `org/ai-settings`
- [x] `org/notifications`
- [x] `settings/profile`
- [x] `settings/preferences`
- [x] `searcher/rentals`
- [x] `searcher/maintenance`
- [x] `searcher/assistant`
- [ ] Review gate 4 passed (user sign-off on the 9 AI/self-service mocks)

### Phase 4 — Platform & front doors ✅
- [x] `central/dashboard`
- [x] `central/users`
- [x] `central/organizations`
- [x] `central/plans`
- [x] `central/subscription-payments`
- [x] `central/expenses`
- [x] `central/roles`
- [x] `central/property-types`
- [x] `central/audit`
- [x] `central/trash`
- [x] `central/assistant`
- [x] `auth/login`
- [x] `auth/password`
- [x] `auth/onboarding`
- [x] `setup/wizard`
- [x] `setup/plan`
- [x] `setup/become-landlord`
- [x] `public/welcome`
- [x] `public/guest-home`
- [x] `public/guest-listing`
- [x] `public/errors`
- [ ] Review gate 5 passed (user sign-off on the 21 platform/front-door mocks)

---

## 5. Cross-cutting constraints every mock must honour

1. **Token-only colours** — hexes come from `ui-design-system2.md` via
   `_shared/mock.css`; no new hexes.
2. **Terracotta = do/selected · teal = go/look/be told** (§5 accent playbook).
3. **Money discipline** — `decimal(14,2)` strings, `tabular-nums`,
   right-aligned, muted `KES` prefix (see `.ai/rules/money.md`).
4. **Overlay discipline** — create/edit/view = right-side sheet driven by URL
   query (`useOverlayParam`); delete = the only modal, gated by a
   `Destroy*Request` with `current_password`. Never stack two overlays.
5. **Table anatomy** — `.ai/rules/table-ui.md` + `table-ui.md`:
   header bg-base uppercase, entity links teal, hover bg-base, selected tint
   + 3px bar, bulk bar espresso, mobile stacked cards with `data-label`.
6. **Status taxonomy** — §7.2 of the design system: quiet badges for normal
   states, soft badges for exceptions, icon + text always.
7. **States** — every list/dashboard mock shows loading (skeleton), empty,
   error, and filtered-empty states.
8. **A11y** — AA in light + dark, focus ring 2px, touch targets ≥44px,
   `prefers-reduced-motion`, `aria-current`/`aria-sort` where the real page
   needs them.
