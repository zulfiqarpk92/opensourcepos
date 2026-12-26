<?php

namespace App\Models\Reports;

use App\Libraries\Tax_lib;
use App\Models\Sale;
use CodeIgniter\Database\BaseBuilder;
use Config\OSPOS;

/**
 * Sales, expenses and supplier payments per day, for the store, the lab or the x-ray department.
 *
 * Inputs: start_date, end_date, sale_type, location_id and report_for (store, lab or xray).
 */
class Summary_daily extends Report
{
    public const DEPARTMENTS = ['store', 'lab', 'xray'];

    private const SUPPLIER_CATEGORIES = ['lab' => LAB_SUPPLIER, 'xray' => XRAY_SUPPLIER];

    public function getDataColumns(): array
    {
        return [
            ['date'      => lang('Reports.date'), 'sortable' => false],
            ['sales'     => lang('Reports.revenue'), 'sorter' => 'number_sorter'],
            ['expenses'  => lang('Reports.expenses'), 'sorter' => 'number_sorter'],
            ['spayments' => lang('Reports.spayments'), 'sorter' => 'number_sorter'],
            ['profit'    => lang('Reports.profit'), 'sorter' => 'number_sorter'],
        ];
    }

    /**
     * One row per day. Monthly expenses are kept apart from the profit of their day.
     */
    public function getData(array $inputs): array
    {
        if ($inputs['report_for'] !== 'store' && !isset($this->departmentCategories()[$inputs['report_for']])) {
            return [];
        }

        $days = [];

        foreach ([$this->getSales($inputs), $this->getExpenses($inputs), $this->getSupplierPayments($inputs)] as $rows) {
            foreach ($rows as $row) {
                $days[$row['date']] = $row + ($days[$row['date']] ?? []);
            }
        }

        ksort($days);

        return array_values(array_map(static function (array $day): array {
            $day += ['sales' => '0', 'expenses' => '0', 'monthly' => '0', 'spayments' => '0'];
            $day['profit'] = bcsub(bcsub($day['sales'], $day['expenses'], 2), $day['spayments'], 2);

            return $day;
        }, $days));
    }

    public function getSummaryData(array $inputs): array
    {
        return $this->summarize($this->getData($inputs));
    }

    /**
     * Totals of the rows of getData(), with the monthly expenses taken off the profit.
     */
    public function summarize(array $days): array
    {
        $total = static fn (string $column): string => array_reduce($days, static fn (string $sum, array $day): string => bcadd($sum, $day[$column], 2), '0.00');

        return [
            'revenue'   => $total('sales'),
            'expenses'  => $total('expenses'),
            'spayments' => $total('spayments'),
            'monthly'   => $total('monthly'),
            'profit'    => bcsub($total('profit'), $total('monthly'), 2),
        ];
    }

    private function getSales(array $inputs): array
    {
        $decimals = totals_decimals();
        $total = 'SUM(' . Sale::lineTotalSql('sales_items.', $decimals) . ')';
        // Compiled first, because compiling a query clears the table aliases of the connection
        $taxes = $this->db->table('sales_items_taxes')
            ->select('sale_id, item_id, line, SUM(item_tax_amount) AS tax')
            ->where('tax_type', Tax_lib::TAX_TYPE_EXCLUDED)
            ->groupBy('sale_id, item_id, line')
            ->getCompiledSelect();
        $builder = $this->db->table('sales_items AS sales_items')
            ->join('sales AS sales', 'sales.sale_id = sales_items.sale_id')
            ->join('items AS items', 'items.item_id = sales_items.item_id');

        if (empty(config(OSPOS::class)->settings['tax_included'])) {
            $builder->join("({$taxes}) AS taxes", 'taxes.sale_id = sales_items.sale_id AND taxes.item_id = sales_items.item_id AND taxes.line = sales_items.line', 'left', false);
            $total .= ' + IFNULL(SUM(taxes.tax), 0)';
        }

        if ($inputs['location_id'] !== 'all') {
            $builder->where('sales_items.item_location', (int) $inputs['location_id']);
        }

        $this->filterSaleType($builder, $inputs['sale_type']);
        $this->filterDepartment($builder, 'items.category', $inputs['report_for'], $this->departmentCategories());

        return $builder->select("DATE(sales.sale_time) AS date, ROUND({$total}, {$decimals}) AS sales", false)
            ->where($this->dateRangeSql('sales.sale_time', $inputs), null, false)
            ->groupBy('DATE(sales.sale_time)')
            ->get()
            ->getResultArray();
    }

    private function getExpenses(array $inputs): array
    {
        $builder = $this->db->table('expenses AS expenses')
            ->select('DATE(expenses.date) AS date', false)
            ->select('SUM(CASE WHEN expenses.is_monthly = 0 THEN expenses.amount ELSE 0 END) AS expenses', false)
            ->select('SUM(CASE WHEN expenses.is_monthly = 1 THEN expenses.amount ELSE 0 END) AS monthly', false)
            ->join('expense_categories AS expense_categories', 'expense_categories.expense_category_id = expenses.expense_category_id', 'left')
            ->where('expenses.deleted', 0)
            ->where($this->dateRangeSql('expenses.date', $inputs), null, false)
            ->groupBy('DATE(expenses.date)');

        $this->filterDepartment($builder, 'expense_categories.category_name', $inputs['report_for'], $this->departmentCategories());

        return $builder->get()->getResultArray();
    }

    private function getSupplierPayments(array $inputs): array
    {
        $builder = $this->db->table('suppliers_payments AS suppliers_payments')
            ->select('DATE(suppliers_payments.payment_date) AS date, SUM(suppliers_payments.amount_tendered) AS spayments', false)
            ->join('suppliers AS suppliers', 'suppliers.person_id = suppliers_payments.supplier_id')
            ->where($this->dateRangeSql('suppliers_payments.payment_date', $inputs), null, false)
            ->groupBy('DATE(suppliers_payments.payment_date)');

        $this->filterDepartment($builder, 'suppliers.category', $inputs['report_for'], array_intersect_key(self::SUPPLIER_CATEGORIES, $this->departmentCategories()));

        return $builder->get()->getResultArray();
    }

    /**
     * Item and expense category of the departments that are set up. Everything else belongs to the store.
     *
     * @return array<string, string>
     */
    private function departmentCategories(): array
    {
        $settings = config(OSPOS::class)->settings;

        return array_filter([
            'lab'  => trim((string) ($settings['lab_category'] ?? '')),
            'xray' => trim((string) ($settings['xray_category'] ?? '')),
        ], static fn (string $category): bool => $category !== '');
    }

    private function filterDepartment(BaseBuilder $builder, string $column, string $reportFor, array $categories): void
    {
        if ($reportFor !== 'store') {
            $builder->where($column, $categories[$reportFor]);
        } elseif ($categories !== []) {
            $builder->groupStart()->whereNotIn($column, array_values($categories))->orWhere($column, null)->groupEnd();
        }
    }
}
