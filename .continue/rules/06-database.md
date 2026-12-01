---
name: Database Specification
alwaysApply: true
description: Schema, tax withholding, conventions and business rules (source of truth)
---

# Database Specification — B2B Invoicing App

**Stack:** MariaDB (InnoDB, utf8mb4) + CodeIgniter 4 · **Currency:** IDR (Rupiah) · **Tax:** PPN (VAT) · **Customer tax ID:** NPWP

This is the source of truth for the schema. Migrations: `app/Database/Migrations/2026-11-22-1000xx_*`. Lookup data: `app/Database/Seeds/LookupSeeder.php`.
Changes made relative to the original draft are marked **(rev)**.

---

## 0. Global Conventions (apply to ALL tables)

- Engine `InnoDB`, charset `utf8mb4`, collation `utf8mb4_unicode_ci` (set in `Config\Database`).
- Primary key: `id INT UNSIGNED AUTO_INCREMENT`.
- Foreign keys: `<entity>_id INT UNSIGNED`, always the same type as the referenced `id`.
- Business tables have `created_at`, `updated_at`, `deleted_at` (DATETIME NULL, soft delete).
  **(rev)** Exceptions: append-only logs (`audit_log`, `proposal_status_history`) have only `created_at NOT NULL`; `document_sequence` has no `deleted_at`.
- CI4 Models: `$useTimestamps = true`, `$useSoftDeletes = true`, `$returnType = 'array'`, explicit `$allowedFields`.
- Money `DECIMAL(15,2)` · Quantity `DECIMAL(12,3)` · Tax rate `DECIMAL(5,2)` (percent, e.g. `11.00`). Never FLOAT.
- Lookup tables have a UNIQUE `code` (UPPER_SNAKE_CASE). Application logic uses `code`, never hardcoded ids.
- Schema via CI4 **Migrations** (use `App\Database\Support\BaseMigration` helpers); lookup data via **Seeders**.
- Foreign keys default to RESTRICT. Only item tables cascade from their parent (note: soft deletes never trigger cascades).

- **(rev) Names in lower case:** names, titles and addresses (school, contact, sales rep and user names, product / variant / proposal / line titles, addresses, cities, bank names, signatories, courier / receiver) are stored in lower case with spaces collapsed (`BaseModel::$lowercase` → `normalize_name()`) and shown in UPPER CASE (`up()`, inputs with `.text-uppercase`). Never for emails, usernames, codes / enum values (stay UPPER_SNAKE_CASE), SKUs and document numbers, NPSN / NPWP / phone, or paragraphs (notes, descriptions, terms, reasons). Migration 800003 converted existing rows.

### Users & roles — CodeIgniter Shield **(rev)**
The draft `users` / `roles` tables are replaced by Shield:
| Draft | Implementation |
|---|---|
| `users.username` | Shield `users.username` |
| `users.email`, `password_hash` | Shield `auth_identities` (never hash passwords manually) |
| `users.full_name` | Added column `users.full_name VARCHAR(128) NULL` (`App\Models\UserModel`) |
| — | **(rev)** `users.locale VARCHAR(5) NULL`: screen language chosen by the user (`id` / `en`; NULL = default `id`) |
| `users.is_active` | Shield ban: `$user->ban()` / `->unBan()` (`users.status = 'banned'`) |
| `users.last_login_at` | Shield `users.last_active` + `auth_logins` |
| `roles` (ADMIN, SALES, FINANCE) | Shield groups **(rev)** `app_admin`, `management`, `admin`, `sales`, `finance`, `warehouse` in `app/Config/AuthGroups.php` (admin split 2026-11-23, migration 2026-11-23-100001 added `app_admin` to every former admin) |
All `*_by` / `user_id` columns reference Shield `users.id` (INT UNSIGNED).

---

## 1. Entity Relationships

```
company_profile (single row) >── bank_account_list

customer_list ──< customer_contact_person >── contact_person   (**(rev)** shared people: link with role, job title, primary, ended_on)
customer_contact_person >── contact_role
customer_list ──< crm_activity >── contact_person / client_proposal_list / invoice / users   (**(rev)** activities & follow-ups)
customer_list ──< customer_address
customer_list >──< sales_representative      (via customer_sales_rep; rep >── users, optional)
customer_list >── school_level
customer_list ──< client_proposal_list ──< client_proposal_item >── product_list
customer_list ──< invoice ──< invoice_item >── product_list
client_proposal_list / invoice >── funding_source, sales_representative
client_proposal_list ──< invoice            (invoice created from approved proposal)
client_proposal_list ──< proposal_status_history
client_proposal_list ──< proposal_revision        (negotiation: snapshot of every version sent)
invoice ──< invoice_withholding >── tax_withholding_rule   (expected, at issue)
invoice ──< payment ──< payment_withholding               (actual, with proof; payments can be reversed)
invoice ──< refund                                        (money paid back from a credit balance)
invoice ──< delivery_note ──< delivery_note_item >── invoice_item
invoice ──< credit_note ──< credit_note_item

Lookups: payment_method, payment_terms, shipment, bank_account_list, unit_of_measurement,
         tax_rate, tax_withholding_rule, school_level, funding_source, contact_role,
         client_proposal_status, invoice_status
Support: document_numbering, document_sequence, audit_log, attachment, document_verification
Users:   Shield users (+ groups app_admin / management / admin / sales / finance / warehouse)
```

---

## 2. Settings

### `company_profile` — own business details printed on documents (single row)
| Column | Type | Null | Notes |
|---|---|---|---|
| company_name | VARCHAR(150) | NO | |
| tax_id | VARCHAR(32) | YES | NPWP |
| address | TEXT | YES | | **(rev)** street / village line |
| district / city / province | VARCHAR(100) | YES | | **(rev 2026-11-24)** region dropdowns (lower case, chain checked by `RegionModel::chainError()`); printed after the street (`CompanyProfileModel::fullAddress()`, title case) |
| postal_code | VARCHAR(10) | YES | | **(rev)** 5 digits |
| phone | VARCHAR(32) | YES | |
| email | VARCHAR(255) | YES | |
| logo_path | VARCHAR(255) | YES | |
| default_bank_account_id | INT UNSIGNED | YES | FK → bank_account_list |
| is_pkp | TINYINT(1) | NO (1) | **(rev)** registered for VAT; if 0, no PPN is charged and no PPN collection rule applies |
| umkm_certificate_number | VARCHAR(64) | YES | **(rev)** SK PP 55/2022 (UMKM final income tax) |
| umkm_certificate_valid_until | DATE | YES | **(rev)** NULL = no expiry recorded |
| website / document_city | VARCHAR(255) / VARCHAR(100) | YES | **(rev)** printed on documents ("Minahasa Utara, 22 November 2026"); **(rev 2026-11-24)** document_city is chosen from the regencies / cities without "Kabupaten" / "Kota" (`RegionModel::documentCities()` / `placeName()`) |
| signatory_name / signatory_position | VARCHAR(128) / VARCHAR(64) | YES | **(rev)** default signatory of the store |
| invoice_terms / agreement_terms | TEXT | YES | **(rev)** standard invoice notes / SPK clauses (one per line) |
| calc_tax_mode | ENUM('LINE','TOTAL') | NO (LINE) | **(rev)** Settings → Calculation: PPN rounded per line, or once per tax rate on the document total (e-Faktur style) |
| calc_rounding | ENUM('HALF_UP','DOWN') | NO (HALF_UP) | **(rev)** half away from zero, or truncate |
| calc_amount_decimals | TINYINT | NO (2) | **(rev)** 2, or 0 = whole rupiah (line totals, discounts, tax, shipping, totals; columns stay DECIMAL(15,2)) |
| calc_unit_decimals | TINYINT | NO (2) | **(rev)** 2–6: decimals of the stored unit price excl. tax |

### `document_numbering` **(rev)** — number format per document type (Settings → Document numbering)
doc_type VARCHAR(16) UNIQUE (`QUO`, `SPK`, `INV`, `KW`, `CN`, `DO`, `BAST`, `SKU`) · pattern VARCHAR(64) · period ENUM('monthly','yearly','never') (when the counter restarts) · created_at/updated_at (audited, no soft delete).
Pattern tokens: `{Y}` year, `{y}` 2-digit year, `{m}` month, `{d}` day, `{seq:N}` counter with N digits (required, once). A monthly counter needs year + month in the pattern, a yearly one the year (otherwise numbers would repeat). Defaults in `Config\Documents::$sequences` (seeded by `NumberingSeeder`). Changing a format never renumbers old documents; a generated number that already exists is skipped.

---

## 3. Customers (schools and other organizations; they do not log in)

### `customer_list`
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| cl_id | CHAR(36) | NO | | **(rev)** UNIQUE UUIDv7 (`App\Libraries\Uuid::v7()`), generated on create |
| cl_organization_name | VARCHAR(200) | NO | | indexed |
| npsn | CHAR(8) | YES | | **(rev)** UNIQUE national school ID |
| school_level_id | INT UNSIGNED | YES | | **(rev)** FK → school_level |
| school_status | ENUM('PUBLIC','PRIVATE') | YES | | **(rev)** public school (negeri: government treasurer) or private (swasta). NULL = not a school, treated as PRIVATE for tax rules |
| cl_tax_id | VARCHAR(32) | YES | | NPWP |
| cl_email | VARCHAR(255) | YES | | |
| cl_phone | VARCHAR(32) | YES | | |
| default_payment_term_id | INT UNSIGNED | YES | | FK → payment_terms |
| credit_limit | DECIMAL(15,2) | YES | | |
| is_active | TINYINT(1) | NO | 1 | |

### `contact_person` **(rev)** — a person, stored once (shared by schools)
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| cp_first_name / cp_last_name | VARCHAR(64) | NO / YES | | lower case (shown upper case) |
| cp_phone | VARCHAR(32) | YES | | required by the form; `phone` rule |
| cp_whatsapp | TINYINT(1) | NO | 1 | phone reachable on WhatsApp (wa.me link) |
| cp_email | VARCHAR(255) | YES | | |
| cp_nip | VARCHAR(32) | YES | | civil servant number (prefills the SPK signatory) |
| cp_note | TEXT | YES | | internal note |
| is_active | TINYINT(1) | NO | 1 | |

### `customer_contact_person` **(rev: now the link person ↔ school)**
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| customer_id | INT UNSIGNED | NO | | FK → customer_list |
| contact_id | INT UNSIGNED | NO | | **(rev)** FK → contact_person (the person's name/phone/email moved there, migration 900001) |
| role_id | INT UNSIGNED | YES | | **(rev)** FK → contact_role (HEADMASTER, TREASURER, OPERATOR, COMMITTEE, FOUNDATION, OTHER) |
| ccp_position | VARCHAR(64) | YES | | job title at this school (shown instead of the role) |
| is_primary | TINYINT(1) | NO | 0 | one primary among the current contacts of a school (enforced in `ContactService`) |
| ended_on | DATE | YES | | **(rev)** left the school (never primary; old documents keep the link) |

A person is linked at most once per school. Proposals reference the **link** (`client_proposal_list.contact_person_id`), so a document keeps the person and role of that time. A link used on proposals cannot be removed (set `ended_on`). Reads use `CustomerContactModel::withPerson()` (person fields as `ccp_first_name`, `ccp_last_name`, `ccp_phone_number`, `ccp_email` aliases).

### `crm_activity` **(rev)** — activities, follow-ups and tasks (lean CRM)
customer_id FK **(rev 2026-11-24)** NULL = personal task · contact_id FK → contact_person NULL · proposal_id / invoice_id FK NULL · activity_type ENUM('CALL','VISIT','WHATSAPP','EMAIL','MEETING','NOTE', **(rev)** 'TASK') · subject VARCHAR(200) · **(rev)** priority ENUM('NORMAL','HIGH') · notes TEXT NULL · occurred_at DATETIME NULL (it happened) · due_on DATE NULL (follow-up) · done_at DATETIME NULL · outcome TEXT NULL · assigned_to / created_by FK → users · timestamps + soft delete (audited). Logged activity = `occurred_at` set (done at that time); open follow-up = `due_on` set and `done_at` empty. The person must be linked to the school, proposal / invoice must belong to it; an activity that happened cannot be in the future. Rules in `ActivityService`. **(rev 2026-11-24) Tasks:** every user creates tasks for themselves (due date required; school / proposal / invoice optional, a proposal or invoice sets the school); only `tasks.assign` (management, app_admin) assigns to someone else (assignee notified; the creator is notified when an assigned task is done); an assignee without `tasks.assign` may edit but not reassign. Personal tasks are visible to assignee, creator and `tasks.assign` holders only (`AccessScope::activities()` / `canActivity()`).

### `customer_address`
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| customer_id | INT UNSIGNED | NO | | FK → customer_list |
| address_type | ENUM('BILLING','SHIPPING') | NO | | |
| address_line | TEXT | NO | | |
| district | VARCHAR(100) | YES | | **(rev)** kecamatan (level 3 region, migration 900002); desa / kelurahan stays in `address_line` |
| city / province | VARCHAR(100) | YES | | |
| postal_code | VARCHAR(10) | YES | | |
| is_default | TINYINT(1) | NO | 0 | one default per type (enforced in PHP) |

### `sales_representative` **(rev)** — like Dolibarr's sales representatives; no login required
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| rep_name | VARCHAR(128) | NO | | |
| rep_phone | VARCHAR(32) | YES | | |
| rep_email | VARCHAR(255) | YES | | |
| user_id | INT UNSIGNED | YES | | UNIQUE, FK → users (optional login account; enables "My customers") |
| is_active | TINYINT(1) | NO | 1 | |

### `customer_sales_rep` **(rev)** — pivot, hard deletes (no `deleted_at`)
customer_id FK (CASCADE) · sales_rep_id FK · UNIQUE (customer_id, sales_rep_id) · created_at/updated_at.

---

## 4. Lookup Tables (seeded)

| Table | Columns | Seed |
|---|---|---|
| `payment_method` | code(32) UNIQUE, name(64) | TRANSFER Bank Transfer · CASH Cash |
| `payment_terms` | code(32) UNIQUE, due_days SMALLINT UNSIGNED, description(255) NULL | ON_DELIVERY 0 · NET_7 7 · NET_14 14 · NET_30 30 |
| `shipment` | code(32) UNIQUE, name(64) | PICK_AT_STORE · PRIVATE · THIRD_PARTY |
| `bank_account_list` | bank_name(64), bank_account_number(32, text), bank_account_name(128), is_active=1 | — (company data, entered in Settings) |
| `unit_of_measurement` | code(16) UNIQUE, name(64) | PCS · BOX · KG · SET · **(rev)** BAG · ROD · M · M2 · M3 · ROLL · REAM · DOZEN · PACK · LTR · CAN · UNIT · SHEET · PAIR |
| `product_category` **(rev)** | code(32) UNIQUE, name(64), sort_order (flat list, Settings → Lookups) | CONSTRUCTION_STRUCTURAL · CONSTRUCTION_ARCHITECTURAL · CONSTRUCTION_ELECTRICAL · STATIONERY · OTHER |
| `tax_rate` | code(16), rate DECIMAL(5,2), **(rev)** dpp_numerator / dpp_denominator SMALLINT NULL (DPP nilai lain, e.g. 11/12), **(rev 2026-11-29)** formula VARCHAR(255) NULL (custom tax formula, Dolibarr-like: `base`, `dpp`, `rate`, + − × ÷, parentheses; must be linear in the amount; NULL = `dpp * rate / 100`; stored lower case), valid_from DATE, valid_to DATE NULL | PPN 11.00 · NON_PPN 0.00 (from 2022-04-01) |
| `client_proposal_status` | code(32) UNIQUE, cps_description(255) NULL, sort_order TINYINT UNSIGNED | DRAFT, PROPOSE, UNDER_REVIEW, STORE_APPROVE, CANCEL_BY_CLIENT, CANCEL_BY_STORE |
| `invoice_status` | code(32) UNIQUE, **description**(255) NULL **(rev)**, sort_order | DRAFT, ISSUED, PARTIALLY_PAID, PAID, OVERDUE, VOID, **(rev)** CANCELLED (fully credited after issue) |
| `region` **(rev)** | code(13) UNIQUE (Kepmendagri), parent_code(13) NULL, name(100), level TINYINT (1 province, 2 regency/city, **(rev)** 3 district / kecamatan) | `RegionSeeder` from `Seeds/data/regions.csv` (Kepmendagri 300.2.2-2138/2025 via cahyadsn/wilayah: 38 provinces, 514 regencies/cities, 7,265 districts); reference data, not audited. Addresses store the **names** in `province` / `city` / `district` (lower case); the form offers cascading dropdowns province → regency/city → district, validated as one chain and matched case-insensitively (`RegionModel::childCode()`; **(rev)** shared helpers `RegionModel::formOptions()` / `chainError()` used by school addresses and vendors). Printed as "…, kec. <district>, <city>, <province> <postal code>" |
| `contact_role` **(rev)** | code(32) UNIQUE, name(64), sort_order | HEADMASTER, TREASURER, OPERATOR, COMMITTEE, FOUNDATION, OTHER (screen labels via `Labels.contactRole_*`) |
| `school_level` **(rev)** | code(16) UNIQUE, name(64), sort_order | PAUD, TK, RA, SD, MI, SMP, MTS, SMA, MA, SMK, MAK, SLB, PKBM, OTHER |
| `funding_source` **(rev)** | code(32) UNIQUE, name(128), is_bos TINYINT, description(255) NULL, sort_order | BOSP, BOS_MADRASAH (is_bos=1) · BOS_REGIONAL, APBD, APBN, COMMITTEE, FOUNDATION, OTHER (is_bos=0) |
| `tax_withholding_rule` **(rev)** | see §8a | PPN_COLLECT_GOV, PPH22_GOV, PPH23_SERVICE (valid from 2025-01-01) |

- **(rev)** `tax_rate` is UNIQUE on `(code, valid_from)` instead of `code`, so a rate can change over time (new row, close the old one with `valid_to`). The current rate = row where `valid_from <= today` and (`valid_to` IS NULL or `>= today`).
- PPN: since 2025 the statutory rate is 12% with a DPP of 11/12 for most goods (effective 11%). Confirm the treatment with your accountant; if DPP must be printed separately, extend the tax model.

---

## 5. Products

### `product_list`
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| pl_sku | VARCHAR(32) | NO | | UNIQUE **(rev: lowercase, was `pl_SKU`)**; **(rev)** generated on create from the `SKU` numbering (default `ws{y}{m}{seq:4}` = `ws26110001`, monthly counter), never edited |
| pl_title | VARCHAR(200) | NO | | indexed |
| pl_alias | VARCHAR(200) | YES | | |
| pl_description | TEXT | YES | | **(rev)** default line description (specification, brand, size); copied to new document lines |
| image_path | VARCHAR(255) | YES | | **(rev)** picture, relative to `writable/uploads/` (`products/<random>.<ext>`), streamed by `GET products/{id}/image` |
| pl_type | ENUM('GOODS','SERVICE') | NO | GOODS | **(rev)** PPh 22 applies to goods, PPh 23 to services |
| category_id | INT UNSIGNED | YES | | **(rev)** FK → product_category (list / picker filter) |
| unit_id | INT UNSIGNED | NO | | FK → unit_of_measurement |
| pl_price | DECIMAL(15,2) | NO | 0.00 | current default selling price |
| pl_price_incl_tax | TINYINT(1) | NO | 0 | **(rev)** price base: `pl_price` is entered incl. tax (new lines start in "incl. tax" mode) |
| pl_min_price | DECIMAL(15,2) | YES | | **(rev)** minimum selling price excl. tax (per unit after discount); variants: `pv_min_price` (else the product's) |
| tax_rate_id | INT UNSIGNED | YES | | FK → tax_rate |
| is_active | TINYINT(1) | NO | 1 | |

### `product_variant` **(rev)** — named variants of a product (size, thickness, colour, ...)
product_id FK · pv_sku VARCHAR(40) UNIQUE (= `<product SKU>-NN`, NN counts every variant of the product, never reused or edited) · pv_name VARCHAR(128) (unique per product) · pv_price DECIMAL(15,2) · image_path VARCHAR(255) NULL · is_active · sort_order · timestamps + soft delete. Unit, type and tax come from the product. When a product has active variants, document lines must choose one (the picker lists the variants instead of the product; line title = "product - variant"). A variant used on documents cannot be deleted (set it inactive).

---

## 6. Item Lines (shared shape)

`client_proposal_item`, `invoice_item` and `credit_note_item` share these columns (values copied from the product):

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| product_id | INT UNSIGNED | NO | | FK → product_list |
| variant_id | INT UNSIGNED | YES | | **(rev)** FK → product_variant (price and SKU copied from the variant) |
| item_title | VARCHAR(200) | NO | | copied |
| item_description | TEXT | YES | | **(rev)** copied from `pl_description`, editable per line (special request / custom description); printed under the title on screens and PDFs; proposal → invoice → credit note |
| unit_code | VARCHAR(16) | NO | | copied |
| item_type | ENUM('GOODS','SERVICE') | NO | GOODS | **(rev)** copied from `pl_type`; drives PPh 22 vs PPh 23 |
| quantity *(proposal: `cpi_quantity`)* | DECIMAL(12,3) | NO | | |
| unit_price | DECIMAL(19,6) **(rev)** | NO | | excl. tax; copied, editable during negotiation; up to `calc_unit_decimals` decimals (a price derived from an incl. price keeps them, e.g. 171171.1712) |
| discount_amount | DECIMAL(15,2) | NO | 0.00 | per line |
| tax_rate | DECIMAL(5,2) | NO | 0.00 | percent; **(rev)** default from the product's tax code, **changeable per line** on proposals and draft invoices (Dolibarr style); 0 when the company is not PKP |
| tax_code | VARCHAR(16) | YES | | **(rev)** code of the chosen `tax_rate` row (NULL = no tax); the rate is resolved for the document date |
| dpp_num / dpp_den / dpp_amount | SMALLINT / SMALLINT / DECIMAL(15,2) | YES | | **(rev)** DPP factor copied from the tax code and the line DPP (NULL = DPP is the full price) |
| tax_formula | VARCHAR(255) | YES | | **(rev 2026-11-29)** tax formula copied from the tax code (NULL = default rule); kept like the rate when the code is unchanged (rule 3) |
| price_base | ENUM('EXCL','INCL') | NO | EXCL | **(rev)** how the price was typed; `unit_price` / `discount_amount` are always stored excl. tax |
| unit_price_incl | DECIMAL(15,2) | YES | | **(rev)** the price typed incl. tax (INCL lines); drives the line amounts (Dolibarr "TTC", see §11.4); `unit_price` = price_incl × 100 / (100 + rate) rounded to the unit decimals |
| discount_incl | DECIMAL(15,2) | YES | | **(rev)** the discount typed incl. tax (INCL lines); `discount_amount` = its excl. tax amount |
| tax_amount | DECIMAL(15,2) | NO | 0.00 | **(rev)** = round(line_total × tax_rate / 100, 2) |
| line_total | DECIMAL(15,2) | NO | | round(qty × unit_price − discount, 2), before tax |
| budget_unit_price | DECIMAL(15,2) | YES | | **(rev)** proposal and invoice lines: legacy ARKAS / RAB unit price; **(rev 2026-11-24)** no longer entered, checked or copied (column kept for old rows) |
| min_price_at_entry | DECIMAL(15,2) | YES | | **(rev)** proposal lines only: the minimum price the line was below when entered (NULL = OK); see rule 19 |

Parent FK (ON DELETE CASCADE): `proposal_id` → client_proposal_list · `invoice_id` → invoice · `credit_note_id` → credit_note.

---

## 7. Proposals (Quotations)

### `client_proposal_list`
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| cpl_id | VARCHAR(32) | NO | | UNIQUE; **(rev 2026-11-29)** a never-sent draft stores a placeholder `DRAFT-<random>` (shown as "Draft #id", `ProposalModel::displayNumber()`) and gets its number from `document_sequence` (QUO) on the **first send** (DRAFT → PROPOSE), so discarded drafts leave no gap; drafts created before keep their number |
| customer_id | INT UNSIGNED | NO | | FK → customer_list |
| contact_person_id | INT UNSIGNED | YES | | FK → customer_contact_person |
| cpl_proposal_title | VARCHAR(200) | NO | | |
| status_id | INT UNSIGNED | NO | | FK → client_proposal_status |
| revision_no | SMALLINT UNSIGNED | NO | 0 | **(rev)** latest revision sent (0 = never sent); printed on the PDF from revision 2 |
| funding_source_id | INT UNSIGNED | YES | | **(rev)** FK → funding_source (school's budget: BOSP, APBD, ...) |
| sales_rep_id | INT UNSIGNED | YES | | **(rev)** FK → sales_representative |
| status_updated_by | INT UNSIGNED | YES | | FK → users |
| status_updated_at | DATETIME | YES | | |
| valid_until | DATE | YES | | quote expiry |
| reminded_expiry_on | DATE | YES | | **(rev 2026-11-29)** date `proposals:check` created the expiry reminder (once per validity date; cleared when valid_until changes) |
| subtotal / discount_total / tax_total / grand_total | DECIMAL(15,2) | NO | 0.00 | |
| cpl_note | TEXT | YES | | |
| created_by | INT UNSIGNED | YES | | FK → users |
| payment_term_id / shipment_id | INT UNSIGNED | YES | | **(rev)** FKs; printed on the proposal and copied to the invoice |
| delivery_date | DATE | YES | | **(rev)** planned delivery date |
| budget_reference | VARCHAR(64) | YES | | **(rev)** ARKAS / RAB reference of the school's budget; printed on SPK and invoice |
| price_approval | ENUM('NONE','PENDING','APPROVED','REJECTED') | NO | NONE | **(rev)** below-minimum prices (rule 19) |
| price_approved_by / price_approved_at | INT UNSIGNED / DATETIME | YES | | **(rev)** FK → users |

### `agreement` **(rev)** — Surat Perintah Kerja (SPK) from an approved proposal
agreement_number VARCHAR(32) UNIQUE (SPK sequence) · proposal_id FK UNIQUE · **(rev)** revision_no SMALLINT NULL (proposal revision the SPK was made on: the SPK PDF keeps showing that version) · customer_reference VARCHAR(64) NULL + customer_reference_date DATE NULL (the school's own order letter, printed on SPK and invoice; the letter itself is an attachment) · agreement_date DATE · completion_date DATE NULL · client_signatory_name / _position / _nip · store_signatory_name / _position · terms TEXT (copied from Settings, editable) · created_by. Items and amounts come from the proposal.

### `agreement_addendum` **(rev)** — Adendum SPK (append-only, protected)
agreement_id FK · addendum_no SMALLINT (1, 2, … per SPK, UNIQUE with agreement_id) · addendum_number VARCHAR(48) UNIQUE (`<SPK number>/ADD-<n>`) · addendum_date · reason TEXT NULL · from_revision / to_revision (proposal revisions) · old_grand_total / new_grand_total · budget_reference NULL · client / store signatories (copied from the SPK) · created_by · created_at. Written by `AgreementService::recordAddendum()` (rule 21).

### `proposal_price_approval` **(rev)** — below-minimum price log (append-only, protected, not audited)
proposal_id FK · action ENUM('REQUESTED','APPROVED','REJECTED') · lines LONGTEXT (JSON: flagged lines with price and minimum) · note TEXT NULL · created_by FK NULL · created_at.

### `proposal_status_history` (append-only)
proposal_id FK · from_status_id FK NULL · to_status_id FK · changed_by FK → users · note TEXT NULL · created_at DATETIME NOT NULL.

### `proposal_revision` **(rev)** — negotiation history (append-only, not audited)
proposal_id FK · revision_no SMALLINT UNSIGNED (UNIQUE with proposal_id) · status_code VARCHAR(32) (PROPOSE or STORE_APPROVE) · items LONGTEXT (JSON: line_id, product_id, title, unit, type, quantity, unit_price, discount, tax_rate, line_total) · subtotal / discount_total / tax_total / grand_total · valid_until DATE NULL · note TEXT NULL (what changed) · created_by FK NULL · created_at.
Written by `ProposalRevisions` in the status-change transaction: every send (→ PROPOSE) is a new revision; an approval stores the approved version only when it differs from the last revision.

---

## 8. Invoices, Payments, Credit Notes

### `invoice`
| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| invoice_number | VARCHAR(32) | NO | | UNIQUE, e.g. `INV/2026/11/0001`; **(rev)** drafts store a placeholder `DRAFT-<random>` (shown as "Draft #id") and get the real number when issued, so deleted drafts leave no gap |
| customer_id | INT UNSIGNED | NO | | FK → customer_list |
| proposal_id | INT UNSIGNED | YES | | FK → client_proposal_list |
| billing_address | TEXT | NO | | copied from the customer's default billing address when the draft is created; editable while DRAFT, required to issue |
| customer_tax_id | VARCHAR(32) | YES | | copied NPWP |
| issue_date | DATE | NO | | **(rev)** set to today when issued (drafts hold the creation date) |
| due_date | DATE | NO | | issue_date + payment_terms.due_days |
| payment_term_id | INT UNSIGNED | NO | | FK → payment_terms |
| payment_method_id / shipment_id / bank_account_id | INT UNSIGNED | YES | | FKs |
| status_id | INT UNSIGNED | NO | | FK → invoice_status |
| funding_source_id / sales_rep_id | INT UNSIGNED | YES | | **(rev)** as on proposals (copied, editable while DRAFT) |
| subtotal / discount_total / tax_total / shipping_cost / grand_total | DECIMAL(15,2) | NO | 0.00 | |
| withholding_total | DECIMAL(15,2) | NO | 0.00 | **(rev)** expected withholding/collection (Σ invoice_withholding) |
| amount_paid | DECIMAL(15,2) | NO | 0.00 | sum of payments (cash received) |
| withheld_total | DECIMAL(15,2) | NO | 0.00 | **(rev)** actually withheld (Σ payment_withholding) |
| credit_total | DECIMAL(15,2) | NO | 0.00 | **(rev)** sum of credit notes |
| refunded_total | DECIMAL(15,2) | NO | 0.00 | **(rev)** sum of refunds not reversed |
| notes | TEXT | YES | | |
| issued_at | DATETIME | YES | | set when status → ISSUED |
| void_reason | TEXT | YES | | **(rev)** why the invoice was voided |
| voided_at / voided_by | DATETIME / INT UNSIGNED | YES | | **(rev)** when and by whom (FK → users) |
| created_by | INT UNSIGNED | YES | | FK → users |

Indexes: `(customer_id)`, `(status_id, due_date)`, `(issue_date)`.

### `payment`
invoice_id FK · **(rev)** receipt_number VARCHAR(32) UNIQUE NULL (kwitansi, KW sequence) · payment_date DATE · amount DECIMAL(15,2) **CHECK (amount > 0)** · payment_method_id FK · bank_account_id FK NULL · reference_number VARCHAR(64) NULL · note TEXT NULL · recorded_by FK → users · **(rev)** reversed_at DATETIME NULL · reversed_by FK → users NULL · reversal_reason TEXT NULL (a failed or mistaken payment is reversed, never deleted).

### `refund` **(rev)** — money paid back to the customer
invoice_id FK · refund_date DATE · amount DECIMAL(15,2) **CHECK (amount > 0)** · payment_method_id FK · bank_account_id FK NULL (paid from) · reference_number VARCHAR(64) NULL · reason TEXT · recorded_by FK → users · reversed_at / reversed_by / reversal_reason (failed refund transfer).

### `credit_note`
credit_note_number VARCHAR(32) UNIQUE · invoice_id FK · issue_date DATE · **(rev)** reason_type ENUM('RETURN','PRICE_CORRECTION','CANCEL_BY_CLIENT','CANCEL_BY_STORE','OTHER') · reason TEXT · subtotal / tax_total / **(rev)** shipping_amount / grand_total DECIMAL(15,2) (grand_total = subtotal + tax_total + shipping_amount) · created_by FK → users.

### `credit_note_item`
Shared item columns (§6), plus **(rev)** `invoice_item_id` INT UNSIGNED NULL FK → invoice_item: the invoice line being credited (title, unit, type, tax rate copied from it).

---

## 8a. Tax Withholding by the Customer's Treasurer **(rev)**

School treasurers may collect PPN and withhold income tax, so the company receives less cash than the invoice total. Rules are **data**, editable in Settings → Tax Withholding Rules, and must be confirmed by a tax adviser.

### `tax_withholding_rule` — UNIQUE (code, valid_from); a regulation change = new row
| Column | Type | Notes |
|---|---|---|
| code / name | VARCHAR(32) / VARCHAR(128) | e.g. `PPH22_GOV` |
| tax_kind | ENUM('PPN','PPH22','PPH23') | |
| base | ENUM('DPP','PPN') | DPP = line_total (excl. PPN); PPN = the lines' tax_amount |
| item_type | ENUM('ALL','GOODS','SERVICE') | which lines count |
| customer_status | ENUM('ALL','PUBLIC','PRIVATE') | which customers withhold (non-school customers = PRIVATE) |
| rate | DECIMAL(5,2) | percent of base (PPN collection: 100) |
| umkm_rate | DECIMAL(5,2) NULL | used instead (kind PPH_FINAL) when the company has a valid SK PP 55 |
| threshold / threshold_basis | DECIMAL(15,2) / ENUM('DPP','GROSS') | applies only when the invoice amount is **above** the threshold |
| skip_for_bos | TINYINT | not applied when the funding source `is_bos` |
| requires_pkp | TINYINT | only when `company_profile.is_pkp` |
| regulation | VARCHAR(255) NULL | legal reference shown on documents |
| valid_from / valid_to / is_active | DATE / DATE NULL / TINYINT | |

Seeded rules (valid from 2025-01-01):
| Code | Who | What | Rate | Threshold | Notes |
|---|---|---|---|---|---|
| PPN_COLLECT_GOV | Public schools | all lines, base = PPN | 100% | > Rp 2,000,000 incl. PPN | VAT Law Art. 16A, PMK 81/2024; tax invoice code 02 |
| PPH22_GOV | Public schools | goods, base = DPP | 1.5% (UMKM 0.5%) | > Rp 2,000,000 DPP | skipped for BOS funds (PMK 81/2024 Art. 219) |
| PPH23_SERVICE | All | services, base = DPP | 2% (UMKM 0.5%) | none | Income Tax Law Art. 23, PMK 141/2015 |

### `invoice_withholding` — expected, computed when the invoice is issued (`App\Services\WithholdingCalculator`)
invoice_id FK (CASCADE) · rule_id FK NULL · tax_kind ENUM('PPN','PPH22','PPH23','PPH_FINAL') · description(255) · base_amount · rate · amount · regulation(255) NULL (copied).

### `payment_withholding` — actual, recorded with a payment
payment_id FK (CASCADE) · invoice_withholding_id FK NULL · tax_kind (same ENUM) · amount DECIMAL(15,2) **CHECK (> 0)** · document_number VARCHAR(64) NULL (bukti potong / NTPN) · document_date DATE NULL.

---

## 8b. Purchasing **(rev)** — vendors and purchase orders (internal cost data)
Warung Sahabat often buys the items of a school order from vendors (middle-man). Cost data is internal (`costs.view`) and never printed on school documents; POs are not in the order files / combined report / order history.

- **`vendor_list`**: vd_name(150) · npwp NULL · is_pkp (only PKP vendors charge PPN) · address / **(rev)** district / city / province NULL (same region dropdowns and chain check as school addresses, `RegionModel::chainError()`) · phone / **(rev)** whatsapp TINYINT (1 = phone on WhatsApp, PO sent with a wa.me link) / email / contact_name NULL · bank_name / bank_account_number / bank_account_name NULL · payment_term_id FK NULL · note · is_active · timestamps + soft delete (audited; names lower case).
- **`product_vendor`**: product_id FK (CASCADE) · variant_id FK NULL + variant_key INT (variant id or 0; UNIQUE (product_id, variant_key, vendor_id)) · vendor_id FK · vendor_sku NULL · cost_price DECIMAL(19,6) excl. tax · lead_time_days NULL · **(rev)** quoted_on / valid_until DATE NULL (vendor quotation date and how long its price holds; expired = warning on the source and in the PO picker; sending a PO stores its prices here with today as quote date, unless unticked) · is_preferred (one per product / variant, `PurchaseOrderService::saveSource()`) · created_at / updated_at (hard delete).
- **`purchase_order`**: po_number VARCHAR(32) UNIQUE (drafts `DRAFT-<random>`, PO sequence `PO/{Y}/{m}/{seq:4}` when sent) · vendor_id FK · proposal_id FK NULL (school order) · **(rev 2026-11-24)** delivery_note_id FK NULL (drafted from that delivery note's vendor split) · order_date · expected_date NULL · ship_to ENUM('STORE','CUSTOMER') + ship_address NULL · status ENUM('DRAFT','SENT','PARTIALLY_RECEIVED','RECEIVED','CANCELLED') · subtotal / tax_total / grand_total · vendor_reference / vendor_tax_invoice_number NULL · notes · sent_at · **(rev)** confirmed_at / confirmed_by_name / confirmed_date NULL (the vendor confirmed the PO and promised this delivery date; due date = confirmed_date, else expected_date; basis of the on-time rate) · cancelled_at / _by / cancel_reason · created_by.
- **`purchase_order_item`**: item line shape (§6; unit_price DECIMAL(19,6) = cost excl. tax, price_base EXCL) + variant_id, proposal_item_id FK NULL (the school line it buys for), **(rev 2026-11-24)** delivery_note_item_id FK NULL (the delivery note line it supplies).
- **`goods_receipt`** (+ **`goods_receipt_item`**: purchase_order_item_id, quantity): purchase_order_id · **(rev)** delivery_note_id FK NULL (recorded from our delivered note / BAST: the vendor delivered directly to the school) · received_on (not in the future, not before the order date) · received_by_name · note · created_by. Quantity per line ≤ still open.

## 8c. Contracts **(rev 2026-11-24)** — agreements of the store with a customer, a vendor or another party (`PROJECT-MANAGEMENT.md`, compliance.md §6; simplified by migration 700001)
- **`contract_scope`** (lookup, Settings → Lookups): CONSTRUCTION, ELECTRICAL, MECHANICAL, FURNITURE, OTHER.
- **`contract`**: contract_number VARCHAR(32) UNIQUE (drafts `DRAFT-<random>`, `KTR/{Y}/{m}/{seq:4}` when approved) · **party_type ENUM('CUSTOMER','VENDOR','OTHER')** · customer_id FK NULL (CUSTOMER) · vendor_id FK NULL (VENDOR) · party_name(150) / party_address / party_tax_id(32) / party_representative(128) NULL (OTHER; names lower case) · title(200, lower case) · scope_id FK NULL · budget_ceiling (incl. tax) **NULL = no value limit** · funding_source_id FK NULL · budget_reference(64) NULL · procurement_reference(128) / procurement_date NULL (customers only) · start_date / end_date · exclusive TINYINT · status ENUM('DRAFT','APPROVED','ACTIVE','EXPIRED','COMPLETED','TERMINATED') (EXPIRED stored by `contracts:check`; an ACTIVE contract past end_date is shown EXPIRED until then) · sales_rep_id FK NULL · client (= party) / store signatories · contract_date · terms / notes · activated_at/_by (activated_by = approver) · closed_at/_by/close_reason · reminded_expiry_on / reminded_80_on / reminded_100_on DATE NULL (reminders sent once) · created_by · timestamps + soft delete (audited). `contract_type` was dropped: a payment schedule = the contract has stages.
- **`contract_addendum`** (append-only, protected): contract_id · addendum_no (UNIQUE per contract) · addendum_number (`<KTR>/ADD-n`) · addendum_date · reason · old/new ceiling · old/new end date · prices LONGTEXT NULL (JSON: price changes old → new) · budget_reference NULL · created_by · created_at.
- **`contract_price`** (rate card, audited, hard delete): contract_id FK (CASCADE) · product_id · variant_id NULL + variant_key (UNIQUE per contract) · unit_price DECIMAL(19,6) excl. tax · note.
- **`contract_stage`** (optional payment schedule of a customer contract, audited): contract_id FK (CASCADE) · stage_no · kind ENUM('DOWN_PAYMENT','PROGRESS','RETENTION') · title · percent DECIMAL(5,2) · planned_date NULL (retention: end of the maintenance period) · guarantee_reference NULL (down payment) · bast_number UNIQUE NULL (BAST series) / bast_date / bast_received_by / work_progress / bast_note.
- Links: `client_proposal_list.contract_id` (customer orders), **`purchase_order.contract_id`** (vendor orders), `crm_activity.contract_id` (activities, tasks, reminders), `invoice.contract_stage_id` (stage invoices). Attachments with entity_type `contract` (signed contract — uploading a file to an APPROVED contract activates it —, budget / procurement documents).

## 9. Delivery

### `delivery_note`
delivery_number VARCHAR(32) UNIQUE (DO sequence) · **(rev)** handover_number VARCHAR(32) UNIQUE NULL (BAST sequence, assigned with the note; older notes derive it from the DO number) · invoice_id FK · shipment_id FK · **(rev)** ship_date DATE · shipping_address TEXT (copied from the customer's default shipping address, else billing) · courier_name VARCHAR(64) NULL (required for THIRD_PARTY) · tracking_number VARCHAR(64) NULL · **(rev)** shipped_at DATETIME NULL · delivered_at DATETIME NULL · received_by_name VARCHAR(128) NULL · **(rev)** note TEXT NULL · created_by FK · cancelled_at / cancelled_by / cancel_reason.
Status is derived: PREPARING (created; `ship_date` is the planned date) → SHIPPED (`shipped_at`; ship date = actual) → DELIVERED (`delivered_at` + receiver), or CANCELLED (`cancelled_at`, reason). PREPARING and SHIPPED are "open": header editable, tracking updates, cancel. Delivery straight from PREPARING is allowed (pickup at store).

### `delivery_note_event` **(rev)** — append-only tracking timeline
delivery_note_id FK (CASCADE) · event_type ENUM('CREATED','SHIPPED','UPDATE','DELIVERED','CANCELLED') · event_at DATETIME · location VARCHAR(128) NULL · note TEXT NULL · created_by FK NULL · created_at. Written by `DeliveryService` for every step; staff add UPDATE events (e.g. courier hub, delay). Not audited (it is a log).

### `delivery_note_item`
delivery_note_id FK (CASCADE) · invoice_item_id FK · quantity DECIMAL(12,3). Goods lines only; partial deliveries allowed; per invoice line, the quantity on non-cancelled notes ≤ invoiced quantity (enforced in `DeliveryService`). Lines are fixed once created.

---

## 10. Support Tables

- **`document_sequence`**: doc_type VARCHAR(16) (`INV`, `QUO`, `CN`, `DO`, `BAST`, `SPK`, `KW`, `SKU`, **(rev)** `PO`, `KTR`; formats in `document_numbering`; customers use UUIDs instead) · period VARCHAR(7) (`2026-11`, `2026` for yearly, `ALL` for never) · last_number INT UNSIGNED. UNIQUE `(doc_type, period)`. Read with `SELECT ... FOR UPDATE` inside the same transaction that inserts the document.
- **`audit_log`** (append-only, BIGINT id): user_id FK NULL · table_name · record_id · action ENUM(CREATE, UPDATE, DELETE) · old_values JSON · new_values JSON · ip_address VARCHAR(45) · created_at. Index `(table_name, record_id)`. **(rev)** Backups are logged with table_name `backup`, record_id 0 (CREATE = created, DELETE = deleted, UPDATE = downloaded / restored, with the file name).
- **`deletion_request`** **(rev)**: entity_type VARCHAR(32) (`DeletionService::TYPES`: customer, contact, product, vendor, proposal, invoice, purchase_order) · entity_id · label(200) · reason TEXT · status ENUM('PENDING','APPROVED','REJECTED','CANCELLED') · requested_by FK · decided_by / decided_at / decision_note NULL · deleted_children TEXT NULL (JSON: child model => ids soft-deleted with the record, for an exact restore) · restored_at / restored_by NULL · created_at / updated_at (audited, no soft delete). Rule 24.
- **`notification`** **(rev)**: user_id FK (CASCADE) · type VARCHAR(32) (text key in `Notifications.php`) · params TEXT (JSON) · url · read_at NULL · created_at. In-app notifications (bell in the top bar), not audited.
- **`document_verification`** **(rev)**: doc_type VARCHAR(16) (QUO, SPK, INV, KW, DO, BAST, **(rev)** KTR, TRM) · doc_id · token CHAR(32) UNIQUE (random) · **(rev)** code CHAR(8) UNIQUE (Crockford Base32, printed under the QR as `K7Q2-M9XD`, typed on `GET verify`; migration 2026-11-23-100002 backfilled existing rows) · created_at. UNIQUE (doc_type, doc_id). Backs the public "scan to verify" page.
- **`export_template`** **(rev 2026-12-01)**: name(120, lower case) · dataset VARCHAR(64) (key of an `app/Exports/Datasets` class) · fields TEXT (JSON: field keys in column order) · filters TEXT NULL (JSON: field key => {from,to} | {min,max} | {in} | {is} | {q}) · format ENUM('csv','xlsx') · mode ENUM('readable','raw') · is_shared TINYINT · created_by FK → users · timestamps + soft delete (audited). Saved data exports; private unless shared; changed / deleted by the creator or an app administrator. Rule 26.
- **(rev 2026-12-01)** `audit_log` rows with table_name `data_export` (record_id 0, new_values: dataset, fields, filters, mode, format, rows) record every data export download.
- **(rev)** `audit_log` rows with table_name `order_bundle` (record_id = proposal id, new_values: parts, pages) record every combined order report.
- **`attachment`**: entity_type (`proposal`, `invoice`, `payment`, `delivery_note`, **(rev)** `vendor` = quotations / price lists: `vendors.view` sees, `vendors.manage` uploads, never part of an order) · entity_id · file_name (cleaned client name) · file_path (relative to `writable/uploads/`: `attachments/Y/m/<random>.<ext>`) · mime_type (detected from the content) · uploaded_by FK. Index `(entity_type, entity_id)`. **(rev)** Allowed types and max size in `Config\Documents` (**(rev)** PDF and images only since 2026-11-23, so every attachment can go into the combined order report; older Word / Excel files stay downloadable; 10 MB, capped by php.ini). Visible to everyone who may see the document (rule 16); removal = soft delete (file kept).

---

## 11. Business Rules

1. **Flow:** Proposal (DRAFT → PROPOSE → UNDER_REVIEW → STORE_APPROVE) → Invoice (DRAFT → ISSUED) → Payment(s) → PAID. Cancel states: CANCEL_BY_CLIENT, CANCEL_BY_STORE.
2. Only a proposal with status `STORE_APPROVE` can become an invoice. Copy all items into `invoice_item`.
3. **Copied values:** item rows keep their own title, unit, price and tax rate. Never read current product prices to show an old document.
4. **Totals** are calculated in PHP on save and stored (`DocumentTotals`; **(rev 2026-11-29)** the forms show server previews from `api/calc/*`, the browser calculates nothing). R() = rounding to the amount decimals with the rounding mode of Settings → Calculation (`CalcSettings`; default 2 decimals, half away from zero). Per line: price excl. tax: `line_total = R(qty × unit_price − discount)`, `tax_amount = R(line_total × tax_rate / 100)`; **(rev)** price incl. tax (Dolibarr "TTC", exact for what was typed): `total_incl = R(qty × unit_price_incl − discount_incl)`, `line_total = R(total_incl × 100 / (100 + rate))`, `tax_amount = total_incl − line_total` (150 × 190.000 incl. 11% = 25.675.675,68 + 2.824.324,32 = 28.500.000,00). **(rev)** Tax mode TOTAL: per (rate, price base) group the tax is computed once on the group total and spread over the lines (remainder to the largest line), so Σ line tax = tax_total. **(rev)** DPP factor: `dpp = R(line_total × num / den)`, tax on the DPP. **(rev 2026-11-29)** Tax formula (`tax_formula` copied from the tax code like the factor): `tax_amount = R(formula(base = line_total, dpp, rate))`; incl. tax: `line_total = R(total_incl / (1 + formula per rupiah))`; in tax mode TOTAL the group key includes the formula. Header: `subtotal = Σ line_total`, `discount_total = Σ discount_amount`, `tax_total = Σ tax_amount`, `grand_total = subtotal + tax_total (+ R(shipping_cost) on invoices)`. Changing the settings affects new documents and drafts when saved; issued documents keep their stored amounts.
5. **Locking:** once an invoice is `ISSUED`, its items and totals cannot be edited. Corrections go through a `credit_note` or `VOID`. **(rev)** A DRAFT can be edited or (soft-)deleted; at most one non-void invoice per proposal.
5a. **(rev) Void** (`invoices.void`: management, app_admin; reason required): only for ISSUED / PARTIALLY_PAID / OVERDUE invoices with no payment, withholding or credit note recorded. The number stays used; the proposal can be invoiced again. The proposal approval can only be revoked while it has no non-void invoice.
6. **(rev) Payments** are accepted only for invoices in ISSUED, PARTIALLY_PAID or OVERDUE. In one transaction: insert payment (+ its `payment_withholding` rows), update `amount_paid` and `withheld_total`, then with `balance = grand_total − credit_total − amount_paid − withheld_total + refunded_total`:
   - `credit_total >= grand_total` → `CANCELLED` (fully credited)
   - `balance <= 0` → `PAID`
   - `amount_paid + withheld_total > 0` → `PARTIALLY_PAID` (or stays `OVERDUE` if past due)
   - **(rev)** The payment date may not be in the future or before the invoice date. Cash + withheld above the open balance is only accepted when the user confirms an **overpayment**; the excess becomes a credit balance (negative balance) to refund. Only the proof fields (`document_number`, `document_date`) of a `payment_withholding` may be completed later.
6a. **(rev) Reversal** (permission `payments.reverse`, reason required): a failed (bounced) or mistaken payment is marked reversed (`reversed_at/_by/_reason`), never deleted or edited; `amount_paid` / `withheld_total` are reduced and the status recomputed. Reversed payments and their withheld taxes are excluded from all sums. A payment cannot be reversed while refunds exist on the invoice (reverse the refunds first). A failed refund transfer is reversed the same way.
6b. **(rev) Refunds** pay back a credit balance (overpayment, or credit notes after payment). Refundable = min(−balance, amount_paid − refunded_total): only cash we received. Taxes withheld by the treasurer are not refunded by us; the treasurer corrects them manually at the Dinas Pendidikan / tax office (nota retur / nota pembatalan, PMK 81/2024), so that part of a credit balance stays as information. Refund date not in the future.
7. **(rev) Credit notes** update `invoice.credit_total` in the same transaction and re-run the status check in rule 6. Allowed for ISSUED / PARTIALLY_PAID / OVERDUE / PAID invoices (not VOID / CANCELLED), with a reason type. Per line: quantity ≤ invoiced quantity, unit price ≤ invoiced unit price, discount credited in proportion to the quantity, and all credits of a line together ≤ its `line_total`; shipping up to the shipping cost not yet credited. The total may not exceed `grand_total − credit_total`. If it exceeds what is still unpaid, the invoice gets a credit balance (rule 6b). **Cancellation after issue** = credit note for everything (reason CANCEL_BY_CLIENT / CANCEL_BY_STORE) → `CANCELLED`, then refund the cash paid. Expected withholding is not recalculated. Tax corrections (nota retur / nota pembatalan) are made manually outside the app.
7a. **(rev) Withholding:** when an invoice is issued, `WithholdingCalculator` evaluates the rules valid on the issue date (customer school_status, funding source is_bos, line item_type, thresholds, company PKP/UMKM status) and stores `invoice_withholding` + `invoice.withholding_total`. The invoice/PDF shows the expected net amount `grand_total − withholding_total`. What the treasurer actually withheld is recorded per payment with its proof document. **(rev 2026-11-29) Estimate on other documents:** proposals, SPK, SPK addenda, customer contracts with a value and the proposal / draft-invoice forms show the same calculation as an estimate (`WithholdingEstimate`, "Perkiraan"), never stored; proposals use the rules of today while DRAFT / UNDER_REVIEW, else of the day of their last status change; the SPK its agreement date, an addendum its addendum date, a contract its contract date (draft: today).
8. **Overdue:** a scheduled command `php spark invoices:mark-overdue` (run daily) sets `OVERDUE` where `due_date < today` and status is ISSUED or PARTIALLY_PAID. Lists and the dashboard also flag unpaid invoices past their due date before the command has run.
9. Every proposal status change inserts a row into `proposal_status_history`.
9a. **(rev 2026-11-29) Proposal automations** (`ProposalService`): on every send (→ PROPOSE) one open follow-up call for the owner (sales rep's account, else the sender; due after `Config\Documents::$proposalFollowUpDays`, none when one is still open) and a notification `proposalToApprove` for `proposals.approve`; approval itself stays manual. `php spark proposals:check` (daily): a HIGH reminder task + notification for the owner of each sent proposal (PROPOSE / UNDER_REVIEW) expiring within `$proposalExpiryNoticeDays`, once per validity date (`reminded_expiry_on`); nothing is cancelled automatically. New proposals prefill empty header fields from the school's last non-cancelled proposal (funding source, shipment, payment terms) and its default payment terms; **Duplicate** (`proposals/new?copy=ID`) and new contract call-offs (`?contract=ID`, lines = agreed prices, valid_until ≤ contract end) read product data and prices again (`ProposalService::copyLines()`, rule 3), nothing is saved until the form is saved. **SPK in one click** (`POST proposals/{id}/agreement/quick`) saves `AgreementService::defaults()`; when something is missing the form opens. Approving a contract creates a HIGH task "have it signed and upload the scan" for its owner (done when the contract becomes ACTIVE).
10. Document numbers come from `document_sequence`, never `MAX(id)+1`.
11. Soft delete only for business records. Issued invoices, payments, refunds, credit notes and delivery notes are never deleted (reverse / cancel them with a reason instead).
11a. **(rev) Tamper protection:** database triggers (`App\Database\Support\ProtectionTriggers`) reject DELETE and changes of amounts/numbers on audit_log, proposal_status_history, proposal_revision, payment, payment_withholding, refund, credit_note(+_item), invoice_withholding, issued invoices and their lines, delivery notes(+_item, +_event), attachment (no hard delete, file/document fixed), **(rev)** proposal_price_approval, agreement_addendum, contract_addendum, for every application user including admins. The app DB user should not have the TRIGGER privilege; a DBA installs them with the SQL from `php spark db:protection-sql`. The development variant (`--dev`) allows `SET @allow_test_purge = 1` to remove ZZ test data. **(rev)** Restoring a backup rebuilds all tables, which removes the triggers: the DBA installs them again afterwards (`app:check` warns).
14. **(rev) Deliveries:** delivery notes only for issued invoices (ISSUED / PARTIALLY_PAID / OVERDUE / PAID), goods lines only, rules in §9.
15. **(rev) Order flow:** proposal → invoice → payment → delivery are linked (`invoice.proposal_id`, `delivery_note.invoice_id`); `App\Services\OrderFlow` derives the order state (no extra table). Work queues: proposals `to_invoice` (approved, no non-void invoice), invoices `to_ship` (issued, goods not on a non-cancelled delivery note), deliveries `open`, invoices `refund_due`.
12. Every create/update/delete on business tables writes an `audit_log` row (CI4 Model events `afterInsert`, `afterUpdate`, `afterDelete`).
16. **(rev) Record-level access** (`App\Services\AccessScope`): users with `records.view_all` (app_admin, management, admin, finance, warehouse) see everything. Others (sales) see a proposal when they created it, it belongs to a school assigned to their sales rep, or they are its sales rep; an invoice when they created it, its school is theirs, its proposal is visible or they are its rep. Payments, credit notes, deliveries, PDFs and attachments follow their invoice/proposal. Hidden records answer 404. **(rev)** Sales opens their own schools (`customers.view`, scoped): details, contacts (`contacts.manage`) and activities (`crm.manage`); creating/editing schools, addresses and sales reps stays with admin (`customers.manage`, `salesreps.view` for the reps list). New schools come from the proposal form (quick-add, assigned to their rep). People and activities follow the schools (`AccessScope::contacts()` / `canContact()` / `activities()`). Setting a sales rep on a proposal or invoice assigns the school to that rep (`CustomerService::assignRep()`, never removed automatically), so whoever handles a school's documents can select the school for new proposals.
17. **(rev) Negotiation:** PROPOSE → UNDER_REVIEW needs the customer's request as a note ("Customer requests changes") and opens the editor; "Save & send revision" saves and moves back to PROPOSE as the next revision (`proposal_revision`).
18. **(rev) Backups** (`BackupService`, Settings → Backups, `php spark backup:*`): every table + `writable/uploads/` in one `.tar.gz`; `backups.manage` creates / downloads / deletes, `backups.restore` restores (app_admin only). A restore replaces all data, makes a safety backup first and logs everybody out; backups made by a newer app version are refused.
19. **(rev) Below-minimum prices on proposals:** a changed line below the product / variant minimum is saved with `min_price_at_entry` instead of being rejected. Without `prices.override` the proposal's `price_approval` becomes PENDING (logged in `proposal_price_approval`, users with `prices.override` notified in the app); with it, APPROVED automatically (logged). Sending (→ PROPOSE) and approving (→ STORE_APPROVE) are blocked while PENDING or REJECTED. Management approves (note optional) or rejects (reason required, creator notified). A later change to a flagged line asks again; no flagged line → NONE. Draft invoices still reject below-minimum changes (prices are settled on the proposal).
20. **(rev) Budget ceiling (ARKAS / RAB):** the school's budget price is a ceiling (compliance.md §1). **(rev 2026-11-24)** The per-line input and check were removed on request; staff check the ARKAS themselves. `client_proposal_list.budget_reference` stays (printed on SPK / invoice).
21. **(rev) SPK addendum:** a price change after the SPK is only possible before invoicing: "Price change (SPK addendum)" (`proposals.manage`, reason required, no non-void invoice) moves the approved proposal back to UNDER_REVIEW; the revision is sent to the school and approved again by management; on that approval `AgreementService::recordAddendum()` writes an `agreement_addendum` when the content differs from the SPK's (or the last addendum's) revision. The SPK PDF keeps the original version; the addendum PDF shows old → new. Without the school's agreement the SPK price stays.
22. **(rev) Purchasing:** **(rev 2026-11-24)** POs for school orders are drafted from the **delivery note** (vendor split, below; the proposal "Order from vendors" picker was removed), others by hand (stock); drafts editable / deletable; send = number + lock; cancel (reason) only while SENT without receipts; goods receipts partial, status derived. Margin (`App\Services\Margin`) = sale excl. tax − PO cost (estimate from the preferred source for quantities not ordered yet), internal. **(rev)** Vendor relationship: a sent, open PO can be confirmed by the vendor (promised date not before the order date; repeatable, audited); POs are sent by WhatsApp (message in Indonesian, PDF attached by hand: no public PO link); vendor scorecard (`VendorScore`): orders, amount, cancelled, confirmation rate, on-time rate (fully received by the due date; open orders past it count as late), average delay, fill rate, first → last PO price per product. **(rev 2026-11-24) Vendor split on the delivery note:** when a delivery note is created, each line's quantity is split over sources (own stock = no PO, a vendor source (preferred first, then valid quotes by cost, then expired) or another vendor; vendors only with `purchases.manage`), each vendor part with its delivery (direct to the school (default) / to our store); the split total ≤ the quantity left to ship. In the same transaction one draft PO per vendor + delivery is created (`delivery_note_id`, lines with `delivery_note_item_id` and the matching `proposal_item_id`; agreed contract price, else the source cost; direct ones get the note's shipping address). Cancelling the note deletes its draft POs; sent ones stay and are listed to cancel with the vendor. **Dropship receipt:** when the delivery note is DELIVERED, "Record vendor receipt from this BAST" (`purchases.receive`) records the goods receipt of its open direct POs (linked lines: what is open; older direct POs of the order without a link: delivered quantity per product / variant, capped by what is open; date = delivery date, not before the PO date; receiver; note with the BAST number; once per PO and note).
23. **(rev) No cashback, rebates or bonuses** in any direction (`.guidelines/compliance.md`).
25. **(rev 2026-11-24) Contracts** (`ContractService`, `ContractStageService`; compliance.md §6): one simple contract with a **party**: CUSTOMER (orders = proposals), VENDOR (supply agreement, orders = purchase orders, agreed prices = purchase prices) or OTHER (free-text party, no orders). Value, agreed prices and payment schedule are optional. State money (customer contracts only: funding codes in `Config\Contracts::$stateFunding`, or a public school without funding source) = no exclusivity, the customer's procurement reference before approval, start and end in one fiscal year; private customers may have exclusive and multi-year contracts. **Lifecycle:** DRAFT (everything editable, prices and stages too) → APPROVED (`contracts.approve`: checks, KTR number; a schedule must total 100 %) → ACTIVE when a file (the signed scan) is attached (`AttachmentService::store()` → `ContractService::onSignedScan()`), or by management "without scan" with a reason (kept in the notes) → EXPIRED (`contracts:check`) / COMPLETED (manual, or automatic when a customer contract's value is fully invoiced and paid) / TERMINATED (reason). After approval only notes, sales rep and signatories change; value, end date and agreed prices change only by one numbered addendum form (ACTIVE / EXPIRED; a higher value with state money needs the revised budget reference; never below what is reserved; extending an EXPIRED contract to a future date makes it ACTIVE again). **Automations:** "Create contract" from an approved proposal (`fromProposal()`: value = proposal total, line net prices as agreed prices, proposal linked) and "Create supply contract" from a sent PO (`fromPurchaseOrder()`); new proposals / POs default to the party's single active contract with room (`autoContract()`, can be unlinked); `php spark contracts:check` daily (and lazily at most hourly from the contract list / dashboard): expire, auto-complete, reminder task (HIGH, assigned to the sales rep's user, else the creator) + notification 30 days (`expiringDays`) before the end and at `warnPercent` / 100 % of the value, once each. **Customer orders:** proposals with `contract_id` of the same customer while the contract is ACTIVE and not expired; sending / approving is blocked when approved + in-negotiation orders + this one exceed the value; lines may not be above the agreed price (lower is fine); a contract with a payment schedule has exactly one order. Orders of a state-funded contract closer than `splitNoticeDays` get a splitting notice. **Vendor orders:** a PO with `contract_id` must be of the same vendor and the contract ACTIVE; lines not above the agreed purchase price (on save and send); sent (not cancelled) POs together may not exceed the value; the PO form and "Order from vendors" take the agreed prices. **Stages (payment schedule):** the order is invoiced per stage (`InvoiceService::createForStage()`, never as one invoice): each line = the stage's share of the project line (last stage takes the rounding rest), quantity 1 LS, same tax / goods-service type; stages in order; down payment with state money only with a guarantee reference; progress / retention only after the stage BAST (number from the BAST series, PDF `contracts/{id}/stages/{sid}/bast`, verify type TRM); retention only after its planned date. Stage invoices have no delivery notes and are not in the to-ship queue.
26. **(rev 2026-12-01) Data export** (`ExportService`, `export.use`; raw values `export.raw`): curated **datasets** only (`app/Exports/Datasets/*`, listed in `Config\Exports`): one row per base record, **to-one** relations (LEFT JOIN, so rows never multiply; to-many data as aggregate fields or as its own finer dataset), field and relation expressions are code constants and filter values bound parameters. Every export applies the record scope of its base table (`AccessScope`, same rules as the lists; datasets without a sales scope (vendors, POs, product sources) need `records.view_all`), leaves out soft-deleted rows (base and parent document), hides fields / relations whose permission the user lacks (cost data `costs.view`, minimum prices `products.manage`, vendor bank details `vendors.manage`) and writes a `data_export` audit row. Never exportable: Shield auth tables, `audit_log`, verification tokens, backups. Max `Config\Exports::$maxRows` (100 000) rows per export. Readable mode = screen-language headers, labels, upper-case names, d/m/Y; raw mode = field keys as headers, stored codes / values, ISO dates.
24. **(rev) Deletion with approval (four-eyes):** `records.delete_request` (app_admin) asks to soft-delete a record with a reason; another user with `records.delete_approve` (management; app_admin as fallback) approves or rejects (reason required); the requester can never decide their own request and may withdraw it. Only master data not in use (customer, contact, product, vendor) and drafts without a number (proposal: DRAFT, never sent, no invoice / SPK / PO; invoice and PO: DRAFT; contract: DRAFT without orders (proposals **or POs**) or invoiced stages) are deletable; numbered / financial records are voided, cancelled or reversed instead. Approval soft-deletes the record and its child rows (audited; **(rev 2026-11-29)** proposal: items, **open** activities and attachments; contract: open activities and attachments; completed activities stay as history; `TYPES` children = foreign key or [foreign key, extra where]); **(rev 2026-11-29) Discard:** a never-sent draft proposal with a placeholder number and nothing linked is discarded at once by its creator or a `records.view_all` user (`POST proposals/{id}/discard`, `DeletionService::discard()` / pure `discardBlock()`): same soft delete, recorded as an APPROVED request of that user (in the trash, restorable); numbered drafts keep the four-eyes route; the trash lists them and app_admin can restore (audited; a draft invoice is not restored when its proposal has another invoice). Approvers and the requester are notified in the app.
13. **Who may do what** is defined by Shield permissions (`app/Config/AuthGroups.php`). **(rev)** Groups: `app_admin` (developer: everything, incl. the system-only `users.manage`, `backups.*`, `settings.system` = calculation & numbering, `audit.view`), `management` (**(rev 2026-11-24)** the whole business pipeline like `admin` without settings, plus all approvals and `records.delete_approve`), `admin` (Administrator: business administration incl. company settings / lookups, no approvals and no system tasks), `sales`, `finance`, `warehouse`. Only `management` (and `app_admin` as fallback) can approve proposals (`proposals.approve`), void invoices (`invoices.void`), **(rev)** reverse payments/refunds (`payments.reverse`) and sell below the minimum price (`prices.override`). Refunds are recorded with `payments.record` (admin, finance). **(rev)** Delivery notes are created, edited, shipped, delivered and cancelled with `deliveries.manage` (admin, warehouse); sales and finance only view them. **(rev)** Reports need `reports.view` (admin, finance). **(rev)** Selling below a product's minimum price needs `prices.override` (management, app_admin); only new or changed lines are checked. **(rev)** Purchasing: `vendors.view` / `vendors.manage`, `purchases.view` / `purchases.manage` / `purchases.receive`, `costs.view` (admin and app_admin all; management and finance view + costs; warehouse view + receive; sales none). **(rev 2026-11-24)** Contracts: `contracts.view` (sales: own schools, finance, admin, management, app_admin), `contracts.manage` (admin, management, app_admin), `contracts.approve` (management, app_admin). Tasks: every user manages their own; `tasks.assign` (management, app_admin) assigns to others and sees everyone's tasks. **(rev)** Contacts: `contacts.manage` (admin, finance, sales); activities: `crm.view` / `crm.manage` (admin, finance, sales). An activity is edited / deleted by its creator, its assignee or an admin / app_admin; anyone who sees the school may complete a follow-up.
