# doc/UI — Mock Kit & Implementation Guide

Static HTML mock-ups for the MaliManager UI renovation. Every mock is a
standalone browser file (no build step, no CDN, `file://` OK) that shows how
a page should look and behave **in both modes** (Simple / Pro) and **both
themes** (light / dark).

> **Audience:** the agent implementing these designs in the real app, and
> anyone reviewing the renovation. Read this file before touching a mock or
> porting one into `resources/js/`.

---

## 1. Directory map

```
doc/UI/
├── README.md               ← this file — the implementer's contract
├── catalog.md              ← page × role × mode matrix + progress board
├── _shared/
│   ├── mock.css            ← Warm Earth v2 tokens + all component styles
│   ├── mock.js             ← icon sprite, mode/theme toggles, interactions
│   └── components.html     ← component anatomy reference (style guide)
├── shell/ui.html           ← nav shell: sidebar (3 contexts) + topbar + modes
├── org/…                   ← tenant org pages (Phase 1–3)
├── searcher/… settings/…   ← self-service surfaces (Phase 3)
├── central/…               ← platform admin (Phase 4)
├── auth/… setup/… public/… ← front doors (Phase 4)
```

Mapping from mock → real file is authoritative in `catalog.md` §2–3.

## 2. How to open and drive a mock

1. Open any `ui.html` in a browser (double-click is fine).
2. Use the **MOCK toolbar** (bottom-right, dashed border — mock chrome, not
   part of the product):
   - **Context** (shell mock only): property / organization / central sidebar.
   - **Simple / Pro**: the org-level density lens.
   - **Sun / Moon**: Warm Earth light/dark tokens (sidebar stays espresso).
   - **Notes**: page-specific implementation notes.
3. Resize the window: <1024px the sidebar becomes a drawer (burger in the
   topbar); <640px tables render as stacked cards; simple mode adds a mobile
   bottom bar.
4. Interactions are wired: tabs, sheets, dialogs, collapsibles, toasts.

> **Cache busting:** assets are linked as `_shared/mock.css?v=N` /
> `_shared/mock.js?v=N`. After editing either shared file, bump `N` across
> the pages (a bulk `perl -pi` is fine) or hard-reload, otherwise the browser
> serves the old kit and pages look unstyled or stale.

## 3. The Simple/Pro mode system

**Mode is an organization-level lens, never a lock.**

- Stored in `organizations.settings.mode` (`simple` | `pro`), chosen at
  `become-landlord`, switchable by owners via Security policy
  (`PUT tenant.security-policy.update`).
- Shared app-wide through `HandleInertiaRequests`; the sidebar reads
  `organization.mode` (`app-sidebar.tsx`).
- **Already implemented:** sidebar trim (`SIMPLE_TITLES`), owner-only
  "Show all features" switch, the "Outgrowing the simple view?" suggestion
  card (`suggest_pro_mode`).
- **Renovation scope beyond the sidebar:**
  - Simple = relaxed density: content ≤1160px, base 15px, larger KPI values,
    quick-action tiles, fewer table columns, bottom bar on mobile.
  - Pro = dense tables (36px rows), full filter rows, batch actions, exports,
    multi-column forms.
  - In mocks, mode-sensitive elements are tagged `data-col="simple"` or
    `data-col="pro"`; in the app, the equivalent is a `mode` conditional
    (shared context or a `cn()` helper), NOT duplicate pages.
- Routes are never gated by mode. Sub-roles (landlord / caretaker / agent /
  auditor) still gate which modules a user reaches in either mode.

**Product intent:** the persona, the Simple flow review and the Simple vs Pro
feature table live in [`simple-mode-product-review.md`](simple-mode-product-review.md).
The build-ready screens, fields, copy, edge cases and Pro delta live in
[`simple-mode-spec.md`](simple-mode-spec.md). Read both before changing what
Simple hides — the boundaries below are not negotiable.

**Simple workspace (landed):** `simple_v2` defaults on for Simple
organizations; set `organization.settings.simple_v2 = false` to return that
organization to the original dashboard. `/overview` now renders
`simple/home` (unit grid + month collection), and `/tenants` is the
cross-property tenant book. See `simple-mode-implementation-plan.md` §0.

**Non-negotiable boundaries (carry into the app):**

1. **Money and identity fields stay in both modes.** Hiding `currency` is only
   safe if the org is single-currency; if multi-currency is enabled it must be
   in both. Same for amount, payer, unit and date. Hide optional precision,
   not truth.
2. **Edit is not Create.** Edit sheets hide immutable facts (property, unit,
   occupancy) rather than showing them disabled. Simple and Pro edit the same
   editable set, otherwise a user who switches mode cannot fix their record.
3. **View is the same truth.** Pro may add technical metadata (IDs, IP,
   timestamps); Simple must not see a different story. If Simple cannot see
   something important, link to the property dashboard instead of dropping it.

## 4. Mock conventions (and what they mean for the port)

| Mock | Real app |
|---|---|
| `body[data-mode="simple|pro"]` | `organization.mode` from Inertia context |
| `body.dark` | the existing `.dark` theme class |
| `data-shell-context` + `data-active-nav` on `<body>` | `AppSidebar` context branch + active item (shell is injected by mock.js) |
| `data-col="simple" / "pro"` | mode-conditional rendering in the component |
| `data-simple="0|1"` on sidebar items | `SIMPLE_TITLES` filter in `app-sidebar.tsx` |
| Sheet (`[data-sheet-open]`) | `ResponsiveOverlay` driven by `useOverlayParam()` |
| Dialog (`[data-dialog-open]`) | `ConfirmDeleteOverlay` + `Destroy*Request` with `current_password` |
| Table `data-stack` + `data-label` cells | the repo's stacked-cards mobile table pattern (`table-ui.md`) |
| `_shared/mock.css` classes (`.btn`, `.badge`, `.card`, …) | shadcn/ui components themed by `resources/css/app.css` tokens |

**Token discipline:** every hex in the kit comes from
`ui-design-system2.md` (repo root). Do not invent colours — reference a token
or extend a scale. Terracotta = do/selected, teal = go/look/be told, semantic
= status only (§5 accent playbook). Verify every text/background pair in
**both** themes.

### 4.1 Filter contract — one rule per control type

| Control | Where it lives | Why |
|---|---|---|
| Search | Always in the table toolbar, full remaining width | Primary way to find a row; never hidden in a sheet |
| 2+ filter dimensions | **Filter sheet** (`filter-btn` → `ResponsiveOverlay`), never inline selects | Keeps the toolbar to one row; scales to category + status + branch + dates |
| Exactly 1 primary dimension | Inline select is allowed (deposit-refunds status, properties branch) | A sheet for one field is friction |
| Dashboard period (year/month) | One compact period control in the page header | It changes the meaning of every KPI — it is scope, not a filter |
| Report dataset | Tabs, not a filter | Choosing the dataset is navigation |

Applied filters must stay **visible after the sheet closes**: render a chips
row above the table with a count badge on the filter button (`Filters · 2`),
and keep state in the URL query (`?status=pending&method=mpesa`) so refresh,
back and shared links behave. Filter sheets apply explicitly (Apply button),
never debounced-as-you-type — audit pages in particular.

### 4.2 Import / export contract — permission, never mode

Import/export are **not** Pro features. They are gated by dedicated
permissions and must render the same in Simple and Pro:

- Tenant: `unit.manage` → units index/export, utilities export; `unit.create`
  + `unit.edit` → units import; `occupant.create` → occupants import;
  `lease.manage` → leases export; `audit.view` → audit export.
- Platform: one `*.import` / `*.export` ability per table (`user.export`,
  `organization.import`, `subscription.export`, `platform-expense.export`, …),
  plus `exportAudit` which is split from viewing.

Only these tables have the actions in the backend today; a mock must not
invent one elsewhere: **units, utilities, leases, occupants (import only),
audit, reports (CSV/print)**, and the seven platform CRUD tables. Place import
then export as icon buttons in the toolbar's right cluster; CSV export opens
`CsvExportSheet` (row scope + columns) except audit, which exports directly.

### 4.3 Create, edit and view are sheets — not pages

Every list/entity surface uses the same three-overlay contract:

| Action | Trigger | Overlay |
|---|---|---|
| Create | Page action (`+ Add …`) or empty-state CTA | Right sheet (bottom drawer ≤1023px) |
| View | Eye row action, card **View** button, or clicking the entity name | Read-only sheet; footer carries Edit / Print / Delete |
| Edit | Pencil row action or the view sheet's Edit button | Same fields as create, prefilled |

Rules:

- The route still exists (`/payments/create`, `/payments/{id}`) so links and
  bookmarks keep working, but it **opens the sheet** (`?sheet=sheet-record`)
  instead of rendering a page. `org/properties-create` is the reference: a
  redirect stub into `org/properties-index?sheet=sheet-create`.
- Row actions order: **view (eye) → edit (pencil) → destructive**. Never
  leave a row with only Delete.
- Sheets must survive a long form: `.sheet-body` scrolls, `.sheet-foot` stays
  pinned. The mock toolbar hides itself while a sheet is open.
- **Exception — printable documents.** Receipts, agreements, report/board-pack
  print views and inspection reports stay chrome-free pages opened in a new
  tab; the sheet exposes a Print action. Printing needs a page without the
  shell, sidebar, or mock chrome.
- Destroy stays the only dialog, gated by the route permission plus a
  `Destroy*Request` with `current_password`.

### 4.4 Filter apply behaviour

Explicit **Apply** is the right default for list filters, and mandatory for
audit-like logs: filters are server-side, several fields change together, and
an as-you-type request would fire a burst of queries against an append-only
table. The rules:

- **Search** — debounce (250–300ms) and apply as the user types; it is one
  cheap indexed field and users expect instant narrowing.
- **Multi-field filter sheet** — apply explicitly. Validate first, show the
  active count, never navigate on every radio change.
- **Single inline select** — apply on change (refunds status, branch); there
  is only one value and immediate feedback is the point.
- Never mix both models for the same parameter on one page.

### 4.5 Mode inside overlays — optionality, not truth

Simple and Pro should not be two different forms. The same record is captured;
Simple hides only **optional / precision** fields, Pro reveals them. Never hide
a field that changes what the record means.

| Overlay | Stays in Simple | `data-col="pro"` only |
|---|---|---|
| Add property | name, city, branch, address, units name + rent | location link, property type, photos, unit type/billing |
| Record payment | payer, amount, method, date, status, currency | reference, rent period, notes |
| Record expense | asset, category, amount, date, currency | unit, notes, receipt |
| New inspection | title, unit, date, photos | AI-hint notes |
| Add unit | property, name, rent, frequency | type, utility charges, photos |
| View unit | status, rent, deposit, photos | internal reference |
| Audit entry | actor, action, resource, description | IP, user agent |

Rules:

- Edit sheets hide immutable facts (property, unit, occupancy) rather than
  disabling them; Simple and Pro edit the same editable set.
- View sheets show the same truth in both modes. Pro may add technical
  metadata (IP, IDs, user agent, timestamps) and internal references.
- If a Pro-only field becomes required by a plan or org setting (e.g.
  multi-currency), promote it to both modes — conditional on data, not mode.
- Every hidden field needs a Pro affordance nearby ("More details", the
  property dashboard) so Simple users are never stuck.

### 4.6 Global search

The topbar search is a **command palette**, not a page filter: ⌘K / Ctrl-K or
click opens a centered overlay with chips (All · Units · People · Payments ·
Pages), grouped results, and ↑/↓/↵/Esc keyboard handling. It searches across
entities, not just the current table — hence it lives in the shell, not in the
page toolbar. The page toolbar keeps its own search for the current dataset;
do not merge the two.

### 4.7 Filter presentation by viewport

One DOM, two presentations:

- **≤1023px** — bottom sheet at 90vh (thumb reach, no floating panel).
- **≥1024px** — popover anchored under the filter button (`sheet--pop`), 380px
  wide, transparent scrim, closes on outside click, scroll, resize or Esc.
- Only multi-field filters use this; a single dimension stays an inline select.
- The footer always offers **Cancel** and **Apply filters**, with **Clear all**
  pushed left. Filters never apply while the user is still ticking radios.

## 5. Component mapping

| Mock class | Real component(s) |
|---|---|
| `.mock-sidebar`, `.sb-*` | `app-sidebar.tsx` + `components/ui/sidebar/*`, `nav-main.tsx`, `nav-user.tsx` |
| `.mock-topbar`, `.search-trigger` | `app-header.tsx`, `global-search.tsx`, `notifications.tsx`, `topbar-user-menu.tsx` |
| `.btn-*` | `components/ui/button.tsx` variants (primary / outline / ghost / destructive / link) |
| `.badge-*` (+ `.badge--quiet`) | badge components + `table-ui.md` status chips |
| `.table*`, `.bulk-bar`, `.pager` | `data-table.tsx`, `bulk-delete-bar.tsx`, pagination |
| `.sheet` | `ResponsiveOverlay` + `overlay-footer.tsx` action row |
| `.dialog` | `ConfirmDeleteOverlay`, `confirm-dialog.tsx` |
| `.kpi`, `.spark` | `components/dashboard/*`, KPI cards with Recharts sparklines |
| `.alert`, `.empty`, `.toast`, `.skeleton` | existing alert / empty-state / toast / skeleton components |
| `.bottom-bar` | **new** — simple-mode mobile bottom nav (max 5 destinations) |

## 6. Porting workflow (definition of done for one page)

1. **Read** the mock's Notes panel, its `doc/reimagined/NN-*.md` source doc,
   and the rules whose globs match the target files (`.ai/rules/index.md`).
2. **Build** the page in the real stack against the mock — same information
   architecture, same states. `Inertia::render()` view name must match the
   page file exactly (no index fallback).
3. **Verify** every state the mock shows: loading (skeleton), empty, error,
   filtered-empty, both modes, dark mode, <1024px drawer, <640px stacked
   cards, print (receipts/agreements/reports).
4. **Accessibility** — checklist in `ui-design-system2.md` §9.2: token-only
   colours, icon + label (never colour alone), underlined links in prose,
   focus rings, ≥44px touch targets, reduced motion.
5. **Rules** — money as decimal strings (`money.md`), overlay discipline
   (`pages.md`), table anatomy (`table-ui.md`), skeletons (`skeletons.md`).
6. **Test** — assert the new `Inertia::render()` target in a Feature test;
   run `composer ci:check` before committing.
7. **Tick** the row in `catalog.md` §4 and note anything the mock and the
   real page diverged on (and why) in the mock's Notes panel.

## 7. Adding a new mock

1. Copy the skeleton from an existing Phase 1 mock (`org/units/ui.html` is a
   good template).
2. Link `../_shared/mock.css` and `../_shared/mock.js`.
3. Declare the shell on `<body>` — mock.js injects sidebar + topbar + mobile
   bottom bar and wraps your content:
   - `data-mode="simple"` (default lens; users flip via the toolbar)
   - `data-shell-context="property|organization|central"` (which sidebar)
   - `data-active-nav="units"` (active item key — see `SHELL_NAV` in mock.js)
   - `data-crumbs="Properties | Units"` (pipe-separated, last = current page)
   - `data-property="Sunrise Apartments"` (property chip, property context)
   - `data-user="WK"` / `data-username="Wanjiku Kamau"` / `data-bell="3"`
   - `data-pro-suggest="on"` (show the "Outgrowing the simple view?" card)
4. Multi-screen pages (form + receipt, notes thread) stay in one file,
   separated by `.mock-banner` strips naming the real page files.
5. Fill the `<template id="mock-notes-tpl">` with: purpose, both-mode
   differences, states, and the real files it maps to.
6. Add the row to `catalog.md` §4 and keep the mapping tables in §2–3 honest.

## 8. Phases

Status lives in `catalog.md` §4. Phase 0 (this kit) ships first and is gated
on review; every later phase is gated the same way — review the mocks in a
browser before porting them.

- **0 — Foundation**: kit + shell. **Gate 1: review tokens + shell.**
- **1 — Daily drivers**: overview, properties ×3, units, occupants, leases,
  payments, expenses, maintenance, utilities.
- **2 — Money & governance**: deposit refunds, inspections, reports, audit,
  trash, roles, staff, billing.
- **3 — AI & self-service**: assistant, drafting, ai-settings, notifications,
  settings, searcher portal.
- **4 — Platform & front doors**: central admin, auth, setup, public, errors.

## 9. Gotchas that will bite the port

- **`Inertia::render()` has no index fallback** — the view name must match
  the page file exactly; add a Feature test asserting it.
- **Overlays are URL-driven** (`useOverlayParam`), not `useState`; record URLs
  redirect to the query form; `whereNumber` guards `/create` swallowing.
- **Flash data** reads from `page.flash`, not `page.props`.
- **Heavy props** use `Inertia::optional()` + `router.reload({ only })`.
- **Simple mode never gates routes** — it only trims the sidebar and density.
- **Wayfinder** after touching routes: `php artisan wayfinder:generate
  --with-form` (the `.form` variants come from the flag, not dev-server gen).
