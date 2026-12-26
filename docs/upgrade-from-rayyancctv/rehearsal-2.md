# Rehearsal 2: reports

Figures of the new reports on `ospos_rehearsal` (the production copy of `rehearsal-1.md`), compared with the fork's formulas on the same data.
Amounts are in the shop currency. All new reports only read.

## Daily summary, store (T33)

"Fork" is the fork's formula with supplier payments included. The fork's own store page shows 0.00 supplier payments on this data, see `rehearsal-final.md`.

Sale type "Completed Sales and Returns", all locations. The lab and x-ray settings are empty on this copy, so only the store report has data.

| Range | Days | Revenue | Expenses | Supplier payments | Monthly expenses | Profit | Fork |
|---|---|---|---|---|---|---|---|
| 2026-11-01 to 2026-11-30 | 24 | 435,528.53 | 54,000.00 | 309,400.00 | 0.00 | 72,128.53 | equal |
| 2026-07-01 to 2026-09-30 | 82 | 4,193,548.50 | 314,860.00 | 2,423,019.84 | 0.00 | 1,455,668.66 | equal |
| 2022-02-01 to 2023-02-28 | 340 | 7,388,922.08 | 1,003,281.00 | 5,820,546.30 | 104,310.00 | 460,784.78 | equal |
| 2020-01-01 to 2026-12-31 | 1773 | 60,287,197.71 | 4,633,736.00 | 51,871,297.42 | 104,310.00 | 3,677,854.29 | 0.01 lower |

The 0.01 comes from rounding percent discounts per line, as the register and the receipts do.

## Balance sheet (T34)

| Line | Here | Fork | Difference |
|---|---|---|---|
| Investments | 0.00 | 0.00 | |
| Cash or Equivalent | 58,860,902.81 | 58,897,247.40 | 36,344.59: the fork counts order discounts as cash |
| Account Receivable | 1,431,475.90 | 1,431,475.90 | |
| Supplier Payments | 51,871,297.42 | 51,871,297.42 | |
| Account Payable | 1,668,445.92 | 1,677,646.06 | 9,200.14: the fork ignores discounts on receivings |
| Expenses | 4,738,046.00 | 4,738,046.00 | |
| Cash in Hand | 2,251,559.39 | 2,287,903.98 | 36,344.59, as above |
| Inventory | 2,741,018.98 | 2,741,018.98 | |
| Net Worth | 4,755,608.35 | 4,782,752.80 | -36,344.59 and +9,200.14, as above |

Five receivings without a supplier (17,800.00) have no payment, so they count as payable although they were probably paid in cash.

## Customer ledger (T37)

For all 542 customers the ledger of 2025 (645 entries) has the opening and closing balance of `Customer::get_closing_balance()` at those dates, and the age
columns add up to the closing balance. Totals over all customers, equal to the fork's ledger formulas:

| As of | Sales | Payments |
|---|---|---|
| 2024-12-31 | 37,482,402.86 | 35,912,312.88 |
| 2025-12-31 | 48,239,714.50 | 45,616,721.79 |
| 2026-12-31 | 58,155,021.41 | 56,746,641.91 |

Payments count on their own recorded date, as in the fork. Seven payments are real advances, made days before the sale. Another 68 are dated the day before their
sale only because the old server recorded payment times up to 10 hours early until September 2024. The balance is right from the day of the sale on.

Differences from the fork: on the same day sales come before payments, sale comments are shown, and the last age columns are "61-90" and "over 90" days.

## Supplier ledger (T38)

For all 78 suppliers the ledger of 2025 (242 entries) has the opening and closing balance of the supplier form at those dates.

| Supplier, 2026-07-01 to 2026-12-26 | Opening | Closing | Fork ledger |
|---|---|---|---|
| 2 | 811,602.27 | 1,494,614.62 | equal |
| 509 | 32,479.14 | 20,479.14 | equal |
| 12 | 154,112.64 | 154,112.64 | equal |

Five payments (40,224.00) point to a receiving of another supplier (2) or to a deleted receiving (3). They count for the supplier who was paid, as in the fork.

## Customer and supplier statements (T35, T36)

The statements use the data of the ledgers above, so the comparison there covers them. They keep the fork's columns but not its balances, which were not a running
balance: "Previous" shrank when a customer paid later, an order discount counted as still owed, the grand balance was empty when nothing was due in the range, and a
receiving with two payments counted twice. Payments have their own rows on their own date. The sale type and payment type filters are gone, because a filtered
statement has no meaningful balance.

## Installation & maintenance report (T39)

| Range | Sales | Amount | Fork |
|---|---|---|---|
| 2026-11-01 to 2026-11-30 | 16 | 35,800.00 | equal |
| 2026-07-01 to 2026-09-30 | 68 | 243,430.00 | equal |
| 2020-01-01 to 2026-12-31 | 834 | 3,359,699.98 | equal |

The queries of T33, T34 and T37 to T39 also run with `ONLY_FULL_GROUP_BY`.

## Notes from the review before Checkpoint 7

- A returned receiving line with a fixed discount counted the discount twice (100 less 10 was 90 when bought and -110 when returned). Fixed in the register, the reports and the
  supplier balance. No stored return has such a discount, so no figure above changes.
- The daily summary leaves out cash rounding, as the fork's did. This only matters if the shop starts to round cash; it has the same number of decimals for cash and other payments and no
  rounding rows.
