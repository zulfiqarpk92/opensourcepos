# Verification: checks and parity audit (T43)

Run on 26 Dec 2026 in the dev container (PHP 8.2.37, MariaDB 10.6) on branch `rayyancctv-ci4`, compared with `origin/master` at `4e2ae97d6`.

## Automated checks

| Check | Result |
|---|---|
| Full test suite | 6094 tests, 0 failures, 0 errors (baseline: 5442 tests, 0 failures). One PHPUnit deprecation notice |
| `tests/LanguageFilesTest.php` | 4970 tests, 0 failures |
| `php -l` on the 689 changed PHP files | no syntax errors |
| php-cs-fixer, dry run | **not clean**, see below |
| `php spark routes` | all new pages and actions listed; every new action that changes data is POST only |
| `PORT_CHECKLIST.md` | 0 `todo` rows, all 44 fork commits mapped |
| `cleanup_db`, `restore_db` in `app`, `public`, `tests`, `tools` | none |
| Injected asset tags (`resources/...-<hash>`) in committed views | none |
| Fork's encryption key in the branch | not in any file or commit. Its first 12 of 64 characters are in two older commits of `tasks/todo.md` and were removed later |

**php-cs-fixer.** It would change 267 of 651 files. The rule set also reformats old code, and `AGENTS.md` forbids whole-file fixes. On lines this branch added,
all but 62 findings are column alignment, mostly in language files. The 62 are missing trailing commas, blank lines, `==` next to older `==`, and similar.
None changes behaviour. Test files are not run through the fixer, because it renames the test methods.

CI on GitHub did not run: the account is locked for billing. All results here are local.

## Report routes also answer POST

The new report routes use `$routes->add()`, as all other reports do, so they answer every verb. They only read data.

## Language keys

| Fork keys | Here |
|---|---|
| `common_total_payment`, `common_init_balance`, `common_balance` | `Suppliers.payments` and the customer list columns, `Common.init_balance`, `Common.balance` |
| `config_receiving_calculate_new_price`, `_lab_category`, `_xray_category`, `_medical_pricing`, `_medical_pricing_tooltip` | same names in `Config` |
| `items_has_stock`, `_non_stock`, `_wholesale_price` | same names in `Items` |
| `labors_*`, `warranties_*`, `module_labors*`, `module_warranties*` | same names in `Labors`, `Warranties`, `Module` |
| `labors_total`, `labors_balance`, `receivings_balance` | `Common.total`, `Common.balance` |
| `receivings_takings`, `_no_receivings_to_display`, `_payment_type`, `_add_payment` | same names in `Receivings` |
| `reports_customers_statement`, `reports_suppliers_statement` | `Reports.customer_statement`, `Reports.supplier_statement` |
| `reports_stock_type`, `_balance_sheet`, `_installation`, `_installation_amount`, `_receipt_id`, `_mobile_number`, `_spayments`, `_monthly`, `_summary_daily_*` | same names in `Reports` |
| `reports_cost`, `reports_cost_price` | "Cost" and "Cost Price", as in the fork |
| `discount`, `after_discount` | `Sales.product_discount`, `Sales.bill_discount`, `Sales.after_discount` |
| `labors_date`, `labors_none_selected`, `warranties_none_selected`, `warranties_start_typing_*` | dropped, the fork never used them |
| `warranties_lookup_open` | dropped, the claim form shows the open claim's own message |

Kept in the upstream wording: First Name (fork: Name), Total Spent (Total Amount), Supplier (Product Supplier), Amount Due (Total), Amount Tendered (Payment),
Change Due (Balance), Type (Payment Type), Unit price (Retail Price) in one error text.

## Controller actions

| Fork | Here |
|---|---|
| Config `cleanup_db`, `restore_db` | dropped on purpose |
| Config `backup_db` | not ported, upstream removed it. **Open decision for the owner:** use a scheduled `mysqldump` |
| Customers `add_payment` | `getAddPayment`, `postAddPayment`; one sale or spread over all unpaid sales |
| Suppliers `add_payment`, `removepayment` | `getAddPayment`, `postAddPayment`, `postDeletePayment` |
| Items: filters, wholesale, `undelete` | `getSearch`, `postSave`, `postRestore` |
| Labors `save`, `delete`, `add_payment`, `remove_payment`, `ajax_check_email` | `postSave`, `postDelete`, `postAddPayment`, `postRemovePayment`, `postCheckEmail` |
| Labors `suggest_search`, `csv`; Warranties `suggest_search` | not ported, nothing called them |
| Login migration error text | already in upstream `Login::migrate` |
| Receivings `manage`, `get_row`, `search`, `set_receiving_date`, `editdetail`, `addpayment` | `getManage`, `getRow`, `getSearch`, `postSetReceivingDate`, `postEdit`, `postAddPayment` |
| Receivings `index2`, `get_cart`, `update_cart` | not ported, merged into the one register (T22) |
| Reports: balance sheet, ledgers, statements, daily summary, installation | `balanceSheet`, `customerLedger`, `supplierLedger`, `customerStatement`, `supplierStatement`, `summaryDaily`, `summaryInstallation` |
| Sales `set_sale_date`, `editdetail`, `addpayment` | `postSetSaleDate`, `postEdit`, `getPayments` with `postSavePayment` and `postRemovePayment` |
| Sales `change_mode` | `postChangeMode`; the cart is emptied only when return mode starts or ends, so a quote can still become a sale |
| Warranties `save`, `delete`, `lookup_serial` | `postSave`, `postDelete`, `getLookupSerial` |

## Found late and fixed

- The date picker turned afternoon times into morning times.
- The customer list had no Payment and Balance columns, and one payment could not be spread over several unpaid sales.
- In return mode, picking an item loaded an old sale with the same number. This came from upstream, and the fork did not have it.
- The List and New menu followed the browser's language instead of the shop's.
- Two payments for one customer at the same moment could both be booked against the same debt. Reproduced in 16 of 25 rounds before the fix and in none of 50 after it.
- Smaller gaps in stock reset, starting balances, stock location checks, item search and supplier categories (see the commits of 26 Dec 2026).

## Known upstream problems, not changed

- The barcode sheet links its font style sheet with a broken address. The barcodes are drawn as images and still print.
- An employee with only the `expenses` grant is refused on the expenses page.
