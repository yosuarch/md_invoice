# **PROJECT-CONTRACT MANAGEMENT**
This is the base information about this feature.
## **CONDITION**
This module is initiate with idea to manage a procurement of service/product with dedicate **BUDGET CEILING** with customer that want to create exclusive aggreement with the store, for example:
- Building Construction Material
- Building Electrical Material
- Building Mechanical Material
- Furniture

This module is not limited on the point above, it should be handle any exclusive procurement by the customer.
## **ACHIEVEMENT**
* Dedicate Module to manage and create contract
* Activity tracking
* Can manage multiple proposal/invoice under this module
* Have the record of **BUDGET-CEILING** 
## **YOUR-HELP**
* Give me a better approach of this module
* This feature should be legal under INDONESIA LAW

___
Information on above is created by user, any improvement, changes or revision place under this note.
> you can edit this file except the information above
___

## Analysis & recommendation (Claude, 2026-11-24)
Written from the answers given on 2026-11-24: contracts are signed with **public schools (state money), private schools / foundations and companies**, and take three shapes: **framework + call-off orders**, **one project paid in stages**, and **materials plus installation work**. Legal points are a careful reading of the rules, not legal advice: confirm them with a lawyer and the tax adviser before go-live.

### 1. Legal check (Indonesia)
1. **"Exclusive" is the main risk with state-funded customers.**
   - A school paying with BOSP / BOS / APBD / APBN money must choose its supplier through its **own procurement (PBJ)**:
     - Permendikbud 14/2020 on procurement by schools;
     - Perpres 16/2018 jo. 12/2021 for APBN / APBD;
     - SIPLah as the default channel for BOS purchases.
   - A clause that binds such a school to buy only from Warung Sahabat bypasses that competition. It is a corruption / collusion risk: UU 31/1999 jo. 20/2001 (Tipikor); UU 5/1999 Art. 15 (exclusive dealing) and Art. 22 (persekongkolan).
   - **Rule for the app:** with state funding the contract is a **non-exclusive framework contract** (*kontrak payung / kontrak harga satuan*) that the school awards through its own PBJ.
     - The school's procurement reference (letter / decision) is recorded.
     - There is **no exclusivity flag**.
     - Private schools / foundations and companies may agree exclusivity in a private contract (KUHPerdata Art. 1338).
2. **The budget ceiling (pagu) is a limit, not a target.**
   - Call-off orders together may never exceed it.
   - Raising it needs a contract addendum with the customer's revised budget document (RKAS / ARKAS / DPA).
   - Unused budget stays with the customer (compliance §1).
3. **No order splitting.** Splitting one need into several call-offs to stay under procurement thresholds is forbidden (compliance §3). The app warns when call-offs for the same customer and scope come close together.
4. **Fiscal year.** State money is budgeted per year.
   - A contract with a state-funded customer ends at the end of the fiscal year (31 December), unless it is a properly approved multi-year contract (*kontrak tahun jamak*).
   - Next year needs a new contract, or an addendum backed by the new budget.
5. **Installation / building work is a construction service.**
   - **Licence:** the store needs a construction business licence (UU 2/2017 Jasa Konstruksi; PP 5/2021 risk-based licensing: NIB with a construction KBLI and an SBU) before contracting installation or building work. Supplying materials only does not.
   - **Tax:** construction services carry **PPh final Art. 4(2)** (PP 9/2022; e.g. 1.75 % / 2.65 % / 4 % depending on the qualification) instead of PPh 23, plus PPN. These need new withholding rules in the app, confirmed by the tax adviser.
   - **Contract lines:** materials and labour should stay separate lines (goods vs. service), so each gets the right tax.
6. **Payments in stages (projects).**
   - **Down payment (uang muka):** a limited percentage; with state money usually against a bank / insurance guarantee.
   - **Progress payments:** each only after a progress handover report (*berita acara kemajuan pekerjaan* / BAST).
   - **Retention:** e.g. 5 % until the maintenance period ends.
   - Every payment has its own invoice and BAST for the customer's accountability report (SPJ).
   - No payment ahead of the work beyond the agreed down payment.
7. **Documents.**
   - The contract carries **bea meterai Rp 10.000** (UU 10/2020) and both signatures.
   - A signed contract is never edited: every change is a numbered **addendum** (like the existing SPK addendum), approved by management and audited.
   - No cashback, rebates or bonuses on contracts either (compliance §2).

### 2. Recommended design: a "Contract" (Kontrak) module above proposals
The existing flow stays as it is for every call-off: proposal → SPK → invoice → payment → delivery / BAST. The contract adds the frame around it: the ceiling, the validity, the agreed prices, the stages and one overview.

**`contract` fields:**

| Field | Notes |
|---|---|
| `contract_number` | own number series `KTR` |
| `customer_id`, `title` | |
| `scope_category` | lookup: CONSTRUCTION, ELECTRICAL, MECHANICAL, FURNITURE, OTHER |
| `contract_type` | FRAMEWORK (call-off orders) or PROJECT (stages) |
| `budget_ceiling` | incl. tax |
| `funding_source_id` | |
| `budget_reference` | RKAS / ARKAS / DPA |
| `procurement_reference` | the customer's PBJ letter / decision (required with state funding) |
| `fiscal_year` | |
| `start_date`, `end_date` | the end date is limited to the fiscal year with state funding |
| `exclusive` | only allowed with private / non-state funding |
| `status` | DRAFT → ACTIVE (activated by management) → COMPLETED / EXPIRED / TERMINATED (with a reason) |
| `client_signatory_*`, `store_signatory_*` | |
| `terms` | clauses |

**Related tables:**
- **`contract_price`** (rate card, optional): product / variant with the agreed unit price.
  - Call-off lines start with these prices.
  - Another price needs an addendum.
- **`contract_addendum`** (append-only, protected): what changed (ceiling, end date, prices) old → new, reason, revised budget reference, signatories.
- **`contract_stage`** (PROJECT only): down payment / progress n / retention, each with a percentage or amount, a planned date, its BAST and its invoice.

**Links:**
- `client_proposal_list.contract_id`; invoices inherit it through their proposal.
- `crm_activity.contract_id`, so activities and tasks show on the contract page.

**Ceiling control (`ContractService`):**
- **committed** = sum of approved, non-cancelled call-off proposals;
- **invoiced**, **paid** and **remaining** are derived from those.
- **Hard block:** a call-off cannot be sent or approved when committed + this order > ceiling, or when the contract is not ACTIVE or is past its end date.
- **Warnings:** at 80 % and 100 % used, and when the end date is near.

**Contract page:**
- the ceiling bar (committed / invoiced / paid / remaining);
- the call-off orders;
- the stages;
- the addenda;
- the activity & task panel (reused);
- documents: contract PDF, addenda, the signed scan as an attachment.

**PDFs:**
- "Surat Perjanjian / Kontrak": parties, scope, ceiling, validity, price schedule, clauses, signatures, meterai box, verification QR;
- contract addendum (old → new);
- each call-off SPK refers to the contract number.

**Reports and dashboard:** a contract utilisation report (ceiling vs. committed / invoiced / paid, expiring soon), and contracts in the dashboard pipeline.

**Permissions:**
- `contracts.view`: sales for their own customers, plus everyone who sees all records;
- `contracts.manage`: admin, management;
- `contracts.approve` (activate, addendum, terminate): management, with app_admin as fallback.

### 3. Build phases (each starts only after a go-ahead)
| Phase | Content |
|---|---|
| **A** | Contract, ceiling control, call-off linking, contract addendum, contract page and PDF, activities. Covers framework contracts for every customer type. |
| **B** | Rate card: contract prices as defaults on call-offs; another price only through an addendum. |
| **C** | PROJECT contracts with stages: down payment, progress payments after each BAST, retention, stage invoices. |
| **D** | Construction services: PPh final 4(2) withholding rules and licence fields (NIB / SBU) on the company profile. Only after the tax adviser confirms the rates. |

### 4. Open questions for the developer
1. Does Warung Sahabat already hold a construction licence (NIB with a construction KBLI and an SBU)? Which qualification (it sets the PPh final rate)?
2. What down payment and retention percentages are usually agreed, and does the customer ask for a guarantee?
3. Should contracts with private customers really be exclusive, or is "preferred supplier" enough?
4. Which phase first? Recommendation: **A**, then **C** for projects, **B** when price lists are common, **D** after the tax adviser.

### 5. Decisions and status (2026-11-24)
**Answers from the developer:**
- **Licences:** no SBU yet (in process); there is an NIB for simple procurement of goods.
- **Down payment / retention:** usually 5–15 %, and they should be dynamic. They are now set per contract as payment stages.
- **Private customers:** they may have exclusive contracts.
- **Build order:** phase by phase, stopping when information is missing.

**Built:** phases **A, B and C** are live on the server (migrations `2026-11-24-6000xx`; backups `pre-contracts`, `pre-contract-prices`, `pre-contract-stages`). Menu: Sales → Kontrak.
- **A, framework contract:** with a budget ceiling.
  - Call-off orders come from the contract page ("Pesanan baru").
  - The ceiling is checked when an order is sent or approved.
  - Addenda change the ceiling and the end date.
  - Contract and addendum PDFs carry a verification QR.
  - The contract page has activities, tasks and files.
  - State-money rules: no exclusivity, procurement reference required, one fiscal year.
  - Orders placed close together get a splitting notice.
- **B, agreed prices:** call-off lines start at the agreed price and may not be above it. After activation the prices change only through an addendum.
- **C, project contracts:**
  - one project order, invoiced per stage: down payment (guarantee required with state money), progress payments after a stage BAST, retention after the maintenance period;
  - each stage invoice keeps the tax and the goods / service type of every line;
  - delivery notes are not used for stage invoices.

**Phase D waits for the SBU and the tax adviser:**
- construction-service withholding (PPh final 4(2): which rate, and how to tell construction lines apart);
- the NIB / SBU fields;
- blocking installation work without a valid SBU.

Until then, use project contracts for **goods (materials)**. Installation or building work should only be contracted once the SBU is issued.

### 6. Simplified and automated (2026-11-24)
The developer found the module over-engineered: the goal is that the store can make an agreement with **anyone**. Rebuilt the same day (migration `2026-11-24-700001`, backup `pre-contract-simplify`); contract `KTR/2026/11/0001` kept its stages, prices and order.

**One simple contract:**
- **Party:** customer (orders = proposals), vendor (supply agreement, orders = purchase orders, agreed purchase prices) or another party (rental, partnership; no orders).
- **Value / ceiling:** optional. Agreed prices and the payment schedule (down payment, progress, retention) are optional sections; there is no FRAMEWORK / PROJECT type any more (a schedule = the contract has stages).
- **Lifecycle:** draft → **approve** (management, KTR number) → print, sign, **upload the signed scan** = active (or "activate without scan" with a reason) → expired / completed / terminated. Value, end date and prices change by **one addendum form**; extending an expired contract reactivates it.
- The state-money rules (§1) stay, silently, for customer contracts only.

**Automations:**
- "Create contract" on an approved proposal, "Create supply contract" on a sent PO: party, value, validity and prices filled in, the order becomes the first order.
- New proposals / POs are linked to the party's single active contract automatically (can be unlinked); value and prices are checked when sent / approved.
- `php spark contracts:check` (daily, also lazily from the list / dashboard): expire, auto-complete fully invoiced and paid customer contracts, reminder tasks + notifications 30 days before the end and at 80 % / 100 % of the value.

Phase D (construction services) still waits for the SBU and the tax adviser.
