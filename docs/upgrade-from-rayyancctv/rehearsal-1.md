# Rehearsal 1: migration-only upgrade

**Status: real production dump.** This rehearsal used `ospos-2026-12-24-17-05-45.sql`.
The earlier December 23 file was a stand-in and is not the source of these counts.

## Dump

| Field | Value |
|---|---|
| File | `/Users/zulfiqarali/Downloads/ospos-2026-12-24-17-05-45.sql` |
| SHA-256 | `8d5744346dc97dbfb073c6e61dc5279b3fd921f81342852e2105c376ef4c55d5` |
| Size / time | 16,399,069 bytes, 24 Dec 2026 17:05 |
| Role | Production dump supplied by the owner |
| Target DB | `ospos_rehearsal` on the CI4 MariaDB container |
| Dump file | Left unchanged in Downloads |

The dump has 3,864 sales and 1,977 items. The December 23 stand-in had 761 sales and 692 items.

## Import

A straight import of an OSPOS backup can fail because tables are created before their
foreign-key parents exist. The copy was loaded with `FOREIGN_KEY_CHECKS=0`. The dump
file itself was not edited. Import finished with 43 tables and
`ospos_migrations.version = 20260831000000`.

## Preflight (before fixes)

- `ospos_migrations.version` = `20260831000000`
- Supplier categories: all 78 suppliers were `0` (`tinyint(4)` already)
- `lab_category` and `xray_category` were empty
- Zero dates: none
- Orphans:
  - `ospos_receivings.supplier_id = 0` on receiving_id 213 and 214
  - `ospos_inventory.trans_user = 0` on 73 rows (sale-deletion inventory adjustments)

## Fixes applied on the copy only

1. `UPDATE ospos_receivings SET supplier_id = NULL WHERE supplier_id = 0;`
   (`supplier_id` is nullable; 0 is not a real supplier.)
2. `UPDATE ospos_inventory SET trans_user = 1 WHERE trans_user = 0;`
   (`trans_user` is `NOT NULL`; employee 1 exists. The runbook forbids inventing IDs.)

Preflight after those fixes was clean.

The dump admin password was not provided. Dump credentials were left unchanged.
`POST /migrate` without those credentials returned 401, as designed.

## Migration

- The CI4 app was pointed at `ospos_rehearsal` only.
- `GET /login` converted the CI3 migrations table and clamped `20260831000000` to
  `20200819000000`. After that conversion the history table listed 24 versions,
  ending at `20200819000000`.
- Remaining App migrations were applied with `php spark migrate -n App` on the
  already-converted copy. Spark reported `Migrations complete.`
- `ospos_migrations` then listed all 52 App migration files, including every
  upstream version from `20201108100000` through `20261217000000`, plus
  `20210421000000`, `20261218000001`, and `20261218000002`.
- `writable/logs/` had no new migration error file. Older Mailchimp decrypt
  errors from 23–24 Dec 2026 were already present and are unrelated.
- After migration, `/login` showed `Welcome to OSPOS!` and `isLatest: true`.
- Supplier categories stayed `0` (78). `ospos_suppliers.category` is now `tinyint(1)`.
- The rehearsal `.env` already held a 64-character CI4 `encryption.key`, so
  `ConvertToCI4` did not re-encrypt CI3 secrets. Production cutover still needs
  the original CI3 key in `.env`, or SMTP/SMS secrets re-entered if they fail
  to decrypt.

## Row counts

Business tables kept their row counts. Config and permission tables grew because
upstream migrations insert keys, modules, and grants.

| Table | Before | After | Notes |
|---|---:|---:|---|
| ospos_sales | 3864 | 3864 | unchanged |
| ospos_sales_items | 14959 | 14959 | unchanged |
| ospos_sales_payments | 4390 | 4390 | unchanged |
| ospos_receivings | 1116 | 1116 | unchanged |
| ospos_receivings_items | 4580 | 4580 | unchanged |
| ospos_items | 1977 | 1977 | unchanged |
| ospos_customers | 542 | 542 | unchanged |
| ospos_suppliers | 78 | 78 | unchanged |
| ospos_suppliers_payments | 591 | 591 | unchanged |
| ospos_inventory | 24612 | 24612 | unchanged |
| ospos_people | 623 | 623 | unchanged |
| ospos_employees | 2 | 2 | unchanged |
| ospos_expenses | 529 | 529 | unchanged |
| ospos_labors | 1 | 1 | unchanged |
| ospos_labors_payments | 3 | 3 | unchanged |
| ospos_warranties | 13 | 13 | unchanged |
| ospos_sessions | 246 | 1 | expected; session storage changed |
| ospos_migrations | 1 | 52 | CI3 version row replaced by CI4 history |
| ospos_app_config | 128 | 141 | new keys from upstream and Rayyan migrations |
| ospos_modules | 20 | 21 | upstream module insert (`plugins`) |
| ospos_permissions | 38 | 39 | upstream permission insert (`plugins`) |
| ospos_grants | 33 | 34 | grant for the new permission |
| ospos_plugin_config | — | 0 | new table |
| ospos_plugin_migrations | — | 0 | new table |

Every other pre-existing table kept its before count.

Custom data after migration:

- `SUM(items.wsale_price)` = 8725127.55 (same as before)
- `SUM(customers.init_balance)` = 0.00 (same as before)
- `SUM(suppliers.init_balance)` = 0.00 (same as before)
- `SUM(suppliers_payments.amount_tendered)` = 51871297.42
  (before: 51871297.417; `DOUBLE` to `DECIMAL(15,2)` rounded to cents)
- `SUM(expenses.is_monthly)` = 6 (same as before)
- `customers.init_balance` / `suppliers.init_balance` converted from `DOUBLE` to `DECIMAL(15,2)`
- `suppliers_payments.amount_tendered` converted to `DECIMAL(15,2)`
- `suppliers_payments.payment_date` is `DATETIME`
- `medical_pricing` stayed `0`; `receiving_calculate_new_price` stayed `1`

No supplier category values needed review: every row was already `0`, and the
lab/x-ray config names were empty.

## Checkpoint 1

The production-copy upgrade is clean on this dump. Phase 2 still waits for a
human go/no-go. Task 44 should use this same dump, not the December 23 stand-in.
