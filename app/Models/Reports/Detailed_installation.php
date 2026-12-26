<?php

namespace App\Models\Reports;

use App\Models\Sale;

/**
 * Completed sales with installation and maintenance work, newest first. Inputs: start_date and end_date.
 */
class Detailed_installation extends Report
{
    /**
     * Text in the name or the line description of these items. The shop's items carry it, so it is not translated.
     */
    public const ITEM_KEYWORD = 'Installation & Maintenance';

    public function getDataColumns(): array
    {
        return [
            ['sale_date'      => lang('Reports.date'), 'sortable' => false],
            ['sale_id'        => lang('Reports.receipt_id')],
            ['customer_name'  => lang('Reports.customer')],
            ['phone_number'   => lang('Reports.mobile_number')],
            ['install_amount' => lang('Reports.installation_amount'), 'sorter' => 'number_sorter'],
        ];
    }

    public function getData(array $inputs): array
    {
        // Line descriptions are stored HTML-encoded by the register
        $matchingLines = $this->db->table('sales_items AS sales_items')
            ->select('sales_items.sale_id, SUM(' . Sale::lineTotalSql('sales_items.', totals_decimals()) . ') AS amount', false)
            ->join('items AS items', 'items.item_id = sales_items.item_id')
            ->groupStart()
            ->like('items.name', self::ITEM_KEYWORD)
            ->orLike('sales_items.description', self::ITEM_KEYWORD)
            ->orLike('sales_items.description', htmlspecialchars(self::ITEM_KEYWORD))
            ->groupEnd()
            ->groupBy('sales_items.sale_id')
            ->getCompiledSelect();

        $rows = $this->db->table('sales AS sales')
            ->select('sales.sale_id, sales.sale_time, people.first_name, people.last_name, people.phone_number, matching_lines.amount AS install_amount')
            ->join("({$matchingLines}) AS matching_lines", 'matching_lines.sale_id = sales.sale_id', 'inner', false)
            ->join('people AS people', 'people.person_id = sales.customer_id', 'left')
            ->where('sales.sale_status', COMPLETED)
            ->where($this->dateRangeSql('sales.sale_time', $inputs), null, false)
            ->orderBy('sales.sale_time', 'DESC')
            ->orderBy('sales.sale_id', 'DESC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'sale_date'      => substr($row['sale_time'], 0, 10),
            'sale_id'        => (int) $row['sale_id'],
            'customer_name'  => ($row['first_name'] ?? lang('Reports.walk_in_first_name')) . ' ' . ($row['last_name'] ?? lang('Reports.walk_in_last_name')),
            'phone_number'   => $row['phone_number'] ?? '',
            'install_amount' => number_format((float) $row['install_amount'], 2, '.', ''),
        ], $rows);
    }

    public function getSummaryData(array $inputs): array
    {
        return $this->summarize($this->getData($inputs));
    }

    /**
     * @param array $rows rows of getData()
     */
    public function summarize(array $rows): array
    {
        return ['total' => array_reduce($rows, static fn (string $sum, array $row): string => bcadd($sum, $row['install_amount'], 2), '0.00')];
    }
}
