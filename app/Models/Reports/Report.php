<?php

namespace App\Models\Reports;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\HTTP\Response;
use CodeIgniter\Model;
use Config\OSPOS;

/**
 *
 *
 * @property response response
 *
 */
abstract class Report extends Model
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Returns the column names used for the report
     */
    public abstract function getDataColumns(): array;

    /**
     * Returns all the data to be populated into the report
     */
    public abstract function getData(array $inputs): array;

    /**
     * Returns key=>value pairing of summary data for the report
     */
    public abstract function getSummaryData(array $inputs): array;

    /**
     * SQL condition for the start_date and end_date of a report.
     */
    protected function dateRangeSql(string $column, array $inputs): string
    {
        if (empty(config(OSPOS::class)->settings['date_or_time_format'])) {
            return "DATE({$column}) BETWEEN " . $this->db->escape($inputs['start_date']) . ' AND ' . $this->db->escape($inputs['end_date']);
        }

        return "{$column} BETWEEN " . $this->db->escape(rawurldecode($inputs['start_date'])) . ' AND ' . $this->db->escape(rawurldecode($inputs['end_date']));
    }

    /**
     * Limits a query on the sales table to one of the options of Reports::get_sale_type_options().
     */
    protected function filterSaleType(BaseBuilder $builder, string $saleType): void
    {
        [$status, $types] = match ($saleType) {
            'sales'       => [COMPLETED, [SALE_TYPE_POS, SALE_TYPE_INVOICE]],
            'quotes'      => [SUSPENDED, [SALE_TYPE_QUOTE]],
            'work_orders' => [SUSPENDED, [SALE_TYPE_WORK_ORDER]],
            'canceled'    => [CANCELED, []],
            'returns'     => [COMPLETED, [SALE_TYPE_RETURN]],
            default       => [COMPLETED, [SALE_TYPE_POS, SALE_TYPE_INVOICE, SALE_TYPE_RETURN]],
        };

        $builder->where('sales.sale_status', $status);

        if ($types !== []) {
            $builder->whereIn('sales.sale_type', $types);
        }
    }
}
