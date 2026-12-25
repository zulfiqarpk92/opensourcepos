# Implementation Plan: Port `rayyancctv` customizations onto a new branch from `master`

Task list: [`tasks/todo.md`](todo.md) (45 tasks, 10 checkpoints). Each task there has its own
acceptance criteria, verification steps, dependencies and file list.

## Overview

`rayyancctv` is a private fork of OpenSourcePOS: 44 commits (the last is `f6e243b12`), built on
upstream commit `b4fadbf84` (Aug 2020, **CodeIgniter 3**, code in `application/`). `master` is 2,142
commits ahead and runs on **CodeIgniter 4.7 / PHP 8.2+** (code in `app/`). None of the commits will
apply, so every customization is **re-implemented** on master in a new branch `rayyancctv-ci4`. The
production database also has to upgrade cleanly from the fork's schema to master's schema plus the
custom tables and columns, without losing data.

The customizations cover supplier and customer payments and opening balances, editing completed sales
and receivings, order-level discounts, wholesale and "medical" item pricing, a receivings list,
currency conversion on receivings, a monthly-expense flag, two new modules (Labors, Warranties), and
seven reports (daily summary store/lab/x-ray, balance sheet, customer/supplier statements,
customer/supplier ledgers, installation & maintenance), plus mobile layout tweaks.

## Required reading for every implementing agent

1. **`AGENTS.md` on master.** It is mandatory. It sets the routing verb prefixes (`getX`/`postX`), the
   transaction rules, `ONLY_FULL_GROUP_BY` pre-aggregation, escaping, POST-only for state changes,
   one model per table, language-key parity across 46 locales, and test naming.
2. This file (decisions and risks), then your task in `todo.md`.

### Reading the source

```bash
git show rayyancctv:<path>                         # final state of a source file
git diff -w b4fadbf84 rayyancctv -- <paths>        # what the fork changed (ALWAYS use -w:
                                                   # Sales.php, Customer.php, receipt_default.php
                                                   # were re-indented, so raw diffs are mostly noise)
git show -w <sha> -- . ':!public/dist' ':!composer.lock'   # one commit
```

### CI3 to CI4 translation

| CI3 (`rayyancctv`) | CI4 (`master`) |
|---|---|
| `application/controllers/Foo.php`, `public function save()` | `app/Controllers/Foo.php`, `public function postSave()` |
| `application/models/Foo.php`, `$this->db->from(...)` | `app/Models/Foo.php`, `$this->db->table(...)` / `$this->builder()` |
| `application/models/reports/Foo.php` | `app/Models/Reports/Foo.php` |
| `application/views/x/y.php`, `$this->lang->line('m_k')` | `app/Views/x/y.php`, `lang('M.k')`, `esc()` everything |
| `application/language/en-US/foo_lang.php` `$lang["foo_bar"]` | `app/Language/en/Foo.php` `'bar' => '...'` and `''` in every other locale (`tools/add-lang-keys.php`, Task 4) |
| `application/config/routes.php` | `app/Config/Routes.php` (specific routes **before** catch-alls like `reports/summary_(:any)`) |
| `application/config/autoload.php` model list | `model(Foo::class)` in the controller |
| `$this->input->post('x')` | `$this->request->getPost('x', FILTER_...)`; numbers via `parse_decimals()` once |
| CI3 migration + `sqlscripts/*.sql` | `app/Database/Migrations/YYYYMMDDHHMMSS_Name.php` (CI4 `Migration`) |

## Architecture Decisions

1. **Branch:** `rayyancctv-ci4` from `origin/master`, in the worktree `../opensourcepos-ci4`. It is never merged upstream.
2. **The customizations go into core** (`app/Controllers`, `app/Models`, ...), not into `app/Plugins/`. This is a private
   fork, and the core/plugin boundary in `AGENTS.md` protects upstream. Labors and Warranties could be moved
   to plugins later.
3. **Port behavior, not text.** Where master already does something, keep master's version and add only what is
   missing. Every feature task starts with a "check master first" step.
4. **Supplier category uses master's model** (decided by the owner). `ospos_suppliers.category` stays master's
   `tinyint(1)` with `GOODS_SUPPLIER = 0` and `COST_SUPPLIER = 1`. The fork's text values are converted by a
   migration: `'0'`, `''` and `'Store'` become `0`, `'1'` becomes `1`, the configured `lab_category` name becomes the new
   constant `LAB_SUPPLIER = 2`, and the `xray_category` name becomes `XRAY_SUPPLIER = 3`. Any other value becomes `0` and is
   logged. The conversion **must be dated before** master's `20210422000000_database_optimizations` migration
   (`20210421000000_RayyanSupplierCategoryToInt`), because that migration runs
   `MODIFY category tinyint(1) NOT NULL`. That statement would fail on text values, or quietly turn them all into 0. (Task 6)
5. **Old migration version is clamped.** Master's `MY_Migration::migrateTable()` marks every migration dated on or before
   the single CI3 version number as already run. Production's CI3 version is `20260831000000` (the fork's warranties
   migration), which would skip 22 real upstream migrations, including the CodeIgniter 4 conversion. Custom CI3
   versions are clamped to `20200819000000`, the fork's last upstream migration. (Task 5)
6. **Migrations for custom schema are idempotent and corrective.** On production, the custom tables and columns
   already exist. New migrations use `IF NOT EXISTS` / `fieldExists()` / `INSERT IGNORE` to create them on fresh installs,
   **and** explicit `ALTER`s to fix them on production. Those fixes are: `DOUBLE(22,0)` amounts become `DECIMAL(15,2)`,
   `ON UPDATE CURRENT_TIMESTAMP` is removed from `suppliers_payments.payment_date`, and zero dates are replaced.
   Shared columns land first (Task 7–8). Module tables ship with their module (Tasks 28, 30).
7. **One model per table.** `ospos_suppliers_payments` gets `Supplier_payment`, `ospos_labors_payments` gets
   `Labor_payment`, `ospos_warranties` gets `Warranty`. Customer payments stay in `ospos_sales_payments` (as in the
   fork), owned by master's existing sales payment model or `Sale` model. Queries the fork ran on other models' tables
   (e.g. `Supplier` reading `receivings`) move to the owning model.
8. **Not ported** (each gets a `dropped` row with its reason in `PORT_CHECKLIST.md`):
   - `Config::cleanup_db()` (empties all business tables) and `Config::restore_db()` (runs any SQL from
     `uploads/ospos.sql` with no guard): **dangerous; never port.**
   - Hard-coded encryption key in `application/config/config.php`: **secret; never commit.**
   - `public/dist/**` (about 150k lines of compiled CSS/JS; master builds assets with `npm run build`), `composer.lock`, `bower.json`,
     `.vscode/`, `public/license/LICENSE`, `database/AddSupplierPaymentTable.sql`, empty `application/config/app.php`.
   - `public/index.php` dotenv loader, the global `dump()` helper, the `ENVIRONMENT = development` default; `config/database.php`, `hooks.php`.
   - `views/barcodes/Ean8.php` (master uses picqer; EAN-8 printing is checked in Task 45 instead).
   - `ALTER suppliers.category VARCHAR(50)` from the fork's wholesale script (replaced by decision 4).
   - `ospos_modules.active`: nothing in the fork reads it. Don't add it on fresh installs; leave it on production.
9. **Language:** strings go into `app/Language/en/` (master renamed `en-US` to `en`). Each new key also gets `''` in the
   other 45 locales, including `en-GB`, using `tools/add-lang-keys.php`.
10. **Module icons:** master loads `public/images/menubar/{module_id}.svg`. Labors and Warranties need SVG icons; the
    fork's PNGs won't load.
11. **Environment:** master needs PHP `>=8.2.36 <8.3 || >=8.3.37 <8.4 || >=8.4.28 <8.5 || >=8.5.13`. The host has 8.5.8,
    which is **too old**. Use master's `docker-compose.dev.yml` or a devilbox PHP container that matches. The old app (for the
    side-by-side rehearsal) needs PHP 7.x in a **separate** container (`rayyancctv`'s own `docker-compose.yml`),
    because devilbox runs one PHP version at a time.

## Dependency graph

```
T1 save WIP ── T2 worktree+env ── T3 checklist ── T4 lang tool
                                      │
          ┌───────────────────────────┴──────────────── Phase 1 (upgrade path, highest risk) ─┐
          T5 clamp CI3 version   T6 supplier category→int   T7 suppliers_payments   T8 shared columns+config keys
          └──────────────── T9 pre-flight checks + runbook ── T10 migration-only rehearsal ────┘
                                      │  CHECKPOINT 1 (human go/no-go)
        ┌─────────────────────────────┼──────────────────────────────┐
   Phase 2 settings/items        Phase 6 Labors/Warranties      (independent of 2–5)
   T11–T15                       T28–T31
        │
   Phase 3 suppliers/customers T16–T19
        │
   Phase 4 receivings T20–T23
        │
   Phase 5 sales/expenses T24–T27
        └──────────────┬───────────────┘
                 Phase 7 reports T32–T40 (needs 3–6)
                       │
                 Phase 8 UI T41–T42
                       │
                 Phase 9 verification T43–T45
```

## Task List (index; details in `todo.md`)

### Phase 0: Setup
- [x] T1 Commit the uncommitted Installation report on `rayyancctv` (done: `f6e243b12`)
- [x] T2 Create worktree, matching PHP environment, baseline test run
- [x] T3 Traceability checklist (`PORT_CHECKLIST.md`)
- [x] T4 Language-key helper script
### Checkpoint 0: baseline recorded; human confirms the environment works

### Phase 1: Upgrade path (fail fast)
- [x] T5 Clamp custom CI3 migration versions in `MY_Migration`
- [x] T6 Supplier category text→int conversion migration + constants
- [x] T7 `suppliers_payments` table migration + `Supplier_payment` model
- [x] T8 Shared columns (items, customers, suppliers, expenses, inventory) + new config keys migration
- [x] T9 Pre-flight data checks + upgrade runbook
- [x] T10 Migration-only rehearsal on a copy of the production DB (`ospos-2026-12-24-17-05-45.sql`)
### Checkpoint 1: production copy upgrades cleanly; **human go/no-go before any feature work**.

### Phase 2: Settings and items
- [x] T11 Settings page: medical pricing, lab/x-ray categories, receiving new-price, cash-only payments, Karachi timezone
- [x] T12 Small sale/item fixes (return invoice number, CSV import duplicates) — dropped; master already behaves correctly
- [x] T13 Item wholesale price
- [x] T14 Item medical pricing fields
- [x] T15 Items list: product/service filter, hidden columns, restore deleted
### Checkpoint 2

### Phase 3: Suppliers and customers
- [x] T16 Supplier payments (add/delete)
- [x] T17 Supplier form: opening/outstanding balance, purchase history, lab/x-ray category
- [ ] T18 Customer payments
- [ ] T19 Customer opening and closing balance
### Checkpoint 3

### Phase 4: Receivings
- [ ] T20 Receivings list (manage page)
- [ ] T21 Receiving save: cost price update, currency conversion, inventory source, return quantity, temp items
- [ ] T22 Edit a completed receiving + set receiving date
- [ ] T23 Receiving delete consistency, receiving payments, cash refund
### Checkpoint 4

### Phase 5: Sales and expenses
- [ ] T24 Edit a completed sale without losing payments + set sale date
- [ ] T25 Order-level discount
- [ ] T26 Receipt: discounts, closing balance, no-customer invoices
- [ ] T27 Sale payment edit screen, wholesale price in register, monthly expense flag
### Checkpoint 5: end-to-end money flows correct

### Phase 6: New modules (can run in parallel with Phases 2–5 after Checkpoint 1)
- [ ] T28 Labors: schema, models, language, module registration
- [ ] T29 Labors: controller, views, payments, icon
- [ ] T30 Warranties: schema, model, language, module registration
- [ ] T31 Warranties: controller, views, icon
### Checkpoint 6

### Phase 7: Reports
- [ ] T32 Report routes/menu groundwork + current-month default date range
- [ ] T33 Daily summary (store / lab / x-ray)
- [ ] T34 Balance sheet / cash in hand
- [ ] T35 Customer statement
- [ ] T36 Supplier statement
- [ ] T37 Customer ledger
- [ ] T38 Supplier ledger
- [ ] T39 Installation & maintenance report
- [ ] T40 Detailed receivings grouping fix
### Checkpoint 7: report totals match the old app

### Phase 8: UI
- [ ] T41 Mobile layout, CSS, Sales/Receivings "List / New" sub-menu
- [ ] T42 Date picker simplification
### Checkpoint 8

### Phase 9: Verification
- [ ] T43 Automated checks + parity audit
- [ ] T44 Full upgrade rehearsal with side-by-side comparison against the old app
- [ ] T45 Manual smoke test + PR hand-over
### Checkpoint 9 (complete): all acceptance criteria met, ready for owner review

## Parallelization

- **Must be sequential:** Phase 0 → Phase 1 → Checkpoint 1. Migrations (T5–T8, T28, T30) must not be built in
  parallel, because they share the migration timeline.
- **Safe to parallelize after Checkpoint 1:** Phase 6 (Labors/Warranties) alongside Phases 2–5; within Phase 7, T35–T40
  once T32 is done.
- **Needs coordination:** Phases 3–5 all touch `Sale`, `Receiving`, `Supplier` and `Customer` models and
  `tabular_helper.php`, so run them in order in one session or merge often.

## Risks and Mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| CI3 version `20260831000000` makes master skip 22 upstream migrations | High | T5 clamp + test; proven in T10 |
| `database_optimizations` turns text supplier categories into 0 (losing the lab/x-ray split) or fails | High | T6 conversion dated `20210421000000`; T10 checks counts per category |
| `database_optimizations` adds foreign keys and a unique index; orphan rows in production make it fail | High | T9 pre-flight orphan queries; fix data on the copy first; T10 |
| Zero dates (`0000-00-00`) in custom tables break `ALTER`s under MySQL 8 strict mode (collation/utf8mb4 migrations) | High | T9 detects; T7/T8 corrective `UPDATE`s run before structural changes |
| Custom migrations re-run on production where the objects exist | Med | Idempotent + corrective migrations (decision 6) |
| Fork report SQL fails `ONLY_FULL_GROUP_BY` or double-counts across joins | High | Rewrite with pre-aggregated subqueries; T44 compares totals against the old app |
| Hard-coded 64-char encryption key: master treats it as a CI4 key and skips converting CI3-encrypted settings | Med | Runbook (T9): key goes into `.env` only; re-enter SMTP/SMS secrets if unreadable |
| Dangerous `cleanup_db` / `restore_db` gets ported by accident | High | Decision 8; T3 pre-marks them dropped; T43 greps for them |
| Host PHP 8.5.8 can't install master's dependencies | Med | Decision 11; T2 |
| 46 locales need key parity | Low | T4 tool; `LanguageFilesTest` in every task |
| Master already has overlapping features (restore deleted items, receipts without customer) | Low | "Check master first" step in each task; branch `feat/restore-deleted-records` |

## Open Questions (owner input; defaults are used if there is no answer)

- **Labor payment amounts:** production stores `DOUBLE(22,0)` (whole numbers). The default is to convert to `DECIMAL(15,2)`; existing
  values are kept as they are.
- **Supplier category values that are neither `'0'`, `'1'`, `'Store'` nor the configured lab/x-ray names:** the default
  maps them to Goods (0) and lists them in the T10 report for review.
- **Production DB dump for T10/T44:** the owner provided `ospos-2026-12-24-17-05-45.sql`.
  Task 10 used that dump. Task 44 should use the same file. Agents must never connect to production.
