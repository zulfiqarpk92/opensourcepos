# Upgrade from `rayyancctv` to `rayyancctv-ci4`

This runbook upgrades a shop that is still running the CodeIgniter 3 `rayyancctv` fork onto the CodeIgniter 4 branch. Work on a **copy** of the database first. Do not point this branch at production until the rehearsal is clean.

## 1. Back up

1. Dump the current database (`mysqldump`).
2. Copy the current application directory, including `application/config/config.php` (it holds the old encryption key) and `uploads/`.
3. Record the dump filename, time, and who took it.

Keep the dump off the production server if you can. The rehearsal in Task 10 uses a restored copy named `ospos_rehearsal`.

The 24 Dec 2026 rehearsal used the production dump
`ospos-2026-12-24-17-05-45.sql`. Results are in `rehearsal-1.md`.

## 2. Run the pre-flight checks

Load the dump into a scratch database, then:

```bash
mysql -u USER -p COPY_DB < docs/upgrade-from-rayyancctv/preflight.sql
```

The script reports:

- `ospos_migrations.version` (production is expected to be `20260831000000`)
- supplier counts per `category` (needed later to confirm the text-to-int mapping)
- orphan rows for every foreign key added in `app/Database/Migrations/sqlscripts/3.4.0_database_optimizations.sql`
- zero dates in every `DATE` / `DATETIME` / `TIMESTAMP` column

Any orphan row or non-zero `zero_dates` count is a finding. Empty orphan result sets and `zero_dates = 0` mean that check passed.

## 3. Fix findings on the copy

Fix the **copy**, not production, until the rehearsal succeeds. Typical fixes:

- Orphan foreign keys: restore the missing parent row, or set a nullable child column (`sales.customer_id`, `items.supplier_id`, `receivings.supplier_id`, `expenses.supplier_id`, `cash_up.close_employee_id`) to `NULL` when the parent is gone and the business record can stand without it. The fork often stores `0` instead of `NULL` for a missing supplier or employee; `0` is an orphan once the foreign key is added.
- Required employee/person orphans (`sales.employee_id`, `inventory.trans_user`, `grants.person_id`, and the other `NOT NULL` keys): reattach the row to a real employee/person. Do not invent IDs.
- Production-dump rehearsal (24 Dec 2026, `ospos-2026-12-24-17-05-45.sql`): set `receivings.supplier_id` 0 to `NULL` on receiving_id 213 and 214; set `inventory.trans_user` 0 to employee 1 on 73 sale-deletion rows. Re-check these on any later dump; do not assume the same rows exist there.
- Zero dates: replace `0000-00-00` / `0000-00-00 00:00:00` with a real timestamp. `ospos_suppliers_payments.payment_date` is also corrected by `20261218000001_RayyanSupplierPayments`, but other tables are not.

Re-run `preflight.sql` until it is clean. Write every manual fix into the rehearsal notes.

## 4. Record row counts

On the copy, before migrating, save `COUNT(*)` for every existing table. After the upgrade, those counts must match, except `ospos_sessions`. Also keep the preflight supplier-category counts.

## 5. Put the old encryption key into `.env`

The CI3 app reads the key from the `ENCRYPTION_KEY` environment variable, or from `$config['encryption_key']` in `application/config/config.php` when that variable is empty. Copy that existing value into the CI4 `.env` as:

```
encryption.key = <your-legacy-ci3-key>
```

`.env.example` already has an `encryption.key` line. Replace that line, do not add a second one.

Use the key already on the server. Do not generate a new key for the upgrade, and do not commit `.env` or the old `config.php` key. If the key is missing, encrypted settings (SMTP/SMS and similar) cannot be read after the upgrade. Login-time conversion re-encrypts those CI3 secrets when the old key is present.

Also set `app.allowedHostnames` and the database credentials for the copy.

## 6. Deploy the new branch and log in

1. Point the CI4 app at the copy database.
2. Deploy `rayyancctv-ci4` (or the rehearsal checkout), then run `npm install` and `npm run build`. Without the build, pages have no scripts.
3. Open the login page and sign in. Login runs `MY_Migration::runLocked()`, which:
   - clamps the fork's CI3 version `20260831000000` to `20200819000000` so upstream migrations after August 2020 still run
   - converts `ospos_suppliers.category` text values to integers (`20210421000000`) before master's `MODIFY category tinyint(1)`
   - applies the remaining upstream migrations
   - creates or corrects `ospos_suppliers_payments` and the shared custom columns

Do **not** run `php spark migrate --all`. If you run Spark by hand on an already-converted CI4 migrations table, use `php spark migrate -n App`.

## 7. Verify

1. `writable/logs/` has no migration errors.
2. `ospos_migrations` lists every upstream migration from 2020-11 through 2026-12, plus `20210421000000`, `20261218000001`, and `20261218000002`.
3. Table row counts match the pre-upgrade counts, except `ospos_sessions`.
4. Supplier counts per category match the mapping from the preflight category names (`Store`/`0` → 0, `1` → 1, configured lab name → 2, configured x-ray name → 3).
5. Custom columns (`items.wsale_price`, `customers.init_balance`, `suppliers.init_balance`, `expenses.is_monthly`, `inventory.source` / `source_id`, payment rows) still hold their data.
6. Spot-check login, a sale receipt, and a receiving.

## 8. Re-enter SMTP/SMS secrets if they are unreadable

If mail or SMS settings fail to decrypt after the upgrade, the `.env` key does not match the key that encrypted those values. Put the original CI3 key back into `encryption.key`, or re-enter the SMTP and SMS secrets in Settings and save.

## 9. After the cutover

1. The old encryption key is in the published `rayyancctv` branch. Set a new `encryption.key` and enter the SMTP and SMS secrets again.
2. The Backup button of the old app is gone. Schedule a `mysqldump` of the database and copy it to another machine.

## Rollback

Restore the database dump and the previous application directory. The CI4 migrations are not reversed automatically.
