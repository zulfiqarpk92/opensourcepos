# Port checklist: `rayyancctv` → `rayyancctv-ci4`

## Baseline (Task 2)

- Environment: `docker-compose.dev.yml`, PHP 8.2.37 in `ospos_dev`, MariaDB 10.6
- Host PHP 8.5.8 was not used (too old for master constraints)
- Test DB: `ospos_test` (`.env.example` / `phpunit.xml.dist`; AGENTS.md also mentions `ospos_tests`)
- Command: `php -d memory_limit=512M vendor/bin/phpunit --no-coverage` inside the PHP container
- Result: **Tests: 5442, Assertions: 8588, Failures: 0, Errors: 0, Skipped: 0, PHPUnit Deprecations: 1**
- Full output: `../baseline-tests.txt`
- Note: container default `memory_limit=128M` exhausted during PDF tests; baseline used 512M. `--no-coverage` matches CI.

## Production dump (Task 10)

- 24 Dec 2026 rehearsal used `ospos-2026-12-24-17-05-45.sql`.
- The earlier `ospos-2026-12-23-09-51-52.sql` file was a stand-in and is not the source of the recorded counts.
- Task 44 should use the same production dump.
- Details: `docs/upgrade-from-rayyancctv/rehearsal-1.md`

## Source files

One row per file from `git diff --name-only b4fadbf84 rayyancctv -- . ':!public/dist' ':!composer.lock'`.

| source file | target file(s) | task | status (todo/ported/dropped) | notes |
|---|---|---|---|---|
| `.gitignore` | (none) | T3 | dropped | Fork un-ignored public/dist; master builds assets with npm run build |
| `.vscode/launch.json` | (none) | T3 | dropped | Plan decision 8: .vscode/ is not ported |
| `application/config/app.php` | (none) | T3 | dropped | Plan decision 8: empty file |
| `application/config/autoload.php` | app/Controllers/Labors.php; app/Controllers/Warranties.php | T28, T30 | done | CI4 loads models with model(); Labor/Warranty autoload maps to module tasks |
| `application/config/config.php` | (none) | T3 | dropped | Plan decision 8: hard-coded encryption key; never commit |
| `application/config/database.php` | (none) | T3 | dropped | Plan decision 8 |
| `application/config/hooks.php` | (none) | T3 | dropped | Plan decision 8 |
| `application/config/migration.php` | app/Libraries/MY_Migration.php | T5 | ported | CI3 migration_version 20260831000000 is clamped in T5 |
| `application/config/routes.php` | app/Config/Routes.php | T32, T39 | done | Specific report routes before catch-alls |
| `application/controllers/Config.php` | app/Controllers/Config.php | T11 | ported | Settings; cleanup_db/restore_db dropped. backup_db is not ported either: upstream removed it for CI4, so back up with a scheduled `mysqldump` (open decision for the owner) |
| `application/controllers/Customers.php` | app/Controllers/Customers.php | T18, T19 | ported | Customer payments, opening balance, and closing balance |
| `application/controllers/Expenses.php` | app/Controllers/Expenses.php | T27 | done | Monthly expense flag |
| `application/controllers/Items.php` | app/Controllers/Items.php | T12, T13, T14, T15 | ported | T12 dropped: master already rejects a repeated CSV barcode. T13 wholesale save/import done. T14 medical pricing save done. T15 product/service filters and postRestore done |
| `application/controllers/Labors.php` | app/Controllers/Labors.php | T29 | done | Labors controller |
| `application/controllers/Login.php` | app/Controllers/Login.php | T9 | dropped | Master already shows a failed migration on the login page (`Login::migrate`) |
| `application/controllers/Receivings.php` | app/Controllers/Receivings.php | T20, T21, T22, T23 | ported | List, search, save, edit, date, delete and payments |
| `application/controllers/Reports.php` | app/Controllers/Reports.php | T32, T33, T34, T35, T36, T37, T38, T39 | done | Report endpoints |
| `application/controllers/Sales.php` | app/Controllers/Sales.php | T12, T24, T25, T26, T27 | done | T12 dropped: returning a sale already keeps the original invoice number. T24 edit sale and sale date done. T25 bill discount done. T26 receipt balance done. T27 payment dialog and wholesale done |
| `application/controllers/Secure_Controller.php` | app/Controllers/Secure_Controller.php | T41 | done | List/New sub-menu |
| `application/controllers/Suppliers.php` | app/Controllers/Suppliers.php | T16, T17 | ported | Supplier payments, opening/outstanding balance, purchase history, lab/x-ray category |
| `application/controllers/Warranties.php` | app/Controllers/Warranties.php | T31 | done | Warranties controller |
| `application/helpers/locale_helper.php` | app/Helpers/locale_helper.php | T11 | ported | Asia/Karachi already on master; cash-only payments added |
| `application/helpers/tabular_helper.php` | app/Helpers/tabular_helper.php | T13, T15, T16, T17, T18, T20, T29, T31 | done | T13 items wholesale column done. T15 hid barcode/tax/image by default. T16 supplier add-payment action done. T18 customer list shows total, payments and balance, all sortable (balance is the closing balance, not the fork's formula). T17 supplier purchase/payment/balance columns done. T18 customer add-payment action done. T20 receivings columns done. T29 labors done. T31 warranties done |
| `application/language/en-GB/common_lang.php` | app/Language/en-GB/Common.php | T4, T16, T17 | ported | T16 total stub added. T17 starting balance and balance stubs added |
| `application/language/en-GB/items_lang.php` | app/Language/en-GB/Items.php | T4, T13, T15 | ported | T13 wholesale stub added. T15 product/service and restore stubs added |
| `application/language/en-GB/reports_lang.php` | app/Language/en-GB/Reports.php | T4, T32 | done | `stock_type` is empty in en-GB and falls back to English |
| `application/language/en-US/common_lang.php` | app/Language/en/Common.php | T16, T17, T19 | ported | T16 total label added. T17 starting balance and balance labels added. T19 reuses those labels on the customer form |
| `application/language/en-US/config_lang.php` | app/Language/en/Config.php | T11 | ported | Settings labels |
| `application/language/en-US/items_lang.php` | app/Language/en/Items.php | T13, T14, T15 | ported | T13 wholesale labels done. T14 medical pricing labels done. T15 product/service and restore labels done |
| `application/language/en-US/labors_lang.php` | app/Language/en/Labors.php | T28 | done | Labors catalog |
| `application/language/en-US/module_lang.php` | app/Language/en/Module.php | T28, T30 | done | Labors and Warranties names done |
| `application/language/en-US/receivings_lang.php` | app/Language/en/Receivings.php | T20, T23 | ported | List and payment labels |
| `application/language/en-US/reports_lang.php` | app/Language/en/Reports.php | T32, T33, T34, T35, T36, T39 | done | New report titles |
| `application/language/en-US/sales_lang.php` | app/Language/en/Sales.php | T25, T26 | done | Discount and receipt labels; upstream labels kept |
| `application/language/en-US/suppliers_lang.php` | app/Language/en/Suppliers.php | T16, T17 | ported | Supplier payment, purchase, and outstanding-balance labels |
| `application/language/en-US/warranties_lang.php` | app/Language/en/Warranties.php | T30 | done | Warranties catalog |
| `application/libraries/Receiving_lib.php` | app/Libraries/Receiving_lib.php | T21, T22 | ported | Receiving save, edit and date |
| `application/libraries/Sale_lib.php` | app/Libraries/Sale_lib.php | T24, T25 | done | T24 sale edit. Fixed line discount counts once per line. T25 bill discount amount and limit |
| `application/migrations/20200920000000_supplier_payment.php` | app/Database/Migrations/20261218000001_RayyanSupplierPayments.php | T7 | ported | CI3 version clamped by T5 |
| `application/migrations/20201128000000_wholesale.php` | app/Database/Migrations/20261218000002_RayyanSharedColumns.php | T8 | ported | Wholesale/shared columns |
| `application/migrations/20201206000000_montly_expense.php` | app/Database/Migrations/20261218000002_RayyanSharedColumns.php | T8 | ported | Monthly expense column |
| `application/migrations/20201212000000_init_balance.php` | app/Database/Migrations/20261218000002_RayyanSharedColumns.php | T8 | ported | Opening balance columns |
| `application/migrations/20210130000000_labors.php` | app/Database/Migrations/20261218000003_RayyanLabors.php | T28 | done | Labors schema |
| `application/migrations/20260831000000_warranties.php` | app/Database/Migrations/20261218000004_RayyanWarranties.php | T30 | done | Production CI3 version clamped by T5 |
| `application/migrations/sqlscripts/3.3.2_init_balance.sql` | app/Database/Migrations/20261218000002_RayyanSharedColumns.php | T8 | ported | Opening balances |
| `application/migrations/sqlscripts/3.3.2_labors.sql` | app/Database/Migrations/20261218000003_RayyanLabors.php | T28 | done | Labors tables |
| `application/migrations/sqlscripts/3.3.2_montly_expense.sql` | app/Database/Migrations/20261218000002_RayyanSharedColumns.php | T8 | ported | is_monthly column |
| `application/migrations/sqlscripts/3.3.2_supplierpayment.sql` | app/Database/Migrations/20261218000001_RayyanSupplierPayments.php | T7 | ported | Source SQL missing comma between KEY lines; CI4 migration adds both keys |
| `application/migrations/sqlscripts/3.3.2_warranties.sql` | app/Database/Migrations/20261218000004_RayyanWarranties.php | T30 | done | Warranties table |
| `application/migrations/sqlscripts/3.3.2_wholesale.sql` | app/Database/Migrations/20210421000000_RayyanSupplierCategoryToInt.php; app/Database/Migrations/20261218000002_RayyanSharedColumns.php | T6, T8 | ported | T6 converted text categories; T8 added remaining columns; category VARCHAR and modules.active dropped |
| `application/models/Customer.php` | app/Models/Customer.php | T18, T19 | ported | T18 payments live on Sale. T19 `get_closing_balance` uses Sale totals and applied payments |
| `application/models/Expense.php` | app/Models/Expense.php | T27 | done | Monthly flag |
| `application/models/Inventory.php` | app/Models/Inventory.php | T21 | ported | source/source_id |
| `application/models/Item.php` | app/Models/Item.php | T13, T14, T15, T21 | ported | T13 wholesale done. T14 medical fields allowed. T15 product/service search and undelete_list done. T21 receiving cost done |
| `application/models/Labor.php` | app/Models/Labor.php | T28 | done | Labors model |
| `application/models/Person.php` | app/Models/Person.php | T28 | dropped | Docblock-only change; port only if master still differs |
| `application/models/Receiving.php` | app/Models/Receiving.php | T17, T20, T21, T22, T23, T40 | done | T17 purchase-history and supplier purchase totals live here. T20 list search and T21 save, T22 edit, T23 delete done. T40 totals done |
| `application/models/Sale.php` | app/Models/Sale.php | T12, T18, T19, T24, T25, T26 | done | T12 dropped: master already keeps the original invoice on return. T18 customer sale payments done, including one amount spread over all unpaid sales. T19 customer sales and applied-payment totals done. T24 sale edit done. T25 discount payments counted. T26 receipt balance done. T27 payment dialog done |
| `application/models/Supplier.php` | app/Models/Supplier.php; app/Models/Supplier_payment.php | T6, T7, T16, T17 | ported | T6 lab/x-ray category helpers; T7 payment table/model; T16 payment screens; T17 opening balance field |
| `application/models/Warranty.php` | app/Models/Warranty.php | T30 | done | Warranties model |
| `application/models/reports/Cash_in_hand.php` | app/Models/Reports/Cash_in_hand.php | T34 | done | Balance sheet / cash in hand |
| `application/models/reports/Detailed_installation.php` | app/Models/Reports/Detailed_installation.php | T39 | done | Installation report |
| `application/models/reports/Detailed_receivings.php` | app/Models/Reports/Detailed_receivings.php | T40 | done | Receiving quantity grouping |
| `application/models/reports/Ledger_customer.php` | app/Models/Reports/Ledger_customer.php | T37 | done | Customer ledger |
| `application/models/reports/Ledger_supplier.php` | app/Models/Reports/Ledger_supplier.php | T38 | done | Supplier ledger |
| `application/models/reports/Specific_customer.php` | app/Models/Reports/Specific_customer.php | T35 | done | Customer statement; keep existing specific-customer report |
| `application/models/reports/Specific_supplier.php` | app/Models/Reports/Specific_supplier.php | T36 | done | Supplier statement; keep existing specific-supplier report |
| `application/models/reports/Summary_daily.php` | app/Models/Reports/Summary_daily.php | T33 | done | Daily summary store/lab/x-ray |
| `application/models/reports/Summary_report.php` | app/Models/Reports/Summary_report.php | T15, T32 | done | stock_type filter on the item and category summaries |
| `application/views/barcodes/Ean8.php` | (none) | T45 | dropped | Plan decision 8: master uses picqer; EAN-8 checked in T45 |
| `application/views/configs/general_config.php` | app/Views/configs/general_config.php | T11 | ported | Medical pricing and lab/x-ray settings |
| `application/views/configs/locale_config.php` | app/Views/configs/locale_config.php | T11 | ported | Cash-only payments; Asia/Karachi already on master |
| `application/views/customers/add_payment.php` | app/Views/customers/add_payment.php | T18 | ported | Customer payment dialog lists unpaid sales; one amount goes to all of them, oldest first, or to a chosen sale |
| `application/views/customers/form.php` | app/Views/customers/form.php | T18, T19 | ported | Payments tab, opening balance field, and closing balance |
| `application/views/expenses/form.php` | app/Views/expenses/form.php | T27 | done | Monthly flag |
| `application/views/items/form.php` | app/Views/items/form.php | T13, T14 | ported | Wholesale and medical pricing fields; wholesale stays visible when medical pricing is on |
| `application/views/items/form_bulk.php` | app/Views/items/form_bulk.php | T13 | ported | Bulk wholesale price |
| `application/views/labors/add_payment.php` | app/Views/labors/add_payment.php | T29 | done | Labor payment dialog |
| `application/views/labors/form.php` | app/Views/labors/form.php | T29 | done | Labor form |
| `application/views/login.php` | app/Views/login.php | T41 | dropped | Login page already works on phones |
| `application/views/partial/bootstrap_tables_locale.php` | app/Views/partial/bootstrap_tables_locale.php | T28 | done | Labors table locale |
| `application/views/partial/datepicker_locale.php` | app/Views/partial/datepicker_locale.php | T42 | done | Sale/receiving date picker |
| `application/views/partial/daterangepicker.php` | app/Views/partial/daterangepicker.php | T32 | done | Current-month default |
| `application/views/partial/footer.php` | app/Views/partial/footer.php | T41 | done | Mobile layout |
| `application/views/partial/header.php` | app/Views/partial/header.php | T41, T42 | done | T41 sub-menu and viewport done. T42 needs no header change |
| `application/views/partial/print_receipt.php` | app/Views/partial/print_receipt.php | T26 | done | Hides the table toolbar when printing |
| `application/views/people/form_basic_info.php` | app/Views/people/form_basic_info.php | T19, T28 | done | The fork hid the last name. Here it stays visible but is optional, because 531 of 542 customers have none |
| `application/views/people/manage.php` | app/Views/people/manage.php | T16, T18, T29 | done | T16 supplier and T18 customer add-payment actions are in tabular_helper. T29 labor list columns done |
| `application/views/receivings/add_payment.php` | app/Views/receivings/add_payment.php | T23 | ported | Receiving payment dialog |
| `application/views/receivings/form.php` | app/Views/receivings/form.php | T20, T22 | ported | Master already has the date picker; T22 payment type field done |
| `application/views/receivings/manage.php` | app/Views/receivings/manage.php | T20 | ported | Receivings manage page; full-edit (T22) and add-payment (T23) columns done |
| `application/views/receivings/receipt.php` | app/Views/receivings/receipt.php | T21 | ported | Link to the receivings list |
| `application/views/receivings/receiving.php` | app/Views/receivings/receiving.php | T20, T22, T41 | done | T20 list button and T22 date and edit notice done. T41 mobile layout done |
| `application/views/receivings/receiving_new.php` | app/Views/receivings/receiving.php | T22 | ported | Not added as a second view: its Vue draft adds nothing over receiving.php |
| `application/views/reports/balance_sheet.php` | app/Views/reports/balance_sheet.php | T34 | done | Balance sheet view |
| `application/views/reports/customer_details.php` | app/Views/reports/customer_details.php | T35 | done | Customer statement view |
| `application/views/reports/date_input.php` | app/Views/reports/date_input.php | T32 | done | Current-month default |
| `application/views/reports/ledger.php` | app/Views/reports/ledger.php | T37, T38 | done | Shared ledger view |
| `application/views/reports/listing.php` | app/Views/reports/listing.php | T32, T33, T34, T35, T36, T37, T38, T39 | done | Report menu links |
| `application/views/reports/supplier_details.php` | app/Views/reports/supplier_details.php | T36 | done | Supplier statement view |
| `application/views/reports/tabular.php` | app/Views/reports/tabular.php | T33, T39 | done | Tabular report rendering |
| `application/views/sales/add_payment.php` | app/Views/sales/add_payment.php | T27 | done | Add and remove payments of a completed sale |
| `application/views/sales/form.php` | app/Views/sales/form.php | T25 | done | Bill discount offered as payment type (from `Sales::getEdit()`). Payment amounts stay read-only here; correct them in the payment dialog (T27) or with Edit sale (T24) |
| `application/views/sales/receipt.php` | app/Views/sales/receipt.php | T26 | done | Button markup already fixed in master |
| `application/views/sales/receipt_default.php` | app/Views/sales/receipt_default.php | T26 | done | Discount columns, bill discount, customer balances |
| `application/views/sales/register.php` | app/Views/sales/register.php | T24, T25, T27, T41 | done | T24 edit sale and date, T25 bill discount done. T27 wholesale is in `Sales.php`. T41 mobile layout done |
| `application/views/suppliers/add_payment.php` | app/Views/suppliers/add_payment.php | T16 | ported | Supplier payment dialog |
| `application/views/suppliers/form.php` | app/Views/suppliers/form.php | T16, T17 | ported | Payments, opening/outstanding balance, purchase history, lab/x-ray category |
| `application/views/warranties/form.php` | app/Views/warranties/form.php | T31 | done | Warranty form |
| `application/views/warranties/manage.php` | app/Views/warranties/manage.php | T31 | done | Warranty list |
| `bower.json` | (none) | T3 | dropped | Plan decision 8 |
| `database/AddSupplierPaymentTable.sql` | (none) | T7 | dropped | Plan decision 8; table created by T7 migration |
| `public/css/login.css` | CSS sources used by npm run build | T41 | dropped | Hand-written CSS; not public/dist |
| `public/css/ospos.css` | CSS sources used by npm run build | T41 | done | Hand-written CSS; not public/dist |
| `public/css/register.css` | CSS sources used by npm run build | T41 | done | Hand-written CSS; not public/dist |
| `public/css/reports.css` | CSS sources used by npm run build | T35, T41 | done | T35 statement and ledger CSS done; not public/dist |
| `public/images/menubar/labors.png` | public/images/menubar/labors.svg | T29 | done | Master loads SVG icons |
| `public/images/menubar/warranties.png` | public/images/menubar/warranties.svg | T31 | done | Master loads SVG icons |
| `public/index.php` | (none) | T3 | dropped | Plan decision 8: dotenv loader, dump() helper, ENVIRONMENT=development default |
| `public/license/LICENSE` | (none) | T3 | dropped | Plan decision 8 |

## Source commits

One row per commit from `git log --reverse --oneline b4fadbf84..rayyancctv`.

| commit | subject | task | status (todo/ported/dropped) | notes |
|---|---|---|---|---|
| `bebc4eba6` | Load the dotenv file from the correct path in CodeIgniter hooks. | T3 | dropped | dotenv hook path; CI4 uses .env |
| `3ea10d5ed` | Prevent duplicate rows on item import and group receiving report details correctly. | T12, T40 | done | T12 dropped: master already refuses a repeated CSV barcode. T40 details have one row per line |
| `48d806798` | Add a receivings manage list and fix saving edits from that screen. | T20 | ported | Receivings manage list |
| `0f287faee` | Add a cash-in-hand report and supplier installment payments so outstanding balances can be tracked. | T16, T34 | done | T16 supplier payment screens done. T34 balance sheet done. Also touched dropped config/index files |
| `e418d3089` | Fix returning items so receiving quantities are not reduced twice. | T21 | ported | Receiving returns reduce stock once |
| `6c77bb92a` | Add a database migration for the supplier payment table. | T7 | ported | Supplier payment table migration |
| `1e36b0dbe` | Simplify the datetime picker used on sale and receiving forms. | T42 | done | Datetime picker; also touched dropped docker/index files |
| `0a2da8852` | Default report date ranges to the current month. | T32 | done | Current-month default report dates |
| `40181463a` | Commit the compiled public/dist assets used by the shop UI. | T3 | dropped | Compiled public/dist; master builds assets |
| `f023cd56a` | Update item cost price when a receiving is saved. | T21 | ported | Update item cost price on receiving save |
| `350ca2dc1` | Allow editing completed sales and purchases. | T22, T24 | ported | Receivings (T22) and sales (T24) |
| `c293c4ad0` | Add supplier payment screens, migrations, and sale payment edits. | T7, T16, T27 | done | T7 payment table and T16 supplier payment screens done. T27 sale payment dialog done |
| `3bd225e80` | Fix deleting receivings so related inventory and payments stay consistent. | T20, T23 | ported | View part (T20) and receiving delete consistency (T23) |
| `94b2d0971` | Show supplier purchase history from the supplier record. | T17 | ported | Supplier purchase history |
| `2b8a71890` | Record cash refunds and update the related sales and receiving reports. | T23, T34, T41 | done | T23 supplier refund saved as a negative payment. T34 balance sheet and T41 header done |
| `49918ef09` | Correct cash-in-hand report totals and display. | T34 | done | Cash-in-hand totals |
| `41654931b` | Add a balance sheet report with net profit. | T34 | done | Balance sheet with net profit |
| `f763cae07` | Allow editing receivings and deleting supplier payments. | T16, T22 | ported | T16 delete supplier payment and T22 edit receivings done |
| `cc924bcd4` | Add wholesale pricing and receiving currency conversion. | T8, T13, T21, T27 | done | T8 wholesale column and T13 item UI done. No currency conversion exists in the commit, dropped from T21. T27 register wholesale done |
| `b9a9bfc7c` | Allow restoring deleted items. | T15 | ported | Restore uses master restore POST plus feat/restore-deleted-records undelete_list; bulk undelete checkbox not ported |
| `7bc5a475c` | Filter the items list by product or service. | T11, T15 | ported | Items product/service filter; T11 locale helper already done |
| `af8958884` | Merge pending database migrations into one upgrade path. | T7 | ported | Merged supplier payment migrations |
| `fdb7290cc` | Add a daily summary report. | T8, T27, T33 | done | T8 monthly expense column, T27 expense form. T33 daily summary done |
| `5af7a7219` | Add opening balances and related lab, receiving, and report changes. | T6, T8, T11, T14, T17, T19, T23, T27, T33 | done | T6 lab categories; T8 opening-balance columns and config keys; T14 item medical fields; T17 supplier opening/outstanding balance; T19 customer opening/closing balance; T23 receiving payments; T27 done; T33 lab and x-ray reports done |
| `5041f7c38` | Make the shop screens usable on mobile. | T41 | done | Mobile layout and CSS |
| `00c27a90f` | Keep temporary receiving items until the receiving is saved. | T21 | ported | Keep temporary receiving items until save |
| `84762fbfa` | Exclude deleted expenses from the balance sheet. | T33, T34 | done | Exclude deleted expenses from balance sheet |
| `0d87abb17` | Assign suppliers by item category. | T6, T11, T33, T40 | done | T6 supplier lab/x-ray categories; T33 daily summary done. T40 receiving totals done |
| `6ddb2cbc2` | Fix medical item pricing. | T14 | ported | Medical item pricing calculation |
| `6f60f6b2e` | Add customer and supplier statement reports and fix their totals. | T35, T36 | done | T35 customer statement done. T36 supplier statement done |
| `0916796d4` | Add a labors module so the shop can record labor work and payments. | T28, T29 | done | Labors module |
| `00b3c80fe` | Add customer payment screens and related supplier payment changes. | T18 | ported | Customer payment screens |
| `5aff05766` | Fix barcode generation on PHP 7.4. | T45 | dropped | EAN-8 PHP 7.4 barcode view; master uses picqer |
| `dc835517b` | Record customer payments against sales. | T18 | ported | Record customer payments against the chosen unpaid sale |
| `6f3280129` | Hide unused columns on the items table. | T15 | ported | Barcode, tax, and image columns default hidden and remain switchable |
| `ef672246a` | Show the customer closing balance on the sale invoice. | T19, T26 | done | T19 `Customer::get_closing_balance`, T26 on the receipt with a setting |
| `febc1a6d4` | Fix sale invoices that have no customer. | T26 | done | Already handled in master; test added |
| `a8ea0052f` | Fix return sales so the original invoice number is preserved. | T12 | dropped | Master already keeps the original invoice number when a sale is returned |
| `d8099dacb` | Show sale discounts on receipts and allow receiving cost price updates. | T11, T21, T26 | done | T21 receiving cost/new price, T26 receipt discounts |
| `135119cc7` | Add order-level discounts and fix the discount field on receipts. | T19, T25, T26 | done | T19 closing balance subtracts discount payments with other applied payments. T25 order-level discounts done. T26 receipt discount field done |
| `027318aa3` | Add customer and supplier ledger reports and keep sale edits from dropping payments. | T24, T37, T38 | done | T24 sale edits keep payments. T37 and T38 ledgers done |
| `a7b0dbe2d` | Allow setting the sale and receiving date when creating or editing. | T22, T24 | ported | Receiving date (T22) and sale date (T24) |
| `fe2c619b3` | Add a warranties module so the shop can track items sent to vendors for repair. | T30, T31 | done | Warranties module |
| `f6e243b12` | Add an Installation & Maintenance report to the Reports page. | T39 | done | Installation & Maintenance report |

## Dropped items (plan decision 8)

| source file | target file(s) | task | status (todo/ported/dropped) | notes |
|---|---|---|---|---|
| `application/controllers/Config.php::cleanup_db()` | (none) | T11 | dropped | Dangerous: empties all business tables; never port |
| `application/controllers/Config.php::restore_db()` | (none) | T11 | dropped | Dangerous: runs any SQL from uploads/ospos.sql with no guard; never port |
| hard-coded encryption key in `application/config/config.php` | `.env` `encryption.key` only | T9 | dropped | Secret; never commit. T9 runbook puts the old key in `.env` |
| `public/dist/**` | `npm run build` → `public/resources/` | T41 | dropped | Compiled CSS/JS; master builds assets |
| `composer.lock` (fork) | (none) | T2 | dropped | Plan decision 8; master lockfile stays |
| global `dump()` helper in `public/index.php` | (none) | T3 | dropped | Debug helper; never port |
| `ENVIRONMENT = development` default in `public/index.php` | (none) | T2 | dropped | Master uses CI_ENVIRONMENT from `.env` |
| `ALTER suppliers.category VARCHAR(50)` | `20210421000000_RayyanSupplierCategoryToInt` | T6 | dropped | Replaced by plan decision 4 |
| `ospos_modules.active` | (none) | T28/T30 | dropped | Nothing in the fork reads it; leave on production, do not add on fresh installs |

