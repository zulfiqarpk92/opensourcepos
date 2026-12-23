-- Pre-flight checks for upgrading a rayyancctv (CI3) database to rayyancctv-ci4.
-- Run against a COPY of the database, never against production.
-- Every statement is a SELECT. Empty orphan/zero-date result sets mean that check passed.

SELECT 'ospos_migrations.version' AS check_name, version
FROM ospos_migrations;

SELECT category, COUNT(*) AS supplier_count
FROM ospos_suppliers
GROUP BY category;

-- Foreign keys added by app/Database/Migrations/sqlscripts/3.4.0_database_optimizations.sql
SELECT 'ospos_customers.person_id' AS fk_check, c.person_id AS orphan_id
FROM ospos_customers c
LEFT JOIN ospos_people p ON p.person_id = c.person_id
WHERE p.person_id IS NULL;

SELECT 'ospos_customers_points.person_id' AS fk_check, cp.person_id AS orphan_id
FROM ospos_customers_points cp
LEFT JOIN ospos_customers c ON c.person_id = cp.person_id
WHERE c.person_id IS NULL;

SELECT 'ospos_sales.customer_id' AS fk_check, s.sale_id, s.customer_id AS orphan_id
FROM ospos_sales s
LEFT JOIN ospos_customers c ON c.person_id = s.customer_id
WHERE s.customer_id IS NOT NULL AND c.person_id IS NULL;

SELECT 'ospos_sales.employee_id' AS fk_check, s.sale_id, s.employee_id AS orphan_id
FROM ospos_sales s
LEFT JOIN ospos_employees e ON e.person_id = s.employee_id
WHERE e.person_id IS NULL;

SELECT 'ospos_sales_payments.employee_id' AS fk_check, sp.payment_id, sp.employee_id AS orphan_id
FROM ospos_sales_payments sp
LEFT JOIN ospos_employees e ON e.person_id = sp.employee_id
WHERE e.person_id IS NULL;

SELECT 'ospos_receivings.employee_id' AS fk_check, r.receiving_id, r.employee_id AS orphan_id
FROM ospos_receivings r
LEFT JOIN ospos_employees e ON e.person_id = r.employee_id
WHERE e.person_id IS NULL;

SELECT 'ospos_receivings.supplier_id' AS fk_check, r.receiving_id, r.supplier_id AS orphan_id
FROM ospos_receivings r
LEFT JOIN ospos_suppliers s ON s.person_id = r.supplier_id
WHERE r.supplier_id IS NOT NULL AND s.person_id IS NULL;

SELECT 'ospos_inventory.trans_user' AS fk_check, i.trans_id, i.trans_user AS orphan_id
FROM ospos_inventory i
LEFT JOIN ospos_employees e ON e.person_id = i.trans_user
WHERE e.person_id IS NULL;

SELECT 'ospos_grants.person_id' AS fk_check, g.person_id, g.permission_id
FROM ospos_grants g
LEFT JOIN ospos_employees e ON e.person_id = g.person_id
WHERE e.person_id IS NULL;

SELECT 'ospos_expenses.employee_id' AS fk_check, x.expense_id, x.employee_id AS orphan_id
FROM ospos_expenses x
LEFT JOIN ospos_employees e ON e.person_id = x.employee_id
WHERE x.employee_id IS NOT NULL AND e.person_id IS NULL;

SELECT 'ospos_expenses.supplier_id' AS fk_check, x.expense_id, x.supplier_id AS orphan_id
FROM ospos_expenses x
LEFT JOIN ospos_suppliers s ON s.person_id = x.supplier_id
WHERE x.supplier_id IS NOT NULL AND s.person_id IS NULL;

SELECT 'ospos_employees.person_id' AS fk_check, e.person_id AS orphan_id
FROM ospos_employees e
LEFT JOIN ospos_people p ON p.person_id = e.person_id
WHERE p.person_id IS NULL;

SELECT 'ospos_cash_up.open_employee_id' AS fk_check, c.cashup_id, c.open_employee_id AS orphan_id
FROM ospos_cash_up c
LEFT JOIN ospos_employees e ON e.person_id = c.open_employee_id
WHERE e.person_id IS NULL;

SELECT 'ospos_cash_up.close_employee_id' AS fk_check, c.cashup_id, c.close_employee_id AS orphan_id
FROM ospos_cash_up c
LEFT JOIN ospos_employees e ON e.person_id = c.close_employee_id
WHERE c.close_employee_id IS NOT NULL AND e.person_id IS NULL;

SELECT 'ospos_items.supplier_id' AS fk_check, i.item_id, i.supplier_id AS orphan_id
FROM ospos_items i
LEFT JOIN ospos_suppliers s ON s.person_id = i.supplier_id
WHERE i.supplier_id IS NOT NULL AND s.person_id IS NULL;

SELECT 'ospos_suppliers.person_id' AS fk_check, s.person_id AS orphan_id
FROM ospos_suppliers s
LEFT JOIN ospos_people p ON p.person_id = s.person_id
WHERE p.person_id IS NULL;

-- Zero dates in every DATE / DATETIME / TIMESTAMP column on the fork schema
SELECT 'ospos_attribute_values.attribute_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_attribute_values
WHERE attribute_date IS NOT NULL AND CAST(attribute_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_cash_up.close_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_cash_up
WHERE close_date IS NOT NULL AND CAST(close_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_cash_up.open_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_cash_up
WHERE open_date IS NOT NULL AND CAST(open_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_customers.date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_customers
WHERE CAST(`date` AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_expenses.date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_expenses
WHERE `date` IS NOT NULL AND CAST(`date` AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_giftcards.record_time' AS column_name, COUNT(*) AS zero_dates
FROM ospos_giftcards
WHERE CAST(record_time AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_inventory.trans_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_inventory
WHERE CAST(trans_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_labors.created_at' AS column_name, COUNT(*) AS zero_dates
FROM ospos_labors
WHERE CAST(created_at AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_labors_payments.payment_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_labors_payments
WHERE CAST(payment_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_receivings.receiving_time' AS column_name, COUNT(*) AS zero_dates
FROM ospos_receivings
WHERE CAST(receiving_time AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_sales.sale_time' AS column_name, COUNT(*) AS zero_dates
FROM ospos_sales
WHERE CAST(sale_time AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_sales_payments.payment_time' AS column_name, COUNT(*) AS zero_dates
FROM ospos_sales_payments
WHERE CAST(payment_time AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_suppliers_payments.payment_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_suppliers_payments
WHERE CAST(payment_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_warranties.received_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_warranties
WHERE received_date IS NOT NULL AND CAST(received_date AS CHAR) LIKE '0000-00-00%';

SELECT 'ospos_warranties.sent_date' AS column_name, COUNT(*) AS zero_dates
FROM ospos_warranties
WHERE CAST(sent_date AS CHAR) LIKE '0000-00-00%';
