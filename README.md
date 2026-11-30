# de'makmur B2B Invoicing

Internal back-office app of **Warung Sahabat** (part of the **de'makmur** group) for selling products and services to
Indonesian schools **outside SIPLah**. It covers the whole order: quotation → work order (SPK) → invoice with PPN and
the taxes a school treasurer withholds → payments → delivery note and handover report (BAST). It also prints the PDF
documents schools need for their accountability report (SPJ).

- Currency IDR, staff screens in **Indonesian** (default) or English per user, printed documents always Indonesian.
- Staff only: schools never log in.
- Functional reference: Dolibarr ERP, deliberately simpler (one job per screen, few fields).

## Features

| Area | What it does |
|---|---|
| **Sales & CRM** | Schools (NPSN, level, public / private), shared contacts with roles, sales reps, activities and follow-ups, personal and assigned tasks, notifications |
| **Proposals** | Quotations with live totals, negotiation revisions, below-minimum price approval, duplicate, expiry reminders, SPK (work order) and SPK addendum |
| **Invoices & tax** | Invoice from an approved proposal, PPN per line (prices excl. or incl. tax, DPP factor, optional tax formula per tax code), expected treasurer withholding (PPN collection, PPh 22 / 23 / final UMKM), estimated on proposals, SPK and contracts |
| **Payments** | Payments with withheld taxes and proof numbers (bukti potong / NTPN), receipts (kwitansi), overpayment, refunds, reversals, credit notes, void |
| **Delivery & purchasing** | Partial delivery notes with tracking and BAST, vendor split per line (own stock / vendor, direct to school / to store), purchase orders, goods receipt, vendor scorecard, order margin (internal) |
| **Contracts** | Contracts with customers, vendors or other parties: optional value ceiling, agreed prices, payment schedule (down payment, progress, retention), addenda, reminders |
| **Documents** | PDFs (proposal, SPK, invoice, kwitansi, surat jalan, BAST, contract, addenda, PO) with a "scan to verify" QR code and short code; combined order report |
| **Reports** | Receivables aging, withholding reconciliation, lead time, vendor performance (CSV export) |
| **Administration** | Shield groups and permissions, record-level access for sales, audit log, four-eyes deletion requests with trash, backups and restore, in-app help per role, configurable document numbering and calculation settings |
| **Integrity** | Gap-free document numbers, issued documents never edited or deleted, database triggers against tampering, all amounts calculated on the server |

## Stack

- CodeIgniter 4.7 + CodeIgniter Shield, MariaDB 10.6+
- Bootstrap 5.3 + Bootstrap Icons, htmx 2 (single-page navigation), vanilla JS
- Dompdf 3, chillerlan/php-qrcode, setasign/fpdi + fpdf (PDF merging)
- PHPUnit 10

**PHP 8.2+** (developed on 8.6) with `intl`, `mbstring`, `bcmath`, `mysqli`, `gd`, `fileinfo`, `dom`, `json`, `phar`
and `zlib`. PHP 8.6 needs the session workaround in `app/Config/Events.php` (harmless on older versions).

## Quick start (development)

```bash
composer install
cp env .env                     # set app.baseURL and the database.default.* values
php spark migrate
php spark db:seed DatabaseSeeder  # lookups, regions, number formats

# first user: system administrator
php spark shield:user create -n admin -e admin@example.com
php spark shield:user addgroup -n admin -g app_admin

php spark serve                 # http://localhost:8080/
```

Then fill in the company profile and bank account under **Settings → Company**: they are printed on every document.
Staff groups: `app_admin`, `management`, `admin`, `sales`, `finance`, `warehouse`. A new user also gets `sales` by
default; remove it with `shield:user removegroup` if unwanted.

## Production

Follow **[DEPLOYMENT.md](DEPLOYMENT.md)** (server requirements, `php.ini`, database user and grants, web server,
first admin, scheduled jobs, backups, updates) with the settings template `env.production.example`. In short:

- run `php spark app:check` until it reports no failures
- a DBA installs the tamper-protection triggers: `php spark db:protection-sql > protection.sql`, check with `--check`. The app database user should not have the TRIGGER privilege. Never install the `--dev` variant in production.
- schedule the daily jobs shortly after midnight (Asia/Makassar), as the web server user:
  `php spark invoices:mark-overdue && php spark contracts:check && php spark proposals:check`
- back up daily with `php spark backup:create --prune`, and keep an off-site copy

## Commands

| Command | Purpose |
|---|---|
| `php spark migrate` / `migrate:status` / `migrate:rollback` | Database schema |
| `php spark db:seed DatabaseSeeder` | Lookups, regions, number formats (idempotent) |
| `php spark db:seed CatalogConstructionSeeder` / `CatalogStationerySeeder` | Sample catalogue, loaded inactive (back up first) |
| `php spark app:check` | Production readiness check |
| `php spark invoices:mark-overdue` | Daily: mark unpaid invoices past due |
| `php spark contracts:check` | Daily: expire / complete contracts, reminders |
| `php spark proposals:check` | Daily: reminders for proposals about to expire |
| `php spark backup:create [--label x] [--prune]` / `backup:list` / `backup:restore <file>` | Backups (database + uploads) |
| `php spark db:protection-sql [--dev] [--check]` | SQL for the protection triggers / installed check |
| `composer test` | Unit and feature tests |

## Testing

- `tests/unit/`: pure logic, no database.
- `tests/feature/`: real services on a separate **`test_md_invoice`** database. It is rebuilt from the migrations for every test class, so the app database user needs rights on `test\_%` databases. In the testing environment the app refuses any database whose name does not start with `test`.
- The full suite takes several minutes. Run single files while working: `vendor/bin/phpunit tests/unit/DocumentTotalsTest.php`.

## Project documentation

The rules of the project live in **`.guidelines/`**. They are the source of truth, and code follows them:

| File | Content |
|---|---|
| `intent.md` | Goals, users, workflow, non-goals |
| `database.md` | Schema, conventions and business rules |
| `architecture.md` | Code structure, services, frontend standards |
| `ui_ux_guidelines.md` | Screens, components, responsive rules, brand colours |
| `rules.md` | Coding standards (all code in English, screen text from language files) |
| `roadmap.md` | Done and open work |
| `compliance.md` | Legal limits (Indonesian law; no cashback / rebates / bonuses; tax rules to be confirmed by a tax adviser) |

Also: `CLAUDE.md` (working notes for the AI assistant), `.continue/rules/` (copies of the guidelines for the Continue
extension), `.plans/` (plans for larger changes), `DEPLOYMENT.md`.

## Layout

```
app/
  Config/        routes, permissions (AuthGroups), navigation, lookups, documents
  Controllers/   thin controllers (Api/ for JSON and live calculations)
  Services/      business rules (proposals, invoices, payments, totals, withholding, ...)
  Models/        database access with automatic audit log
  Views/         screens; pdf/ = printed documents (Indonesian)
  Language/      id/ and en/ screen text (same keys)
  Database/      migrations and seeders
public/assets/   css, js, images, vendored libraries
tests/           unit/ and feature/
writable/        logs, cache, uploads, backups (not in git)
```

## Licence

Internal software of de'makmur / Warung Sahabat. The CodeIgniter framework and the other packages under `vendor/`
keep their own licences (`LICENSE` is CodeIgniter's MIT licence from the app starter).
