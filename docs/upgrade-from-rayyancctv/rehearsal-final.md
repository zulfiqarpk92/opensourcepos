# Final rehearsal: old and new app side by side (T44, T45)

26 Dec 2026. Both apps ran on copies of the same production dump (`ospos-2026-12-24-17-05-45.sql`, SHA-256 `8d574434...4c55d5`, checked).
The old app (`rayyancctv`, PHP 7.4) used `ospos_old`; the new one (PHP 8.2, built assets) used `ospos_new`. Production was not touched.

## Upgrade

| Step | Result |
|---|---|
| Preflight fixes on the copy | 2 receivings with supplier 0 set to none, 73 inventory rows with user 0 set to user 1 |
| Encryption key | old key put into the existing `encryption.key` line. A second line at the end of the file would not have been used |
| Migration through the login page | success in 1.6 seconds, no errors in the log |
| Row counts | equal, except settings, grants, permissions, modules, migrations and sessions, as expected |
| Mail and SMS secrets | **not testable**, they are empty in the dump |

The admin password of the dump is unknown. A throwaway password was set on these two copies only.

## Comparison

Ranges: November 2026, August 2026 and 1 January to 24 December 2026.

| Page | Result |
|---|---|
| Summary sales | same in all ranges, every cell |
| Installation | same in all ranges, every cell |
| Detailed receivings | same, except the profit of receivings 1060 and 1110 (**1**) |
| Daily summary: revenue, expenses | same |
| Daily summary: supplier payments | on the store page here, on the lab and x-ray pages in the old app (**2**) |
| Balance sheet | receivable, supplier payments, expenses and inventory same; cash, payable and net worth differ (**3**) |
| Customer ledger, 5 customers | same |
| Supplier ledger, 5 suppliers | same |
| Statements, the same 5 and 5 | closing balance equals the ledger here; the old statements did not show one (**4**) |
| Customer list, 524 customers | payments same; total and balance differ for 22 (**5**) |
| Supplier list, 73 suppliers | payments same; total and balance differ for 20 (**3**) |
| Labor balance | same, 3,000.00 (only one labor exists) |
| Stock of 10 items, and the stock total | same |
| Receipts 3864 (latest), 3830 (with bill discount), 3849 (return) | same lines, total and closing balance (**6**) |

1. The old app left the pack size out of the cost, so profit was too high: 4,686.50 instead of 3,350.00, and 5,719.30 instead of 700.00.
2. With no lab and x-ray category set, the old app sorted every supplier payment under lab and x-ray and showed 0.00 in the store report. So the store profit falls:
   for November from 381,528.53 to 72,128.53, for August from 1,611,410.49 to 877,810.49, and for 2026 from 9,499,223.35 to 1,252,700.51.
   `rehearsal-2.md` calls the store report equal to the fork. That is true for the fork's formula with supplier payments included, not for the page the fork shows.
3. Order discounts (36,344.59) no longer count as cash, and discounts on receivings (9,200.15) lower what is owed to suppliers.
   Net worth is 4,755,608.35, was 4,782,752.80.
4. The new statements have a running balance and list payments on their own date. The sale type and payment type filters are gone.
5. The old list did not agree with the old app's own ledger. For all 22 customers the new list equals the old ledger, for example 46,811.96 for customer 124,
   where the old list said 39,811.96. The sum of all balances is 1,408,379.50, was 1,411,875.09.
6. Two cash payments of one sale are shown as one line. "Ending Balance" is now "Previous Balance", and lines with zero are left out.

The Expenses Categories menu moved to the Office menu, as upstream does it. The old app gave nobody access to Labors; the new one gives it to the admin.

## Smoke test

On `ospos_new`, by script through the real forms and pages, plus a browser check at phone width. 116 of 116 checks passed.

- [x] Sale with line discount, part payment, sale date two days back, receipt
- [x] Payment from the customer list and from the payment dialog, edit of a completed sale, return, deletion; stock and balance right after each step
- [x] Receiving, new cost price, payment, edit, return with refund, deletion; stock and balance right after each step
- [x] Item with wholesale price, edit, delete, restore, stock and service filter, medical price fields, EAN-8 barcode on the print page, CSV with a repeated barcode refused
- [x] Customer without last name, supplier payment, labor payments, warranty claim, monthly expense, settings saved
- [x] Employee with only the sales grant: refused on 20 pages and 8 actions, nothing changed. Deleting a receiving needs `reports_receivings`
- [x] Phone width: menu, List and New entries, register and settings, no sideways scrolling

Not done: paper printing (only the barcode page was opened), sending mail or SMS, and a check of the screens by a person.
A CSV with a repeated item name but no barcode creates two items; only barcodes are compared, as upstream does it. Supplier currency was dropped from the port (T21).

## For the go-live

- Run `npm run build` when deploying, otherwise pages have no scripts.
- Rotate the encryption key after the cutover and enter the mail and SMS secrets again. The old key is in the published `rayyancctv` branch.
- Set up a scheduled `mysqldump`. The old Backup button is gone.

## Data to clean up

| What | Rows |
|---|---|
| Supplier payments for deleted receivings (59, 72, 664) | 3 |
| Supplier payments booked on another supplier's receiving | 2 |
| Sales whose payments do not match the total (286, 695, 2134, 2707, 2808, 2905, 3040) | 7 |
| Receivings without a supplier, 17,800.00 in total, shown as still owed | 5 |
