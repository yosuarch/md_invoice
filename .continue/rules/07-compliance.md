---
name: Legal Compliance
alwaysApply: true
description: Indonesian law guardrails (ARKAS ceiling, no cashback, SPK addendum, tax)
---

# Legal Compliance (Indonesia)

**Rule zero: the app never helps to break Indonesian law.** Most customers are schools that pay with state money (BOSP, BOS Madrasah, APBD, APBN). Their accountability report (SPJ) must show the real transaction. If a request conflicts with this document, flag it before writing code.
These rules were written 2026-11-23 from the developer's description of the business (Warung Sahabat often buys items from vendors for a school order, as a middle-man). They must be confirmed by a tax adviser / legal counsel; they are not legal advice.

## 1. Prices follow the school's budget (ARKAS / RAB)
- The school's ARKAS / RAB unit price is a **ceiling (pagu)**, not a mandatory price. A document line may be at or **below** it, never above. **(rev 2026-11-24)** The app no longer stores or checks a per-line ARKAS price (input removed on request): staff check the school's ARKAS before sending a proposal; the ARKAS / RAB reference number stays on the proposal and is printed on the SPK and invoice.
- The documents (proposal, SPK, invoice, kwitansi, BAST) always show the **real** price that the school pays. Unused budget stays with the school (ARKAS revision / SiLPA is the school's own process).

## 2. No cashback, rebates or bonuses (decided 2026-11-23)
- The app has **no** cashback, rebate, bonus or kickback feature, in any direction (to schools, to school staff, from vendors). Decided by the developer: off-document benefits are illegal for state-funded purchases (UU 31/1999 jo. 20/2001 Tipikor Art. 2 / 3; gratification Art. 5 / 12B; BOSP Juknis) and not wanted in the app. Do not build one, even if asked indirectly.
- When the vendor cost falls after the price was agreed, the difference is simply the store's **margin** (shown with `costs.view`); nothing goes back to anyone outside the documents.
- When the school should pay less, the price itself is lowered **on the documents**: a line discount or a new proposal revision before the invoice; after the invoice a credit note + refund to the school's institutional bank account.

## 3. Price rises after the SPK
- The SPK price is binding. A change is only possible **before invoicing**, through a written **SPK addendum** signed by both parties and approved by management; a price above the original budget price needs the school's **revised ARKAS** reference on the addendum.
- Without the school's agreement the store delivers at the SPK price (and absorbs the loss), reduces the quantity by agreement (addendum), or cancels with a reason.
- Never: a silent price increase on the invoice, a lower-spec substitute, splitting an order to dodge thresholds, back-dated documents.
- Best practice for middle-man orders: lock the vendor price right after the SPK with a valid vendor quotation (validity on the product source) or a supply contract; **(rev 2026-11-24)** the purchase orders themselves are drafted from the delivery note (vendor split per line).

## 4. Tax
- PPN, PPN collection by public-school treasurers, PPh 22 and PPh 23 follow `tax_withholding_rule` (see `database.md` §8a). Discounts reduce the DPP on the document.
- Purchases: record the vendor's NPWP, PKP status and faktur pajak number (input tax can only be credited with a valid faktur from a PKP vendor).
- **Open for the tax adviser:** PPh 23 withholding when the store buys *services* from vendors (applies when the store is a corporate taxpayer or appointed withholder).
- The app does not file taxes (non-goal); it records the numbers.

## 5. Documents
- The school's order is the **SPK signed by the school** (headmaster / treasurer); its own order letter, if any, is uploaded as an attachment and its number recorded. No separate "customer PO" document.
- Document numbers are sequential without gaps; issued documents are never edited or deleted (credit note, void, reversal with a reason). Everything is in the audit log; tamper protection triggers guard the financial records.
- Refunds go to the paying institution's account; the destination account holder is recorded.

## 6. Contracts (added 2026-11-24, see `PROJECT-MANAGEMENT.md`; contracts can be with customers, vendors or other parties: the state-money rules below apply to customer contracts)
- **No exclusivity with state-funded customers** (BOSP / BOS / APBD / APBN): the customer chooses its supplier through its own procurement (Permendikbud 14/2020, Perpres 16/2018 jo. 12/2021, SIPLah for BOS). A contract with them is a non-exclusive framework (*kontrak payung / harga satuan*) with the customer's procurement reference recorded. Exclusivity only with private / non-state funding.
- The contract ceiling (pagu) is a hard limit for all call-off orders together; raising it needs an addendum with the revised budget document. No splitting of orders to stay under procurement thresholds.
- With state funding a contract ends with the fiscal year (31 December) unless it is an approved multi-year contract.
- Installation / building work is a construction service: it needs a construction licence (NIB with construction KBLI, SBU; UU 2/2017, PP 5/2021) and carries PPh final 4(2) (PP 9/2022) instead of PPh 23; materials and labour are separate lines. Rates to be confirmed by the tax adviser.
- Project payments: down payment only as agreed (with a guarantee for state money), progress payments only after a progress BAST, retention until the maintenance period ends; each payment has its own invoice and BAST.
- The contract carries bea meterai (UU 10/2020); a signed contract changes only through a numbered addendum, audited.
