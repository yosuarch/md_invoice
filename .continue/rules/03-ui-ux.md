---
name: UI/UX Guidelines
alwaysApply: true
description: Staff layout, screens, components, badges and brand palette
---

# UI/UX & Layout Guidelines

## Design Philosophy
- **Consistency:** All pages share the same sidebar, top bar and footer.
- **Clarity:** Data-dense but readable. Primary actions (buttons) are prominent; destructive actions need confirmation.
- **Responsiveness:** Fully responsive with the Bootstrap 5 grid. The sidebar becomes an offcanvas menu below `lg`.
- **Audience:** Internal staff (Admin, Sales, Finance, Warehouse). Customers never use the app.
- **Single-page feel:** navigation and forms run through htmx (no full reloads), with a thin brand-gradient progress bar at the top; success messages appear as toasts (top right, auto-hide), errors stay as alerts on the page.

## Layout Architecture (CodeIgniter 4 View Layouts)

### 1. Layouts
- `layouts/app_layout.php`: the staff layout — white sidebar with the de'makmur logo, top bar (brand gradient line) with page title and profile dropdown.
- `layouts/auth_layout.php`: Shield login and related pages (set in `Config\Auth::$views['layout']`), full logo on a soft mint background.
- `layouts/common/`: shared partials — `head.php`, `scripts.php`, `footer.php`, `flash_messages.php`, `user_menu.php`, `sidebar.php`, `topbar.php`.
- Sidebar items live in `app/Config/Navigation.php`, grouped in sections (Sales, Finance, Master Data, Administration), each with a Shield `permission`. Items the user can't access are hidden.
- Bootstrap 5.3.3 and Bootstrap Icons are served locally from `public/assets/vendor/`. App styles: `public/assets/css/app.css`; app JS: `public/assets/js/app.js`.

### 2. View Structure
- Every view is a content file: `$this->extend('layouts/app_layout')`, filling `title` and `content` (optional `pageStyles` / `pageScripts`).
- Folder per module: `app/Views/<module>/index.php`, `form.php`, `show.php` (e.g. `invoices/show.php`).
- Reusable pieces in `app/Views/components/` (e.g. `stat_card.php`).

## Screens per Module
- **Lists** (customers, products, proposals, invoices, payments, delivery notes): table with search, status filter and pagination; status as badges; row click opens detail. Results update while typing / choosing a filter (live filter); the Filter button still works.
- **Quick search** in the top bar: numbers, titles, school names, NPSN across proposals, invoices, delivery notes and customers (only what the user may see); dropdown while typing, Enter opens the full result page, Esc closes.
- **Document forms** (proposal, invoice, credit note): header fields + editable item table (add product → copies title/unit/price/tax; qty, price, discount editable; **(rev)** per-line tax select and excl./incl. tax selector under the price with the converted price as hint and a red below-minimum warning) with live line and grand totals. Read-only once locked (e.g. invoice ISSUED).
- **Document detail:** printable layout (company profile header, customer, items, totals in IDR, bank account, terms), status history, and actions allowed for the current status and user permission.
- **Documents & files** card (`components/order_files`) on proposal, invoice and delivery pages: every PDF of the whole order (penawaran, SPK, invoices, kwitansi, surat jalan, BAST; view in a new tab or download) and all attachments of the order, with "Belongs to" + upload. Everyone related to the proposal sees the same card. **(rev)** On a finished order (approved, invoiced, paid, delivered or services only) a **Combined report** button (proposal page header and this card) opens a picker (documents and their attachments as checkboxes; cancelled / void / reversed unticked, Word / Excel disabled; select all / none; download option) that opens one merged PDF: cover with order summary, **(rev)** lead times per step and table of contents (start pages), then the parts and the "Riwayat pesanan" appendix (order history, ticked by default); every page numbered "Halaman N / M" bottom right, "Laporan <QUO>" top right.
- **Negotiation:** on a sent proposal, "Customer requests changes" asks for the request and opens the editor; the editor shows the request and the last revision with "Save & send revision N" / "Save, send later". The proposal page's Negotiation card lists revisions (total change as a badge: green = lower, amber = higher) with line changes (Added / Removed / Changed old → new) and unsent changes highlighted.
- **New school from a proposal:** the "New school" button next to the customer search opens a quick-add modal (name, NPSN, level, status, phone, address, contact) and selects the new school.
- **(rev) Notifications:** bell in the top bar (unread badge, latest 8, "All notifications", "Mark all as read"); `notifications` page. **Price approval** card on the proposal page (flagged lines, approve / reject with reason, history); flagged lines show a "Minimum" badge, the editor warns "needs management approval". **(rev 2026-11-24)** No ARKAS price input on lines (removed); the ARKAS reference stays in the proposal header.
- **(rev) Purchasing (Purchasing menu: Purchase orders, Vendors; internal):** vendor list / page / form; product page "Sources" card (vendor, variant, cost, lead time, **(rev)** quote date + validity badge (grey, amber ≤ 7 days, red expired), preferred; prices paid on the latest POs); PO list (filters), form (vendor, expected date, deliver to store / school, lines via product search), page (lines with received quantities, receipts, Send modal (with "save these prices as vendor costs") / **(rev)** WhatsApp button / "Vendor confirmed" modal (promised date, confirmed by, vendor reference) / Receive goods modal / Cancel with reason, PDF); list badges "Not confirmed" (amber) and "Late" (red), filters awaiting / late; vendor page scorecard (orders, on time, average delay, fill rate, price changes) and "Quotations & files"; Reports → Vendor performance (CSV); **(rev 2026-11-24)** vendor split on the new delivery note form (per line split rows: quantity, Source: own stock / vendor sources with cost, lead time, preferred, expired / other vendors, and Delivery: direct to the school / to our store; "+ Split", line total against what is left; vendor selects only with `purchases.manage`) → draft POs per vendor + delivery; delivery page card "Sources & purchase orders" (vendor / own-stock quantity per line, the POs, "not yet received at our store" warning); PO page "For delivery note" link; delivery page card "Vendor delivered directly" with "Record vendor receipt from this BAST"; proposal page "Purchasing & margin" card (sale excl. tax, cost, margin %, loss warning). PO statuses: draft grey, sent primary, partly received info, received green, cancelled dark.
- **(rev) Contracts (Sales → Contracts, 2026-11-24, simplified):** list with a party column (name + Customer / Vendor / Other party), value bar (green / amber ≥ 80 % / red, in-negotiation part in blue; "No value limit" without a value), status badges (draft grey, approved info "to sign", active green, expired amber, completed primary, terminated dark), filters (status incl. needs attention / expiring soon, party); form (party switch Customer / Vendor / Other: school typeahead, vendor select or name / representative / NPWP / address; title, scope, optional value, funding + budget / procurement references for customers, validity, exclusive switch disabled with state money + warning, signatories, clauses; after approval only notes, rep, signatories); page: details, value card (only with a value; vendor: ordered / draft POs / received), payment schedule (customers; draft: plan editor with live 100 % total; then amount per stage, guarantee, Record BAST modal, Create invoice or the reason it is blocked), agreed prices (draft: add / remove; later: in the addendum), orders (proposals or POs, splitting notice), addenda with PDFs, activities & tasks (customers), signed contract & documents (uploading the signed scan to an approved contract activates it; blue "approved" alert explains it); actions PDF, Edit, New proposal / New purchase order, Approve (disabled with a list of what is missing), Activate without scan (reason modal), Addendum (one modal: value, end date, price rows + add product, revised budget, reason), Complete, Terminate, Request deletion (draft). "Create contract" on an approved proposal and "Create supply contract" on a sent PO (details row); "Part of contract" select on new proposals (preselected when the school has one active contract) and on the PO form.
- **(rev) Deletion requests (Administration → Deletions):** "Request deletion" (outline danger, reason modal) on deletable records for app_admin, "Deletion requested" amber badge while pending; page with tabs Pending (Approve & delete / Reject with reason; own requests show "Waiting for another user" + Withdraw), Decided, Trash (Restore); dashboard card for approvers.
- **(rev) SPK addendum:** "Price change (SPK addendum)" button on an approved proposal with SPK and no invoice (reason modal), addendum PDFs in the print menu and Documents & files.
- **(rev) Help (2026-11-24):** sidebar item "Bantuan" (everyone): cards of the guides the user may read, grouped (Getting started, Sales & orders, Finance, Purchasing, Management & administration) with a live search; guide page with contents, "Go to" related pages and other guides. A round "?" button next to the page title (`page_header` `help` key) opens the page's guide in a right-side offcanvas panel (`#help-panel`, "Open as a page" link). **Tooltips** (`tip()`): status badges, the main action buttons with consequences (send / approve / issue / void / reverse / credit note / addendum / approve contract / activate without scan / request deletion / combined report / receive goods / vendor receipt from BAST), price base select, withholding card, state-money badge, contract value, task priority; dark Bootstrap tooltip after a short delay, on hover and keyboard focus (touch: tap). Guides and tips are written per role and in both languages; keep them short and task oriented.
- **Dashboard:** stat cards (open proposals, unpaid/overdue invoices, received this month), invoices due soon and **(rev)** "My follow-ups".
- **(rev) Contacts:** school page card (name → person page, role / job title, phone with WhatsApp link, email, primary / left badges; add = pick an existing person or enter a new one). Contacts list (Master Data) with each person's schools and roles; person page with schools and activities.
- **(rev) Tasks (2026-11-24):** "Tasks" menu item for everyone (below Dashboard): list with status / whose / assignee / priority filters (live), rows with High badge, school / proposal / invoice links, due date (red overdue), assignee and "assigned by", "Mark done" with outcome, edit; form (task, due date, priority, assign to = only yourself without `tasks.assign`, optional school typeahead with clear = personal task). Dashboard "My tasks" (+ New task) and, for managers, an "Overdue tasks" card.
- **(rev) Activities & follow-ups:** card on school, proposal and invoice pages (timeline: open follow-ups first, overdue in red; "Log activity" with optional next follow-up, "Plan follow-up"; "Mark done" with outcome and optional next one). Activities page (Sales menu) with filters.
- **Reports** (Finance → Reports): overview cards; **Receivables aging** (bucket cards with a coloured left border: teal not due → yellow → orange → red → dark for > 90 days; tabs per school / per invoice; taxes pending vs. cash expected) and **Withholding reconciliation** (period, tax and state filters; state badges: green reconciled, amber proof missing, red amount differs, grey not withheld, blue unexpected). **(rev) Lead time** (finished-in period, search, sales rep, school level, funding filters): per step orders, average, median, fastest, slowest (the step with the longest median marked with an hourglass), then one row per order, slowest first; durations shown in days / hours / minutes. All export CSV (opens in Excel with Indonesian settings).
- **(rev) Public verify page** (`verify`, Indonesian, no login): a large code input (`autocapitalize=characters`), result card (valid = green, cancelled = red), link "Periksa dokumen lain dengan kode" under a QR result.
- **Products:** list with picture thumbnail and variant count, **(rev 2026-11-24)** Activate / Deactivate button per row and on the product page (only active products appear in the document pickers); product page (picture, description, variants; read-only for sales); edit page with picture upload / remove, description and the variants table (name, price, picture, order, active; each row saves on its own). Product picker on document forms shows thumbnails and lists variants. Every document line has a description box under the title (special request / custom description), filled from the product.
- **(rev) Addresses:** every structured address uses the province → regency/city → district dropdowns (schools, quick-add school, vendors, company profile); document address boxes (invoice billing, delivery shipping, PO delivery) stay editable snapshots with a "Use a saved address…" picker; delivery tracking locations stay free text (courier hubs). The document place in Settings → Company is a regency / city dropdown.
- **Settings:** company profile, bank accounts, lookups, document numbering (format with live example), **(rev)** calculation (tax per line / per total, rounding, whole rupiah, unit price decimals; live worked examples; saving reloads the page so every form uses the new settings), **(rev)** backups (admin: create with optional label, list with type badge / contents / size, download, delete; restore in a modal that explains the consequences and needs the word RESTORE; warning when the last backup is older than 2 days). **Users:** create staff, assign groups, ban/unban.

## Responsive (phone · tablet · desktop) **(rev)**
The staff app is used on phones (375 px), tablets (768 px) and desktops; check new screens at those widths (headless Chromium screenshots, see CLAUDE.md).
- **Breakpoints:** sidebar = offcanvas below `lg` (992 px); lists stack below `lg` (992 px, phones and portrait tablets), document lines below `md` (768 px); top bar compacts below `sm` (576 px): no page title (the page header shows it), user menu icon only, search fills the row.
- **Lists:** add `table-stack` to the list table (`<table class="table table-hover align-middle mb-0 table-stack">`). Below `lg` each row becomes a card: the first column is the card title, every other cell shows its column header as a small label (copied into `data-label` by `app.js` on every htmx load), "no results" rows (`colspan`) stay centred. Keep the most important value in the first column. Wide report tables keep `.table-responsive` (horizontal scroll).
- **(rev 2026-11-24) Document lines on detail pages and line forms** (proposal / invoice / credit note / delivery / PO pages; credit note, delivery and payment forms): add `table-lines` to the table, `line-no` to the "#" cell and `line-title` to the item cell. Below `md` every line is a card (number + title on top, the other cells as label / value, cells with inputs get the label above a full-width control); the totals footer becomes label / amount rows.
- **(rev 2026-11-24) Save bar:** the action row of long document forms (proposal, invoice, PO) carries `form-actions`: below `lg` it sticks to the bottom of the screen (buttons share the width).
- **(rev 2026-11-24) Suggestion menus** (`App.typeahead`) are positioned by `typeahead.js` right under the input (or above it when there is no room below), whatever wraps the input, so no `position-relative` wrapper is needed.
- **Document lines** (`components/item_row_template`, `.item-table`): below `md` every line is a card (title + description full width; quantity, unit, price, discount, tax two per row with labels from `data-label`; line total full width; remove button top right); the totals footer becomes label / amount rows. Inputs use 1rem text on phones (no iOS zoom).
- **Assets:** link app CSS / JS with `asset_url('assets/...')` (adds `?v=<mtime>`), so a changed file is fetched at once despite the Expires headers of the web server / proxy. Vendor files carry their library version (`?v=5.3.3`).
- Touch targets ≥ 40 px for main actions; modals with long forms use `modal-fullscreen-sm-down`.

## Formatting
- Money: `format_idr($amount)` → `Rp 1.234.567,00`. Quantities: `format_qty()`. Dates: `d/m/Y` on screen and documents.
- **(rev) Language:** the staff screens are Indonesian by default and switch to English with the ID | EN toggle (top bar, login page; saved per user). Printed documents are always Indonesian.
- **(rev) Names** (schools, people, products, titles, addresses) are shown in UPPER CASE everywhere (stored lower case); paragraphs, emails and codes are shown as typed.

## Component Library (Bootstrap 5)
- **Buttons:** `.btn-primary` for the main action, `.btn-outline-*` for secondary, `.btn-danger` (with confirm modal) for void/delete.
- **Cards:** `.card` with `.card-header` and `.card-body`.
- **Tables:** `.table .table-hover .table-striped`, wrapped in `.table-responsive`; amounts right-aligned. **(rev)** List pages use the navy header (`thead.table-dark`); tables inside detail cards use `thead.table-light small`.
- **Modals:** quick actions (record payment, change status with note, confirm void).
- **Status badges:**
  - Proposal: DRAFT `bg-secondary`, PROPOSE `bg-primary`, UNDER_REVIEW `bg-warning text-dark`, STORE_APPROVE `bg-success`, CANCEL_* `bg-danger`.
  - Invoice: DRAFT `bg-secondary`, ISSUED `bg-primary`, PARTIALLY_PAID `bg-info text-dark`, PAID `bg-success`, OVERDUE `bg-danger`, VOID `bg-dark`, CANCELLED `bg-danger-subtle text-danger-emphasis` (outlined).
  - Delivery note: preparing `bg-secondary`, on the way `bg-primary`, delivered `bg-success`, cancelled `bg-dark`.
- **Order tracker** (`components/order_flow`): on proposal, invoice and delivery pages, a 4-step stepper (proposal → invoice → payment → delivery; green check = done, teal = in progress, red = cancelled) and the linked documents of the order; vertical below `md`.
- **Dashboard order pipeline:** work queues (proposals to invoice, invoices to ship, deliveries open, refunds due) as linked stat cards; a queue with 0 items is grey.
  - Reversed payment/refund: `Reversed` badge (danger-subtle), amount struck through; the record stays visible.
- **Nested dropdowns** (e.g. province → regency/city): `components/region_selects` + `cascade-select.js`; the server renders the current options so the form works without waiting for the API.

## Brand & Color Palette (de'makmur)
Colors are sampled from the company logo. Tokens live in `public/assets/css/app.css` (`--brand-*`); Bootstrap's primary/success/info, buttons, forms, pagination and dark tables are re-colored there. Use tokens or Bootstrap classes, never new hex values.

| Token | Hex | Use |
|---|---|---|
| `--brand-navy` | `#194350` | Headings, table headers, body accents (logo wordmark) |
| `--brand-teal-dark` | `#19545e` | **Primary**: buttons, links, active menu (white text contrast ≈ 8.5:1) |
| `--brand-teal-darker` | `#123f48` | Hover/active of primary |
| `--brand-teal` | `#4fab9b` | Accent, `info`, focus rings |
| `--brand-green` / `--brand-green-light` | `#86be7f` / `#99cb8a` | Highlights, active-menu marker, gradients (not for text on white) |
| `--brand-mint` | `#eaf5f0` | Hover surfaces |
| `--brand-surface` | `#f4f8f7` | Page background |
| `--brand-gradient` | teal-dark → teal → green | Top bar line, decorative only |

Semantic colors: success `#2e8b6a` (brand-tuned green), warning/danger keep Bootstrap defaults.

Logo files in `public/assets/img/`: `logo-original.png` (source, 1024²), `logo-full.png` (mark + wordmark, transparent), `logo-mark.png`, `logo-wordmark.png`, `favicon-64.png`; `public/favicon.ico` is built from the mark. Use `logo-full.png` on printed documents.
