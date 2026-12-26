# Task List: Port `rayyancctv` to `rayyancctv-ci4`

Read [`tasks/plan.md`](plan.md) first (decisions, risks, CI3→CI4 translation, source-reading commands) and
`AGENTS.md` on master. Work directly in the main checkout on `rayyancctv-ci4` (owner's decision 26 Dec 2026: no worktree).

## Rules for every task

- Start by checking master for an existing equivalent: `git grep -n -i "<keyword>" -- app/`. Port only what is missing.
- Read the source with `git diff -w b4fadbf84 rayyancctv -- <files>` / `git show -w <sha>`.
- State-changing actions are `post*()` and are called with `$.post()` or a `form_open()` form. Read-only actions are `get*()`.
  Internal helpers are `private`.
- New language keys: add to `app/Language/en/<File>.php`, then run `php tools/add-lang-keys.php <File> <key>...`.
- Update `PORT_CHECKLIST.md` rows for the source files and commits the task covers.
- Commit once per task: `git commit -m "<what the user can now do>"`.

## Standard verification (SV), required for every code task in addition to its own checks

- [ ] `git diff --name-only HEAD~1 -- '*.php' | xargs -n1 php -l` shows no syntax errors
- [ ] `vendor/bin/php-cs-fixer fix --dry-run --diff --config=.php-cs-fixer.no-header.php <changed php files>` shows no violations on added lines
- [ ] `vendor/bin/phpunit tests/LanguageFilesTest.php` passes (if language files changed)
- [ ] `composer test` has no failures beyond `../baseline-tests.txt`

---

## Phase 0: Setup

## Task 1: Commit the uncommitted Installation report on `rayyancctv`

**Description:** The `rayyancctv` working tree (`/Users/zulfiqarali/devilbox/data/www/opensourcepos`) has an
unfinished Installation & Maintenance report. Commit and push it so it becomes part of the source branch.

**Status:** Done. Commit `f6e243b12` "Add an Installation & Maintenance report to the Reports page." is on `origin/rayyancctv`.

**Acceptance criteria:**
- [x] One new commit on `rayyancctv` containing exactly: `application/config/routes.php`, `application/controllers/Reports.php`,
      `application/language/en-US/reports_lang.php`, `application/views/reports/listing.php`, `application/models/reports/Detailed_installation.php`
- [x] Pushed to `origin/rayyancctv`

**Verification:**
- [x] `git status --short` shows only `tasks/` as untracked
- [ ] `git show --stat f6e243b12` shows the 5 files

**Dependencies:** None
**Files likely touched:** the 5 files above (commit only, no edits)
**Estimated scope:** XS

## Task 2: Create worktree, matching PHP environment, baseline test run

**Description:** Create branch `rayyancctv-ci4` from `origin/master` in a separate worktree, set up a PHP
version master accepts (the host's 8.5.8 is too old; see plan decision 11), and record the baseline test results.

**Acceptance criteria:**
- [x] `git worktree add ../opensourcepos-ci4 -b rayyancctv-ci4 origin/master` done; `tasks/` copied into it and committed
- [x] `composer install`, `npm install`, `npm run build` succeed under PHP 8.4.28+ or 8.5.13+ (Docker/devilbox container)
- [x] `.env` set up from `.env.example` (`CI_ENVIRONMENT=development`, `app.allowedHostnames='localhost'`, dev DB plus `ospos_tests` test DB as in `phpunit.xml.dist`)

**Verification:**
- [x] `composer test 2>&1 | tee ../baseline-tests.txt` ran; pass/fail/skip counts recorded at the top of `PORT_CHECKLIST.md` (T3)
- [x] Manual: app loads, login `admin` / `pointofsale` works

**Dependencies:** T1
**Files likely touched:** `.env` (not committed), `tasks/*`
**Estimated scope:** S

## Task 3: Traceability checklist

**Description:** Create `PORT_CHECKLIST.md` so nothing from the fork is silently lost.

**Acceptance criteria:**
- [x] One row per file from `git diff --name-only b4fadbf84 rayyancctv -- . ':!public/dist' ':!composer.lock'`:
      `| source file | target file(s) | task | status (todo/ported/dropped) | notes |`
- [x] One row per commit from `git log --reverse --oneline b4fadbf84..rayyancctv` (44), each tagged with a task number
- [x] Rows for everything in plan decision 8 pre-filled as `dropped` with a reason (including `cleanup_db`/`restore_db`)

**Verification:**
- [x] Row counts match: `wc -l` of the file list and commit list equal the table rows

**Dependencies:** T2
**Files likely touched:** `PORT_CHECKLIST.md`
**Estimated scope:** S

## Task 4: Language-key helper script

**Description:** Master has 46 locale folders and `LanguageFilesTest` requires identical, alphabetically sorted keys
in all of them. Write a dev script so adding keys is one command instead of 45 file edits.

**Acceptance criteria:**
- [x] `php tools/add-lang-keys.php <File> <key> [<key>...]` adds `'key' => ''` to `app/Language/<locale>/<File>.php`
      for every locale except `en`, keeps keys sorted, keeps the `=>` alignment of each file, and creates the file
      (`return [...]`) if it is missing
- [x] Running it twice changes nothing (idempotent)

**Verification:**
- [x] Add a dummy key to `en/Common.php`, run the script, `vendor/bin/phpunit tests/LanguageFilesTest.php` passes; revert the dummy key
- [x] SV

**Dependencies:** T2
**Files likely touched:** `tools/add-lang-keys.php`
**Estimated scope:** S

## Checkpoint 0
- [x] Baseline test results recorded
- [ ] Human confirms the environment works and approves starting Phase 1

---

## Phase 1: Upgrade path (highest risk, done first)

## Task 5: Clamp custom CI3 migration versions

**Description:** `MY_Migration::migrateTable()` marks every migration dated on or before the CI3 version as run.
Production's version `20260831000000` would skip 22 upstream migrations. Treat the fork's custom versions as `20200819000000`.

**Acceptance criteria:**
- [x] If the CI3 version is one of `20200920000000`, `20201128000000`, `20201206000000`, `20201212000000`, `20210130000000`, `20260831000000`,
      it is treated as `20200819000000`; any other version behaves exactly as before
- [x] The clamp is logged (`log_message('info', ...)`)

**Verification:**
- [x] New `tests/Libraries/MY_MigrationTest.php`: `testMigrateTable_ClampsCustomCi3VersionToLastUpstream`, `testMigrateTable_KeepsUpstreamCi3Version`
- [x] SV

**Dependencies:** T2
**Files likely touched:** `app/Libraries/MY_Migration.php`, `tests/Libraries/MY_MigrationTest.php`
**Estimated scope:** S

## Task 6: Supplier category text→int conversion

**Description:** The fork turned `suppliers.category` into text (`'Store'`, lab name, x-ray name, or `'0'`/`'1'`) to split
the daily summary into store/lab/x-ray. Master keeps it as `tinyint(1)`. Convert the data **before** master's
`20210422000000_database_optimizations` runs `MODIFY category tinyint(1)` (plan decision 4).

**Acceptance criteria:**
- [x] `app/Database/Migrations/20210421000000_RayyanSupplierCategoryToInt.php`: reads `lab_category`/`xray_category` from `ospos_app_config`
      (if present); maps `'0'`, `''`, `'Store'` → 0; `'1'` → 1; lab name → 2; x-ray name → 3; anything else → 0, logged with person_id.
      Does nothing on a fresh install (column already numeric, or no text values)
- [x] `LAB_SUPPLIER = 2`, `XRAY_SUPPLIER = 3` in `app/Config/Constants.php`
- [x] `Supplier::get_categories()` adds Lab/X-Ray entries (labelled with the configured names) only when `lab_category` is set;
      `get_category_name()` handles 2 and 3 (today any non-zero returns "Cost", which is wrong)

**Verification:**
- [x] New `tests/Database/Migrations/RayyanSupplierCategoryToIntTest.php`: seeds text categories into a `varchar` column, runs `up()`, checks the mapping;
      `testUp_IsNoOpOnFreshInstall`
- [x] SV

**Dependencies:** T5
**Files likely touched:** `app/Database/Migrations/20210421000000_RayyanSupplierCategoryToInt.php`, `app/Config/Constants.php`, `app/Models/Supplier.php`, test file
**Estimated scope:** M

## Task 7: `suppliers_payments` table and `Supplier_payment` model

**Description:** Supplier payments are used by suppliers, receivings and four reports, so the table and model land early.
Source: `git show rayyancctv:application/migrations/sqlscripts/3.3.2_supplierpayment.sql` (**has a syntax error**:
missing comma between the `KEY` lines) and the `suppliers_payments` queries in `rayyancctv:application/models/Supplier.php`.

**Acceptance criteria:**
- [x] Migration `20261218000001_RayyanSupplierPayments.php`: `CREATE TABLE IF NOT EXISTS` (supplier_payment_id PK, supplier_id, receiving_id,
      amount_tendered `DECIMAL(15,2)`, payment_date `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`, reference, comments; keys on supplier_id and receiving_id;
      utf8mb4). **Corrective on production:** zero `payment_date` → `NULL`-safe value first, then `MODIFY` to drop `ON UPDATE`, convert amount to `DECIMAL(15,2)`. `down()` drops the table
- [x] `app/Models/Supplier_payment.php` with insert, delete, get by supplier, get by receiving, sum by supplier

**Verification:**
- [x] Fresh test DB migrates (`php spark migrate -n App`); running it again on a DB that already has the table (in the fork's original shape) succeeds and leaves the corrected schema
- [x] New `tests/Models/Supplier_paymentTest.php` covering insert/delete/sum
- [x] SV

**Dependencies:** T5
**Files likely touched:** migration, `app/Models/Supplier_payment.php`, test file
**Estimated scope:** S

## Task 8: Shared columns and new config keys

**Description:** Add the custom columns used across several features, plus the fork's settings keys.
Source scripts: `3.3.2_wholesale.sql`, `3.3.2_init_balance.sql`, `3.3.2_montly_expense.sql`; config keys from `rayyancctv:application/controllers/Config.php`.

**Acceptance criteria:**
- [x] Migration `20261218000002_RayyanSharedColumns.php`, idempotent (`fieldExists()` guards): `items.wsale_price DECIMAL(15,2) NOT NULL DEFAULT 0`,
      `items.percentage`, `items.extra_percentage`, `items.bonus VARCHAR(10) NOT NULL DEFAULT '1-0'`, `customers.init_balance`, `suppliers.init_balance` (`DECIMAL(15,2)`, converted from `DOUBLE` on production),
      `expenses.is_monthly TINYINT UNSIGNED NOT NULL DEFAULT 0`, `inventory.source VARCHAR(20)`, `inventory.source_id INT`
- [x] **No** `suppliers.category` change and **no** `modules.active` (plan decision 8)
- [x] `INSERT IGNORE` app_config keys: `medical_pricing` (0), `lab_category` (''), `xray_category` (''), `receiving_calculate_new_price` (0)
- [x] `down()` drops the added columns and keys

**Verification:**
- [x] Fresh migrate + re-run on a DB already shaped like the fork both succeed
- [x] SV

**Dependencies:** T7
**Files likely touched:** `app/Database/Migrations/20261218000002_RayyanSharedColumns.php`
**Estimated scope:** S

## Task 9: Pre-flight data checks and upgrade runbook

**Description:** Upstream migrations add foreign keys, a unique index and charset conversions that fail on bad data.
Write SQL checks to run on a copy of production **before** upgrading, and a short runbook.

**Acceptance criteria:**
- [x] `docs/upgrade-from-rayyancctv/preflight.sql` reports: orphan rows for every FK added in `app/Database/Migrations/sqlscripts/3.4.0_database_optimizations.sql`
      (e.g. `sales.customer_id`/`employee_id`, `items.supplier_id`, `receivings.supplier_id`, `expenses.supplier_id`, `inventory.trans_user`, `sales_payments.employee_id`);
      zero dates in every `DATE`/`DATETIME`/`TIMESTAMP` column; `SELECT category, COUNT(*) FROM ospos_suppliers GROUP BY category`; `SELECT version FROM ospos_migrations`
- [x] `docs/upgrade-from-rayyancctv/RUNBOOK.md`: back up, run preflight, fix findings, record row counts, put the old encryption key into `.env` as `encryption.key`, deploy, log in to trigger migrations, verify, re-enter SMTP/SMS secrets if unreadable

**Verification:**
- [x] `preflight.sql` runs without SQL errors on a DB shaped like the fork (the `rayyancctv` dev DB)

**Dependencies:** T6, T8
**Files likely touched:** `docs/upgrade-from-rayyancctv/preflight.sql`, `docs/upgrade-from-rayyancctv/RUNBOOK.md`
**Estimated scope:** S

## Task 10: Migration-only rehearsal on a copy of production

**Description:** Prove the upgrade path before any feature work. Needs a production dump from the owner. **Never connect to production.**

**Dump:** 24 Dec 2026 rehearsal used the production dump
`ospos-2026-12-24-17-05-45.sql`. The December 23 file was a stand-in only.

**Acceptance criteria:**
- [x] Dump loaded into `ospos_rehearsal`; preflight run and findings fixed **on the copy** (fixes written into the runbook)
- [x] Logging into the new branch against `ospos_rehearsal` runs all migrations with no errors in `writable/logs/`
      Note: `GET /login` converted and clamped the CI3 history. The dump admin password was not provided, so `POST /migrate` returned 401. Remaining App migrations then ran with `php spark migrate -n App` on the already-converted copy. See `rehearsal-1.md`.
- [x] `ospos_migrations` lists every upstream migration from 2020-11 to 2026-12 plus the Rayyan ones
- [x] Row counts of every pre-existing table are unchanged (except `ospos_sessions`); supplier counts per category match the preflight mapping; custom columns keep their data
      Note: business tables were unchanged. `ospos_app_config`, `ospos_modules`, `ospos_permissions`, `ospos_grants`, and `ospos_migrations` grew because migrations insert keys and history. See `rehearsal-1.md`.
- [x] Repeat with the real production dump

**Verification:**
- [x] Results (before/after counts, category mapping, any manual fixes) written to `docs/upgrade-from-rayyancctv/rehearsal-1.md`
- [x] Replace `rehearsal-1.md` after the real production dump is rehearsed

**Dependencies:** T9
**Files likely touched:** `docs/upgrade-from-rayyancctv/rehearsal-1.md`, `RUNBOOK.md`
**Estimated scope:** M (no app code)

## Checkpoint 1
- [x] All tests pass (baseline + T4–T8 tests). 24 Dec 2026: 5454 tests, 8665 assertions, 0 failures.
- [x] Rehearsal-1 clean
- [x] Rehearsal-1 repeated on the real production dump
- [x] **Human go/no-go** before Phase 2

---

## Phase 2: Settings and items

## Task 11: Settings page additions

**Description:** Port the fork's settings. Source: `Config.php` (`medical_pricing`, `lab_category`, `xray_category`, `receiving_calculate_new_price`),
`views/configs/general_config.php`, `views/configs/locale_config.php`, `helpers/locale_helper.php` (`Asia/Karachi`, `payment_options_order = 'cash'`), `language/en-US/config_lang.php`.
**Do not port `cleanup_db`/`restore_db`.**

**Acceptance criteria:**
- [x] The four settings save and reload in Settings (General / Locale)
- [x] Payment order "Cash only" shows just Cash on the register; `Asia/Karachi` is selectable (check master first)
      Note: master already lists `Asia/Karachi`. Cash-only hides Debit/Credit; Due/Check and the other master payment types stay, matching the fork.
- [x] `lab_category` / `xray_category` are chosen from existing expense categories (the daily summary filters expenses by these names)

**Verification:**
- [x] Extend `tests/Controllers/ConfigControllerTest.php`: `testPostSaveGeneral_AcceptsMedicalPricingAndLabCategories`, `testPostSaveLocale_AcceptsCashOnlyPaymentOrder`
- [x] SV. Full suite 24 Dec 2026: 5456 tests, 8649 assertions, 0 failures.

**Dependencies:** Checkpoint 1
**Files likely touched:** `app/Controllers/Config.php`, `app/Views/configs/general_config.php`, `app/Views/configs/locale_config.php`, `app/Helpers/locale_helper.php`, `app/Language/en/Config.php`
**Estimated scope:** M

## Task 12: Small sale and item fixes

**Description:** Commits `a8ea0052f` (a return keeps the original invoice number) and `3ea10d5ed` (item CSV import skips duplicate rows).
Check master first; mark as dropped if master already behaves correctly.

**Acceptance criteria:**
- [x] Returning a sale keeps the original invoice number
      Dropped: master already keeps the original invoice number on return.
- [x] Importing a CSV with a repeated item number doesn't create duplicate items
      Dropped: master already refuses a repeated CSV barcode, so the import cannot create a second item.

**Verification:**
- [x] Tests in `tests/Controllers/SalesControllerTest.php` and `tests/Controllers/ItemsControllerTest.php`
- [x] SV. Full suite 24 Dec 2026: 5458 tests, 8675 assertions, 0 failures.

**Dependencies:** Checkpoint 1
**Files likely touched:** `app/Controllers/Sales.php`, `app/Models/Sale.php`, `app/Controllers/Items.php`, the two tests
**Estimated scope:** S

## Task 13: Item wholesale price

**Description:** Commit `cc924bcd4` (items part). `wsale_price` on the item form, bulk edit, CSV import/export and items table.

**Acceptance criteria:**
- [x] Create/edit/bulk-edit an item with a wholesale price; it persists and shows in the list
- [x] CSV export includes it; import reads it (an optional column; older CSVs still import)

**Verification:**
- [x] `tests/Controllers/ItemsControllerTest.php`: `testPostSave_PersistsWholesalePrice`, `testPostBulkUpdate_SetsWholesalePrice`
- [x] SV. Full suite 24 Dec 2026: 5461 tests, 8711 assertions, 0 failures.

**Dependencies:** T8
**Files likely touched:** `app/Controllers/Items.php`, `app/Models/Item.php`, `app/Views/items/form.php`, `app/Views/items/form_bulk.php`, `app/Helpers/tabular_helper.php`
**Estimated scope:** M

## Task 14: Item medical pricing fields

**Description:** Commits `5af7a7219` (items part) and `6ddb2cbc2`. `percentage`, `extra_percentage`, `bonus` fields and the form-side price
calculation, shown only when `medical_pricing` is on.

**Acceptance criteria:**
- [x] Fields are hidden when `medical_pricing = 0` and shown when it is 1
- [x] The JS price calculation gives the same result as the fork for 3 sample inputs (write them into the test or the commit message)
      Samples: (100, 10, 0, 1-0) → 90.00; (100, 10, 5, 1-0) → 85.50; (100, 10, 5, 10-2) → 71.25
- [x] Values persist

**Verification:**
- [x] `ItemsControllerTest`: `testPostSave_PersistsMedicalPricingFields`
- [x] Manual: browser console clean on the item form
      Form JS samples matched. Console errors on `:8080` are the existing baseURL/`localhost` asset CORS issue, not the medical pricing script.
- [x] SV. Full suite 24 Dec 2026: 5464 tests, 8727 assertions, 0 failures.

**Dependencies:** T11, T13
**Files likely touched:** `app/Controllers/Items.php`, `app/Models/Item.php`, `app/Views/items/form.php`, `app/Language/en/Items.php`
**Estimated scope:** M

## Task 15: Items list: product/service filter, hidden columns, restore deleted

**Description:** Commits `7bc5a475c`, `6f3280129`, `b9a9bfc7c`. For restore, check master and branch `feat/restore-deleted-records` first and reuse them.

**Acceptance criteria:**
- [x] The items list can be filtered to products or services
- [x] The columns the fork hid are hidden (or made toggleable)
      Barcode, tax, and image columns default to hidden and remain switchable.
- [x] A deleted item can be restored (`post*` action, permission checked)
      Reused master `manage_tables.js` restore POST and `feat/restore-deleted-records` `undelete_list()`. Fork bulk-edit undelete checkbox was not ported.

**Verification:**
- [x] `ItemsControllerTest`: `testGetSearch_FiltersByServiceType`, `testPostRestore_RestoresDeletedItem`
- [x] SV. Full suite 25 Dec 2026: 5467 tests, 8717 assertions, 0 failures.

**Dependencies:** Checkpoint 1
**Files likely touched:** `app/Controllers/Items.php`, `app/Models/Item.php`, `app/Helpers/tabular_helper.php`, `app/Views/items/manage.php`, `app/Language/en/Items.php`
**Estimated scope:** M

## Checkpoint 2
- [x] All tests pass; settings and items flows work in the browser
      Full suite 25 Dec 2026: 5467 tests, 8717 assertions, 0 failures. Settings and items flows verified over HTTP on `:8080` (login form action still points at `http://localhost/login` without the published port).
- [x] `PORT_CHECKLIST.md` updated

---

## Phase 3: Suppliers and customers

## Task 16: Supplier payments (add/delete)

**Description:** Commits `0f287faee`, `c293c4ad0`, `f763cae07`. Add-payment dialog on the supplier, payment list, delete payment.

**Acceptance criteria:**
- [x] `Suppliers::getAddPayment($id)` shows the dialog; `postAddPayment` saves through `Supplier_payment`; `postDeletePayment` deletes (POST, permission checked)
- [x] Amounts are parsed with `parse_decimals()` once and stored as canonical decimals

**Verification:**
- [x] New/extended `tests/Controllers/SuppliersControllerTest.php`: `testPostAddPayment_SavesPayment`, `testPostAddPayment_RejectsNegativeAmount`, `testPostDeletePayment_RequiresPost`
- [x] SV. Full suite 25 Dec 2026: 5470 tests, 8770 assertions, 0 failures.

**Dependencies:** T7
**Files likely touched:** `app/Controllers/Suppliers.php`, `app/Views/suppliers/add_payment.php`, `app/Language/en/Suppliers.php`, test
**Estimated scope:** M

## Task 17: Supplier form: balances, purchase history, lab/x-ray category

**Description:** Commits `94b2d0971`, `5af7a7219` (suppliers), `0d87abb17`. Opening balance field, outstanding balance
(opening + purchases − payments), purchase history, category dropdown with Lab/X-Ray (from T6).

**Acceptance criteria:**
- [x] `init_balance` saves; the outstanding balance on the form equals opening + receivings total − payments
- [x] The purchase-history query lives in `Receiving` (not in `Supplier`)
- [x] The category dropdown shows Goods/Cost plus Lab/X-Ray when configured

**Verification:**
- [x] `SuppliersControllerTest`: `testGetView_ShowsOutstandingBalance`; model test for the balance query
- [x] SV. Full suite 25 Dec 2026: 5475 tests, 8778 assertions, 0 failures.

**Dependencies:** T6, T16
**Files likely touched:** `app/Controllers/Suppliers.php`, `app/Models/Supplier.php`, `app/Models/Receiving.php`, `app/Views/suppliers/form.php`
**Estimated scope:** M

## Task 18: Customer payments

**Description:** Commits `00b3c80fe`, `dc835517b`. Record a customer payment against a sale (stored in `ospos_sales_payments`, as in the fork).

**Acceptance criteria:**
- [x] `Customers::getAddPayment($id)` lists the customer's unpaid sales; `postAddPayment` records a payment against the chosen sale
- [x] The payment shows on that sale's payments and in reports

**Verification:**
- [x] `tests/Controllers/CustomersControllerTest.php` (create if missing): `testPostAddPayment_RecordsSalePayment`
- [x] SV. Full suite 25 Dec 2026: 5476 tests, 8783 assertions, 0 failures.

**Dependencies:** Checkpoint 1
**Files likely touched:** `app/Controllers/Customers.php`, `app/Models/Sale.php` (or master's sales payment model), `app/Views/customers/add_payment.php`, `app/Language/en/Customers.php`
**Estimated scope:** M

## Task 19: Customer opening and closing balance

**Description:** Commits `5af7a7219` (customers), `ef672246a`, `135119cc7` (Customer model; diff with `-w`). Opening balance
field and a closing-balance calculation used by the receipt (T26) and statements (T35).

**Acceptance criteria:**
- [x] `init_balance` saves on the customer form
- [x] `Customer::get_closing_balance($id, ?$asOf)` = opening + completed sales totals − payments; it pre-aggregates `sales_items` and `sales_payments` separately

**Verification:**
- [x] Model test with fixture data: `testGetClosingBalance_CombinesOpeningSalesAndPayments`
- [x] SV. Full suite 25 Dec 2026: 5479 tests, 8817 assertions, 0 failures.

**Dependencies:** T8, T18
**Files likely touched:** `app/Controllers/Customers.php`, `app/Models/Customer.php`, `app/Views/customers/form.php`, test
**Estimated scope:** S

## Checkpoint 3
- [x] All tests pass; supplier and customer balances match the fork on the rehearsal DB for 5 suppliers and 5 customers
      Accepted by the owner 26 Dec 2026 with the fork's customer ledger (`Ledger_customer`: opening + sales − real payments) as the
      reference. All 542 customers on `ospos_rehearsal` match it. The fork's customer list and receipt use remaining Due instead and
      differ for 22 customers (e.g. 453: 125482.95 vs 125498.95, a 16.00 cash refund that never increased the Due).

---

## Phase 4: Receivings

## Task 20: Receivings list

**Description:** Commits `48d806798`, `3bd225e80` (view). A receivings manage page with search and a date filter.

**Acceptance criteria:**
- [x] `Receivings::getManage()` + `getSearch()` show receivings with a bootstrap-table (sort column allowlisted)
- [x] Rows link to the receipt and to edit (edit works after T22)

**Verification:**
- [x] `ReceivingsControllerTest`: `testGetSearch_ReturnsReceivingRows`, `testGetSearch_RejectsUnknownSortColumn`
- [x] SV. Full suite 26 Dec 2026: 5488 tests, 8850 assertions, 0 failures. On `ospos_rehearsal` all 1116 receivings match the fork's
      list query for supplier, quantity, total and balance.

**Dependencies:** Checkpoint 1
**Files likely touched:** `app/Controllers/Receivings.php`, `app/Models/Receiving.php`, `app/Helpers/tabular_helper.php`, `app/Views/receivings/manage.php`, `app/Language/en/Receivings.php`
**Estimated scope:** M

## Task 21: Receiving save behavior

**Description:** Commits `f023cd56a`, `e418d3089`, `cc924bcd4` (currency), `00c27a90f`, `d8099dacb` (cost price). On save: update the item
cost price (and the new price if `receiving_calculate_new_price`), write `inventory.source = 'receiving'` and `source_id`,
don't reduce quantities twice on returns, keep temporary items until save.
**Plan change (owner, 26 Dec 2026):** currency conversion and its test `testPostComplete_ConvertsCurrency` were dropped. `cc924bcd4` names it in
its title only: no branch has a rate, conversion code, setting or column, and production is all PKR.

**Acceptance criteria:**
- [x] After saving a receiving, the item cost price, stock and inventory rows (with source) are correct
- [x] A return reduces stock exactly once
- [x] Saving uses manual transactions (`transBegin`/`transCommit`/`transRollback`) as described in `AGENTS.md`

**Verification:**
- [x] `ReceivingsControllerTest`: `testPostComplete_UpdatesCostPrice`, `testPostComplete_ReturnReducesStockOnce`
- [x] SV. Full suite 26 Dec 2026: 5495 tests, 8941 assertions, 0 failures.

**Differences from the fork:** a return never changes the item's cost or retail price (the fork reset both to the returned line's price);
the retail price moves only when `receiving_calculate_new_price` is on (it is on in production; the fork ignored the setting).

**Dependencies:** T8, T20
**Files likely touched:** `app/Libraries/Receiving_lib.php`, `app/Models/Receiving.php`, `app/Models/Inventory.php`, `app/Controllers/Receivings.php`, test
**Estimated scope:** M

## Task 22: Edit a completed receiving and set its date

**Description:** Commits `350ca2dc1`, `f763cae07`, `a7b0dbe2d`. Load a completed receiving into the cart, edit it and re-save; choose the
receiving date. Merge the fork's `receiving_new.php` into master's `receiving.php` instead of adding a second register view.

**Acceptance criteria:**
- [x] Editing a receiving re-applies stock differences correctly (old quantities reversed, new ones applied) in one transaction
- [x] The receiving date can be set on create and edit, and is used by reports
- [x] Requires the receivings permission; editing goes through POST

**Verification:**
- [x] `ReceivingsControllerTest`: `testPostEdit_ReappliesStockDifference`, `testPostComplete_UsesChosenDate`
- [x] SV. Full suite 26 Dec 2026: 5503 tests, 9057 assertions, 0 failures.

**Differences from the fork:** editing needs `reports_receivings` (like the list and delete) and access to every stock location on the
receiving; it keeps the original employee; a line saved at its old price does not reset the item's current cost; the register stays in
edit mode, with a notice, until Finish or Cancel (the fork dropped the ID on reload but kept the cart, so Finish then made a duplicate).

**Dependencies:** T21
**Files likely touched:** `app/Controllers/Receivings.php`, `app/Libraries/Receiving_lib.php`, `app/Models/Receiving.php`, `app/Views/receivings/receiving.php`
**Estimated scope:** M

## Task 23: Receiving delete consistency, payments, cash refund

**Description:** Commits `3bd225e80`, `2b8a71890`, `5af7a7219` (receivings/add_payment). Deleting a receiving reverses stock and removes
its supplier payments; receiving-level payment dialog; cash refund.

**Acceptance criteria:**
- [x] After deleting a receiving, stock and supplier balance are as they were before it
- [x] A payment can be added from the receiving (stored in `suppliers_payments` with `receiving_id`)
- [x] A cash refund is recorded: returning goods to a supplier for cash saves the money as a negative supplier payment linked to the
  receiving (owner decision, 26 Dec 2026)
- [ ] The cash refund shows in cash reports. No cash report exists before T34, so this part is checked there

**Verification:**
- [x] `ReceivingsControllerTest`: `testPostDelete_RestoresStockAndRemovesPayments`, `testPostAddPayment_LinksReceiving`
- [x] SV. Full suite 26 Dec 2026: 5511 tests, 9176 assertions, 0 failures.

**Notes:** deleting does not put the item's old cost or retail price back. Cash paid on a receiving without a supplier is not stored,
because a supplier payment needs a supplier. A payment cannot exceed the balance; paying a Due receiving in full sets it to Cash. When a
receiving's supplier is corrected, its payments move to the new supplier.

**Dependencies:** T16, T22
**Files likely touched:** `app/Controllers/Receivings.php`, `app/Models/Receiving.php`, `app/Views/receivings/add_payment.php`, `app/Language/en/Receivings.php`
**Estimated scope:** M

## Checkpoint 4
- [x] All tests pass. Manual: create, edit, add payment, delete a receiving; stock, cost price and supplier balance are correct at each step
  (26 Dec 2026, over HTTP on :8080, plus the list, payment dialog, edit and date field in a browser)
- [x] Owner go for T24 (26 Dec 2026: go through all remaining tasks, ask only about critical decisions)

---

## Phase 5: Sales and expenses

## Task 24: Edit a completed sale without losing payments; set sale date

**Description:** Commits `350ca2dc1`, `027318aa3`, `a7b0dbe2d`. `Sales.php` diffs must be read with `-w`.

**Acceptance criteria:**
- [x] Editing a completed sale keeps its existing payments unless they are explicitly removed
- [x] The sale date can be set on create and edit
- [x] No giftcard or reward side effects for suspended sales; `sales_delete`/edit grants checked

**Verification:**
- [x] `SalesControllerTest`: `testPostComplete_EditKeepsExistingPayments`, `testPostComplete_UsesChosenSaleDate`
- [x] SV. Full suite 26 Dec 2026: 5537 tests, 9382 assertions, 0 failures.

**Notes:** the cart button in the sales list opens a completed sale in the register (`reports_sales` grant, and every stock location on
the sale must be allowed). An edit keeps the time of day, employee, invoice number, line numbers and cost prices, and books only the
difference in stock. When the total goes down, the Due row is lowered first and only the rest is given back as cash. A return works the
same way: its Due credit shrinks with it, and a cash refund above the return total is refused. If anything on the sale changed after the
edit was opened, saving is refused. Items keep the tax rates they were sold with (destination-based tax uses the current rates). A gift
card or points payment is used only when the sale completes, so a suspended sale no longer takes it twice. `sales_delete` is needed only
to delete a sale, not to edit one.

**Dependencies:** Checkpoint 3
**Files likely touched:** `app/Controllers/Sales.php`, `app/Libraries/Sale_lib.php`, `app/Models/Sale.php`, `app/Views/sales/register.php`
**Estimated scope:** M

## Fix between T24 and T25: a fixed line discount counts once per line

- [x] The fork takes a fixed discount once from the line; upstream has taken it once per unit since 2021. The register, sales list, receipts and
      sales reports now use the fork's rule. No stored data is changed.
- [x] Checked with the app's own code on the production copy: of 379 completed sales with a fixed discount on a quantity other than 1, 372
      match their payments per line and none per unit. The other 7 (286, 695, 2134, 2707, 2808, 2905, 3040) match neither rule. Per unit
      showed about 24.5 million PKR too little. The sales list and the register agree on all 3,404 completed sales.
- [x] A return gives back the price after the discount. A kit's fixed discount is spread up to each line's total, not its unit price.
- [x] SV. Full suite 26 Dec 2026: 5549 tests, 0 failures.

Seen on the way: one completed sale of 38,850.00 is stored as a quote, so the sales reports leave it out (existing filter, unchanged).

## Task 25: Order-level discount

**Description:** Commit `135119cc7`. A discount on the whole sale, in addition to line discounts.

**Acceptance criteria:**
- [x] Fixed and percent order discounts are applied after line discounts; the tax calculation stays correct
- [x] Stored with the sale and reloaded when editing

**Verification:**
- [x] `tests/Libraries/Sale_libTest.php`: `testGetOrderDiscountAmount_AppliesAfterLineDiscounts`, `testGetOrderDiscountAmount_CountsDueAsUnpaid`
- [x] SV. Full suite 26 Dec 2026: 5568 tests, 9447 assertions, 0 failures.

**Plan change:** the planned tests `testGetTotal_AppliesOrderDiscountAfterLineDiscounts` and `testGetTotal_RejectsDiscountAboveTotal` assumed
that the discount lowers `get_total()`. The fork stores it as a payment row of type `Discount` (53 rows on 51 sales in the production copy) and
leaves the sale total and tax alone. Lowering the total as well would count those discounts twice. So the discount lowers what the
customer still has to pay, and the tests check that instead, including the "above total" case.

**Notes:** new compared with the fork: the discount can be entered in the register, fixed or percent. It cannot exceed what is unpaid
(Due counts as unpaid) and lowers Due by the same amount. Completing is refused when the discount is larger than the sale. The sale
dialog now offers the type, so saving it no longer turns a stored discount into cash. Customer payments (T18) looked for `Disc`
instead of `Discount` and missed all 53 rows; fixed. Returning a discounted sale shows a warning, because lines are returned at full price.

**Dependencies:** T24
**Files likely touched:** `app/Libraries/Sale_lib.php`, `app/Models/Sale.php`, `app/Views/sales/register.php`, `app/Language/en/Sales.php`, test
**Estimated scope:** M

## Task 26: Receipt: discounts, closing balance, no-customer invoices

**Description:** Commits `d8099dacb`, `ef672246a`, `febc1a6d4`, `135119cc7` (receipt). Read `receipt_default.php` diffs with `-w`.

**Acceptance criteria:**
- [x] The receipt shows line discounts and the order discount
- [x] The receipt shows the customer closing balance (T19) when there is a customer and the setting is on
- [x] A sale with no customer renders its receipt/invoice without errors

**Verification:**
- [x] `SalesControllerTest`: `testGetReceipt_ShowsOrderDiscount`, `testGetReceipt_RendersWithoutCustomer`
- [x] SV. Full suite 26 Dec 2026: 5574 tests, 9488 assertions, 0 failures.

**Dependencies:** T19, T25
**Files likely touched:** `app/Views/sales/receipt_default.php`, `app/Views/sales/receipt.php`, `app/Controllers/Sales.php`, `app/Views/partial/print_receipt.php`
**Estimated scope:** M

**Notes:** the fork always printed the balance; here it is a setting, on by default (`receipt_show_closing_balance`, migration
`20261226000000_RayyanReceiptClosingBalance`). It uses the customer balance accepted at Checkpoint 3, so it can differ from the fork's receipt,
which added up Due payments only. A reprint shows today's balance. Not ported: refunds inside the payment rows and the "Cash Adjustments"
row, because both repeat the change that is already printed, and the fork's renamed labels. A percent discount keeps its decimals (the
fork printed 2.5% as 3%). A paid sale no longer prints "-0.00" as change.

## Task 27: Sale payment edit, wholesale price in register, monthly expense

**Description:** Commits `c293c4ad0`/`5af7a7219` (sales/add_payment), `cc924bcd4` (register), `fdb7290cc` (expenses). Three small items; each can be
committed separately.

**Acceptance criteria:**
- [x] Payments of a completed sale can be added/removed from a dialog (POST)
- [x] The register can price a line at the wholesale price
- [x] An expense can be flagged monthly; the flag persists

**Verification:**
- [x] One test each in `SalesControllerTest` and `tests/Controllers/ExpensesControllerTest.php`
- [x] SV. Full suite 26 Dec 2026: 5587 tests, 9572 assertions, 0 failures.

**Dependencies:** T13, T24
**Files likely touched:** `app/Views/sales/add_payment.php`, `app/Controllers/Sales.php`, `app/Controllers/Expenses.php`, `app/Models/Expense.php`, `app/Views/expenses/form.php`
**Estimated scope:** M

**Notes:** three commits. The payment dialog opens from every sale in the list and takes Cash or Bill Discount. The amount comes off Due, also when
a sale has two Due rows (4 sales in the production copy). A removed payment becomes Due again; in the fork the sale was left short. Removing needs a customer.
Gift card and reward payments are removed by editing the sale. Wholesale follows the fork (a second suggestion, or `w` after the item), except
that an item without a wholesale price is refused; the fork sold it for 0. Lines of one item with different prices or fixed discounts stay separate, so
suspended sales and reprinted receipts keep their total.

Existing upstream bug, not fixed: an employee with the `expenses` right but not `expenses_categories` cannot open Expenses
(`Employee::has_module_grant()` takes the second for a sub-right of the first).

## Checkpoint 5
- [x] All tests pass. Manual: sale with line and order discount, partial payment, edit after completion, receipt correct, return keeps the invoice number

**Result 26 Dec 2026:** walk-through over HTTP and in the browser, 5591 tests with 0 failures, independent read-only review. Fixed on the way: the payment dialog
stayed open after removing a payment, showed the sum of payments as the sale total and dropped the search text from the summary; a kit item could join a wholesale
line; the register now shows the customer balance as the fork did. Payments of a new sale were stamped with the database clock (UTC) and now carry the time of the sale.
Payments made before the port keep their old clock: 5 hours early since October 2024, 9 or 10 hours early before that.

Known limitation: with customer rewards on, a discount added in the payment dialog does not take back points earned. Rewards are off in this shop.

---

## Phase 6: New modules (may run in parallel with Phases 2–5 after Checkpoint 1)

## Task 28: Labors: schema, models, language, module registration

**Description:** Commit `0916796d4`. Source SQL `3.3.2_labors.sql` (no grants, amount `DOUBLE(22,0)`, zero-date default).

**Acceptance criteria:**
- [x] Migration `20261218000003_RayyanLabors.php`: `ospos_labors`, `ospos_labors_payments` (amount `DECIMAL(15,2)`, `payment_date DATETIME`), module `labors`,
      permission `labors`, grant to person 1, all idempotent, corrective on production; `down()` reverses
- [x] `app/Models/Labor.php` (people join, search, get_info, save, delete) and `app/Models/Labor_payment.php` (insert, delete, sum)
- [x] `app/Language/en/Labors.php` + `Module.labors`, `Module.labors_desc`; stubs added with the T4 tool

**Verification:**
- [x] Model tests `tests/Models/LaborTest.php`, `tests/Models/Labor_paymentTest.php`
- [x] SV. Full suite 26 Dec 2026: 5789 tests, 9878 assertions, 0 failures

**Dependencies:** Checkpoint 1
**Files likely touched:** migration, `app/Models/Labor.php`, `app/Models/Labor_payment.php`, `app/Language/en/Labors.php`, `app/Language/en/Module.php`
**Estimated scope:** M

**Notes:** `labors.person_id` became the primary key (the fork had a plain index); the migration stops with a message if a labor exists twice. The grant is added for
person 1 only: on the production copy nobody had it, so the module was invisible. The icon comes from `MENUBAR_ICONS` in `gulpfile.js`, because the folder is git-ignored.

## Task 29: Labors: controller, views, payments, icon

**Description:** `rayyancctv:application/controllers/Labors.php` (extends `Persons`), `views/labors/{form,add_payment}.php`, `tabular_helper.php` labor functions.

**Acceptance criteria:**
- [x] `app/Controllers/Labors.php` extends `Persons`: getIndex, getSearch, getView, postSave, postDelete, getAddPayment, postAddPayment, postRemovePayment
- [x] `public/images/menubar/labors.svg` exists, so the module shows on the home page for admin
- [x] A labor balance (payments sum) shows in the list

**Verification:**
- [x] New `tests/Controllers/LaborsControllerTest.php`, including `testPostRemovePayment_RequiresPost` and the no-grant case
- [x] SV. Full suite 26 Dec 2026: 5804 tests, 9970 assertions, 0 failures

**Dependencies:** T28
**Files likely touched:** `app/Controllers/Labors.php`, `app/Views/labors/form.php`, `app/Views/labors/add_payment.php`, `app/Helpers/tabular_helper.php`, `public/images/menubar/labors.svg`
**Estimated scope:** M

**Notes:** The balance is earned minus paid, not a plain sum of payments. The creator and creation time come from the session and server; the fork took both from the form.
Only the first name is required. An amount must be positive. Removing a transaction is POST only. Checked in a browser: add, credit, debit, ledger, remove.
The browser check also showed that the add payment icon in the customer and supplier lists (T16, T18) was printed as HTML; fixed in its own commit.

## Task 30: Warranties: schema, model, language, module registration

**Description:** Commit `fe2c619b3`. Source SQL `3.3.2_warranties.sql`.

**Acceptance criteria:**
- [x] Migration `20261218000004_RayyanWarranties.php`: `ospos_warranties` (utf8mb4), module, permission, grants for active employees, idempotent; `down()` reverses
- [x] `app/Models/Warranty.php` (search with status filter and allowlisted sort, get_info, save, mark received, delete)
- [x] `app/Language/en/Warranties.php` + module keys; stubs added

**Verification:**
- [x] `tests/Models/WarrantyTest.php`
- [x] SV. Full suite 26 Dec 2026: 5998 tests, 10236 assertions, 0 failures

**Dependencies:** Checkpoint 1 (after T28 if done in the same session, to keep migration order)
**Files likely touched:** migration, `app/Models/Warranty.php`, `app/Language/en/Warranties.php`, `app/Language/en/Module.php`
**Estimated scope:** M

**Notes:** Grants for active employees are added only when the module is new, so rights changed by hand survive (production already has the module).
A serial lookup skips canceled sales and returns; the fork offered them.

## Task 31: Warranties: controller, views, icon

**Description:** `rayyancctv:application/controllers/Warranties.php`, `views/warranties/{manage,form}.php`, `tabular_helper.php` warranty functions.

**Acceptance criteria:**
- [x] Full lifecycle in the UI: create (sent) → mark received with notes and cost → filter by status → delete
- [x] `public/images/menubar/warranties.svg` exists; the module shows for granted employees only

**Verification:**
- [x] New `tests/Controllers/WarrantiesControllerTest.php`
- [x] SV. Full suite 26 Dec 2026: 6009 tests, 10328 assertions, 0 failures

**Dependencies:** T30
**Files likely touched:** `app/Controllers/Warranties.php`, `app/Views/warranties/manage.php`, `app/Views/warranties/form.php`, `app/Helpers/tabular_helper.php`, `public/images/menubar/warranties.svg`
**Estimated scope:** M

**Notes:** "Mark received" is the same form: choosing a closed status stamps the received date and the employee; reopening clears both.
Two open claims for one serial are refused. Required fields and the cost are checked on the server; the fork checked them only in the browser.
The list opens on all dates so that old open claims show.
Supplier suggestions returned one match at most (upstream bug, also in receivings and expenses); fixed here because a claim needs a supplier.
An employee with only the Warranties grant gets no item, customer or supplier suggestions, as in the fork.
Checked in a browser: scan, create, receive, filter, second scan, delete.

## Checkpoint 6
- [x] All tests pass; both modules work for admin and are hidden from an employee without grants

**Notes:** Checked in a browser and by an independent review; its findings are fixed: a second lookup replaces what the first filled in, a new claim is
refused while another is open for the serial, Enter in a text box no longer submits the claim, a typed but unknown customer, a received date without a
return status and a future sent date give an error, labor texts are stored as typed, and removing a labor transaction refreshes the list.

---

## Phase 7: Reports

Rules for all report tasks: pre-aggregate `sales_items`, `sales_payments` and `receivings_items` in subqueries (`AGENTS.md`, fan-out);
escape `lang()` strings embedded in SQL; register specific routes **before** the `reports/summary_(:any)`, `specific_(:any)` and similar catch-alls in
`app/Config/Routes.php`; gate menu links by the same permissions as the fork; extend `tests/Controllers/ReportsControllerTest.php`.
The source method names are in `rayyancctv:application/controllers/Reports.php`.

## Task 32: Report groundwork and current-month default

**Description:** Commit `0a2da8852`. Report date pickers default to the current month; prepare the listing section for the new reports.

**Acceptance criteria:**
- [x] Every date-input page opens with the first day of the current month to today
- [x] The listing has a section for the fork's reports (links are added by T33–T39)

**Verification:**
- [x] `ReportsControllerTest`: `testGetDateInput_DefaultsToCurrentMonth`
- [x] SV. Full suite 26 Dec 2026: 6010 tests, 10356 assertions, 0 failures

**Dependencies:** Checkpoint 5
**Files likely touched:** `app/Controllers/Reports.php`, `app/Views/reports/date_input.php`, `app/Views/partial/daterangepicker.php`, `app/Views/reports/listing.php`
**Estimated scope:** S

**Notes:** The shared date picker opens on the current month, so the sales, receivings, expenses and cash-up lists do too, as in the fork. Items and warranties keep all dates.
The date-and-time mode also starts on the first of the month (the fork missed it), and its "Today" preset no longer repeats the date.
The "Business Reports" panel shows only when the employee may open one of its reports.
The fork's stock type filter (same source commit) is added in its own commit.

## Task 33: Daily summary (store / lab / x-ray)

**Description:** Commits `fdb7290cc`, `5af7a7219`, `0d87abb17`, `84762fbfa`. Source `Summary_daily.php`, `Reports::summary_daily_{store,lab,xray}`.

**Acceptance criteria:**
- [x] Three reports: store (suppliers with category not in LAB/XRAY, expenses not in the lab/x-ray categories), lab, x-ray; columns date, sales, expenses, supplier payments, profit
- [x] Uses the supplier category ints from T6 instead of text names
- [x] Deleted expenses excluded; monthly expenses handled as in the fork

**Verification:**
- [x] Tests with fixture data for each of the 3 variants
- [x] Totals equal the fork's for 2 date ranges on the rehearsal DB (record them in `rehearsal-2.md`)
- [x] SV. Full suite 26 Dec 2026: 6018 tests, 10415 assertions, 0 failures

**Dependencies:** T6, T16, T27, T32
**Files likely touched:** `app/Models/Reports/Summary_daily.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`, `app/Language/en/Reports.php`
**Estimated scope:** M

**Notes:** Totals equal the fork's for four date ranges, see `docs/upgrade-from-rayyancctv/rehearsal-2.md`.
The columns are Revenue, Expenses, Supplier Payments and Profit. Monthly expenses have their own total and are taken off once at the end, not spread over the days, as in the fork.
Needs the `reports_sales` grant; the fork checked nothing. The lab and x-ray links show only when their category is set.
A department without a configured category has no rows, and its suppliers count for the store, so no payment is lost.

## Task 34: Balance sheet / cash in hand

**Description:** Commits `0f287faee`, `2b8a71890`, `49918ef09`, `41654931b`, `84762fbfa`. Source `Cash_in_hand.php`, `views/reports/balance_sheet.php`, `Reports::balance_sheet()`.

**Acceptance criteria:**
- [x] The balance sheet shows cash in hand and net profit as of today (corrected: the fork's sheet has no date range either, and past stock values are not stored); deleted expenses excluded; cash refunds included,
  both customer refunds and money back from suppliers (negative `suppliers_payments`, T23)
- [x] Totals equal the fork's on the rehearsal DB

**Verification:**
- [x] Fixture test for net profit; comparison recorded in `rehearsal-2.md`
- [x] SV. Full suite 26 Dec 2026: 6025 tests, 10442 assertions, 0 failures

**Dependencies:** T23, T27, T32
**Files likely touched:** `app/Models/Reports/Cash_in_hand.php`, `app/Views/reports/balance_sheet.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`
**Estimated scope:** M

**Notes:** Compared line by line with the fork in `docs/upgrade-from-rayyancctv/rehearsal-2.md`. Two lines differ on purpose: order discounts are not cash (36,344.59),
and discounts on receivings lower the payable (9,200.14), so the payable equals the supplier balances.
Net Worth is the fork's accumulated net profit. Opening balances of customers and suppliers are part of it. Needs the `reports_inventory` grant.

## Task 35: Customer statement

**Description:** Commit `6f60f6b2e`. `Reports::specific_customer_statement`, the extended `Specific_customer`, `views/reports/customer_details.php`, `public/css/reports.css`.
Master already has `Specific_customer`; keep the existing report working (use a separate method or model if the queries differ a lot).

**Acceptance criteria:**
- [x] Statement lists sales and payments with a running balance starting from the opening balance (T19)
- [x] The existing "specific customer" report output is unchanged

**Verification:**
- [x] Tests for both reports; totals compared on the rehearsal DB
- [x] SV. Full suite 26 Dec 2026: 6050 tests, 10559 assertions, 0 failures

**Dependencies:** T19, T32
**Files likely touched:** `app/Models/Reports/Specific_customer.php` (or a new `Customer_statement.php`), `app/Views/reports/customer_details.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`
**Estimated scope:** M

**Notes:** Uses the data of the customer ledger (T37), so its balance is `get_closing_balance()`. It is a true running balance with payments as rows of their own; the fork's was not, see `rehearsal-2.md`.
One view, `app/Views/reports/statement.php`, serves T35 and T36. The fork's sale type and payment type filters were dropped. `Specific_customer` is untouched and a test guards its report.

## Task 36: Supplier statement

**Description:** Same as T35 for suppliers: `Reports::specific_supplier_statement`, `Specific_supplier.php`, `views/reports/supplier_details.php`.

**Acceptance criteria:**
- [x] Statement lists receivings and payments with a running balance from the supplier opening balance
- [x] The existing "specific supplier" report output is unchanged

**Verification:**
- [x] Tests; totals compared on the rehearsal DB
- [x] SV. Full suite 26 Dec 2026: 6052 tests, 10569 assertions, 0 failures

**Dependencies:** T17, T23, T32
**Files likely touched:** `app/Models/Reports/Specific_supplier.php` (or a new `Supplier_statement.php`), `app/Views/reports/supplier_details.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`
**Estimated scope:** M

**Notes:** Uses the data of the supplier ledger (T38), so its balance is the supplier form's. Payments count on their own date. `Specific_supplier` (sales of a supplier's items) is untouched and a test guards its report.
The supplier picker lists every supplier category.

## Task 37: Customer ledger

**Description:** Commit `027318aa3`. `Reports::customer_ledger`, `Ledger_customer.php`, `views/reports/ledger.php` (shared with T38).

**Acceptance criteria:**
- [x] Debit/credit ledger with opening and closing balance for a customer and date range
- [x] Closing balance equals `Customer::get_closing_balance()` for the same end date

**Verification:**
- [x] Test asserting ledger closing balance = model closing balance
- [x] SV. Full suite 26 Dec 2026: 6045 tests, 10519 assertions, 0 failures

**Dependencies:** T19, T32
**Files likely touched:** `app/Models/Reports/Ledger_customer.php`, `app/Views/reports/ledger.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`
**Estimated scope:** M

**Notes:** Done before T35, because the statements reuse its data. The ledger equals `get_closing_balance()` for all 542 customers of the production copy, see `rehearsal-2.md`.
To make both agree at any date, `get_closing_balance()` now counts a payment on its own date (also before its sale), rounds per sale and adds only taxes that are not included in the price. Balances without a date did not change.
Opens from a book icon in the customer list, which needs the `reports` and `reports_customers` grants, as the page does.

## Task 38: Supplier ledger

**Description:** Commit `027318aa3`. `Reports::supplier_ledger`, `Ledger_supplier.php`, reusing `ledger.php`.

**Acceptance criteria:**
- [x] Debit/credit ledger with opening and closing balance for a supplier and date range; closing balance equals the supplier form balance (T17)

**Verification:**
- [x] Test like T37
- [x] SV. Full suite 26 Dec 2026: 6048 tests, 10518 assertions, 0 failures

**Dependencies:** T17, T37
**Files likely touched:** `app/Models/Reports/Ledger_supplier.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`
**Estimated scope:** S

**Notes:** Closing balances equal the supplier form for all 78 suppliers of the production copy, see `rehearsal-2.md`. A positive balance is what the shop owes, so receivings are debits, as in the fork.
Opens from a book icon in the supplier list, which needs the `reports` and `reports_suppliers` grants.

## Task 39: Installation & maintenance report

**Description:** The commit from T1. `Detailed_installation.php`, `Reports::summary_installation`. Route `reports/summary_installation` → `date_input_only`
**before** `reports/summary_(:any)`.

**Acceptance criteria:**
- [x] Lists completed sales containing items whose name or description includes "Installation & Maintenance", with date, receipt ID, customer, phone, amount, and a total
- [x] The `'Walk-in'` / `'Customer'` fallback text comes from `lang()` and is escaped in SQL; the GROUP BY is `ONLY_FULL_GROUP_BY`-safe

**Verification:**
- [x] `ReportsControllerTest`: `testSummaryInstallation_SumsDiscountedAmounts`
- [x] SV. Full suite 26 Dec 2026: 6053 tests, 10588 assertions, 0 failures

**Dependencies:** T32
**Files likely touched:** `app/Models/Reports/Detailed_installation.php`, `app/Controllers/Reports.php`, `app/Config/Routes.php`, `app/Language/en/Reports.php`
**Estimated scope:** S

**Notes:** Count and amount equal the fork's for three date ranges, see `rehearsal-2.md`. The walk-in name is added in PHP from `lang()`, so no translated text is part of the SQL.
Line descriptions are stored HTML-encoded by the register, so the text is searched with `&` and with `&amp;`. Needs the `reports_sales` grant, because it shows phone numbers.

## Task 40: Detailed receivings grouping fix

**Description:** Commits `3ea10d5ed`, `0d87abb17` (receiving quantity multiplier in totals). Check master's `Detailed_receivings` first.

**Acceptance criteria:**
- [x] Receiving totals include `receiving_quantity` (pack size), as in the fork; details are grouped per receiving

**Verification:**
- [x] Fixture test with `receiving_quantity > 1`
- [x] SV. Full suite 26 Dec 2026: 6055 tests, 10601 assertions, 0 failures

**Dependencies:** T32
**Files likely touched:** `app/Models/Reports/Detailed_receivings.php`, `app/Models/Receiving.php`
**Estimated scope:** XS

**Notes:** Totals already included the pack size and details were already grouped per receiving. Fixed what was left: two lines of the same item were shown as one,
the profit ignored the pack size, and refreshing the row of a deleted receiving crashed (now 404).

## Checkpoint 7
- [x] All tests pass; `rehearsal-2.md` shows every new report matching the fork for the same ranges (differences explained)

**Notes:** Full suite 26 Dec 2026: 6067 tests, 10618 assertions, 0 failures. A separate review found two defects, both fixed: fixed discounts on returned receivings, and
double-encoded comments on ledgers and statements. Later checkpoints need no stop: the owner asked on 26 Dec 2026 to continue and to be asked only about critical decisions.

---

## Phase 8: UI

## Task 41: Mobile layout, CSS, "List / New" sub-menu

**Description:** Commits `5041f7c38`, `2b8a71890` (header), and the fork's `Secure_Controller` sub-menu. Port the hand-written CSS (`public/css/{ospos,register,login,reports}.css` changes) into master's CSS sources; **not** `public/dist`.

**Acceptance criteria:**
- [x] Register, receiving, login and reports pages work at 375px and 1280px
- [x] Sales and Receivings menu items show "List" and "New" sub-items (data set in `Secure_Controller`, rendered by the header)

**Verification:**
- [x] `npm run build` succeeds
- [x] Manual: browser at both widths, no console errors (screenshots in the PR)
- [x] SV. Full suite 26 Dec 2026: 6058 tests, 10606 assertions, 0 failures

**Dependencies:** Checkpoint 7
**Files likely touched:** `app/Controllers/Secure_Controller.php`, `app/Views/partial/header.php`, `app/Views/partial/footer.php`, `app/Views/login.php`, CSS sources
**Estimated scope:** M

**Notes:** Checked at 375 px and 1280 px in the browser: no page scrolls sideways, wide tables scroll inside their own box. `npm run build` succeeds. The production build must be run on deploy.
The login page was already mobile-ready, so `login.css` and `login.php` need no change. The top bar uses CSS instead of the fork's second copy of the logout link.
Without the list grant (`reports_sales` / `reports_receivings`) the menu item stays a plain link.

## Task 42: Date picker simplification

**Description:** Commit `1e36b0dbe`. The fork simplified `datepicker_locale.php` for the sale/receiving date fields (T22, T24). Port only if
master's picker doesn't already behave the same.

**Acceptance criteria:**
- [x] Sale and receiving date fields use one consistent date-time picker that respects the locale date format

**Verification:**
- [x] Manual: pick a date on sale and receiving; the saved value is correct in two locales (en, de-DE)
- [x] SV. Full suite 26 Dec 2026: 6071 tests, 10630 assertions, 0 failures

**Dependencies:** T22, T24
**Files likely touched:** `app/Views/partial/datepicker_locale.php`, `app/Views/partial/header.php`
**Estimated scope:** S

**Notes:** Master's picker stays: other forms use its options, and the fork's replacement is a different library. Changed so that it behaves like the fork's: the time can be picked too, not only the day.
Month names and the first weekday were always English because the texts were stored under the wrong language key; fixed. Checked in the browser in `en` and `de-DE`. The date fields on the register and
receiving screens themselves stay the browser's own date field.

## Checkpoint 8
- [ ] All tests pass; UI reviewed by a human on desktop and phone

**Notes:** All tests pass. The screens were checked in a browser at 375 px and 1280 px, not yet by a person: still open for the owner.

---

## Phase 9: Verification

## Task 43: Automated checks and parity audit

**Description:** Prove nothing was left out and nothing is broken.

**Acceptance criteria:**
- [x] `composer test` has no failures beyond the baseline; `LanguageFilesTest` passes
- [ ] `php -l` (clean) and php-cs-fixer dry-run (not clean, see below) are clean on every PHP file changed since `origin/master`
- [x] `php spark routes` lists every new endpoint with the right verb (Labors, Warranties, balance sheet, ledgers, statements, installation, daily summary, payments)
- [x] `PORT_CHECKLIST.md` has no `todo` rows; all 44 commits are mapped
- [x] Every `+$lang` key from `git diff b4fadbf84 rayyancctv -- 'application/language/en-US/*'` and every new `public function` from
      `git diff -w b4fadbf84 rayyancctv -- application/controllers` has a matching CI4 key/action or a documented drop
- [x] `git grep -n -i "cleanup_db\|restore_db" -- app public tests tools` returns nothing, and the fork's encryption key is not in the branch

**Verification:**
- [x] Output of each command pasted into `docs/upgrade-from-rayyancctv/verification.md`

**Dependencies:** Checkpoint 8
**Files likely touched:** `docs/upgrade-from-rayyancctv/verification.md`, `PORT_CHECKLIST.md`
**Estimated scope:** S

**Changed openly (26 Dec 2026):** the php-cs-fixer dry run is not clean on whole files. Old code has findings and `AGENTS.md` forbids whole-file fixes, so only added lines
were reviewed. What is left there is alignment and similar, see `verification.md`. CI on GitHub could not run (billing lock).

## Task 44: Full upgrade rehearsal with side-by-side comparison

**Description:** Run the old app (the `rayyancctv` checkout, PHP 7.x container) on `ospos_old` and the new branch on `ospos_new`, both loaded from the
same production dump. Compare the results.

**Dump:** Use `ospos-2026-12-24-17-05-45.sql`. Do not use the December 23 stand-in.

**Acceptance criteria:**
- [x] Upgrade of `ospos_new` follows `RUNBOOK.md` exactly and succeeds
- [x] Same date ranges give the same numbers in both apps for: daily summary ×3, balance sheet, customer/supplier statements, customer/supplier ledgers,
      installation, summary sales, detailed receivings
- [x] Same values for 5 customer, 5 supplier and 5 labor balances, stock of 10 items, and receipts of 3 historical sales (one with an order discount, one return)
- [ ] Encrypted settings (SMTP/SMS) readable or re-entered (not testable, see below)

**Verification:**
- [x] Comparison table in `docs/upgrade-from-rayyancctv/rehearsal-final.md`; every difference is explained (intentional fix / DECIMAL rounding) or fixed

**Dependencies:** T43
**Files likely touched:** `docs/upgrade-from-rayyancctv/rehearsal-final.md`
**Estimated scope:** M (no app code)

**Notes:** the numbers are not the same everywhere; each difference is explained in `rehearsal-final.md`. Mail and SMS secrets are empty in the dump, so reading them was
not tested. Only one labor exists. Lab and x-ray reports have no data on this copy; fixtures in the tests cover them.

## Task 45: Manual smoke test and PR hand-over

**Description:** Final manual check as admin and as a limited employee, then open the PR.

**Acceptance criteria:**
- [x] Smoke checklist passes on `ospos_new`: sale (discounts, partial payment, edit, date, return, receipt), receiving (currency, cost price, payment, edit, delete, refund),
      items (wholesale, medical, filter, restore, CSV duplicate, EAN-8 barcode print), customer/supplier payments and balances, labors, warranties, monthly expense, settings, mobile menus
- [x] An employee without `labors`/`warranties`/`reports_receivings` grants gets "no access" on direct URLs
- [ ] `rayyancctv-ci4` pushed; PR opened against the fork's target branch (not upstream), describing per-task changes, intentional behavior changes, dropped items, test results against the baseline, and links to the runbook and rehearsal reports
- [x] `rayyancctv` and `backup/rayyancctv-before-linear-rewrite` are **not** deleted

**Verification:**
- [ ] Smoke checklist with ticks in the PR description

**Dependencies:** T44
**Files likely touched:** none (PR only)
**Estimated scope:** S

**Changed openly (26 Dec 2026):** `receivings_delete` does not exist. Deleting a receiving needs `reports_receivings` (T23). The supplier currency was dropped (T21), so it was not
tested. The smoke checklist is in `rehearsal-final.md`. Push and pull request wait for the owner.

## Checkpoint 9: Complete
- [ ] All acceptance criteria met
- [ ] Owner reviewed the PR and the rehearsal report
