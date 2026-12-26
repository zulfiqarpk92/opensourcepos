<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Model;
use Config\OSPOS;

/**
 * An item sent to a supplier for repair or replacement under warranty.
 */
class Warranty extends Model
{
    public const STATUS_SENT      = 'sent';
    public const STATUS_FULFILLED = 'fulfilled';
    public const STATUS_REJECTED  = 'rejected';
    public const STATUS_PARTIAL   = 'partial';

    private const SORT_COLUMNS = [
        'warranty_id'       => ['warranties.warranty_id'],
        'serial_number'     => ['warranties.serial_number'],
        'item_name'         => ['warranties.item_name'],
        'customer_name'     => ['customers.first_name', 'customers.last_name'],
        'supplier_name'     => ['suppliers.company_name'],
        'sent_date'         => ['warranties.sent_date'],
        'received_date'     => ['warranties.received_date'],
        'status'            => ['warranties.status'],
        'additional_cost'   => ['warranties.additional_cost'],
        'issue_description' => ['warranties.issue_description'],
        'created_by'        => ['employees.first_name', 'employees.last_name'],
    ];

    protected $table            = 'warranties';
    protected $primaryKey       = 'warranty_id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes   = false;
    protected $allowedFields    = [
        'serial_number',
        'item_id',
        'item_name',
        'customer_id',
        'sale_id',
        'supplier_id',
        'sent_date',
        'received_date',
        'status',
        'issue_description',
        'claim_reference',
        'resolution_notes',
        'additional_cost',
        'employee_id',
        'received_employee_id',
        'deleted',
    ];

    /**
     * @return array<string, string>
     */
    public function getStatuses(): array
    {
        return [
            self::STATUS_SENT      => lang('Warranties.status_sent'),
            self::STATUS_FULFILLED => lang('Warranties.status_fulfilled'),
            self::STATUS_REJECTED  => lang('Warranties.status_rejected'),
            self::STATUS_PARTIAL   => lang('Warranties.status_partial'),
        ];
    }

    /**
     * @param array{start_date?: string, end_date?: string, statuses?: list<string>, supplier_id?: int} $filters
     */
    public function search(string $search, array $filters, int $rows = 0, int $limitFrom = 0, string $sort = 'warranty_id', string $order = 'desc'): ResultInterface
    {
        $builder = $this->filteredBuilder($search, $filters);

        foreach (self::SORT_COLUMNS[$sort] ?? self::SORT_COLUMNS['warranty_id'] as $column) {
            $builder->orderBy($column, strtolower($order) === 'asc' ? 'ASC' : 'DESC');
        }

        $builder->orderBy('warranties.warranty_id', 'DESC');

        if ($rows > 0) {
            $builder->limit($rows, $limitFrom);
        }

        return $builder->get();
    }

    public function getFoundRows(string $search, array $filters): int
    {
        return $this->filteredBuilder($search, $filters)->countAllResults();
    }

    public function getInfo(int $warrantyId): ?object
    {
        return $this->claimBuilder()->where('warranties.warranty_id', $warrantyId)->get()->getRow();
    }

    public function getEmpty(): object
    {
        return (object) array_merge(
            array_fill_keys([...$this->allowedFields, 'customer_first_name', 'customer_last_name', 'supplier_name'], null),
            ['warranty_id' => NEW_ENTRY, 'status' => self::STATUS_SENT, 'additional_cost' => '0.00']
        );
    }

    public function getOpenBySerial(string $serialNumber, int $excludedId = NEW_ENTRY): ?object
    {
        return $this->db->table('warranties')
            ->where(['serial_number' => $serialNumber, 'status' => self::STATUS_SENT, 'deleted' => 0, 'warranty_id !=' => $excludedId])
            ->orderBy('warranty_id', 'DESC')
            ->limit(1)
            ->get()
            ->getRow();
    }

    /**
     * The latest completed sale of a serial number, with what a claim needs to know about it.
     */
    public function lookupSaleBySerial(string $serialNumber): ?object
    {
        if ($serialNumber === '') {
            return null;
        }

        return $this->db->table('sales_items')
            ->select('sales.sale_id, items.item_id, items.name AS item_name, sales.customer_id')
            ->select('customers.first_name AS customer_first_name, customers.last_name AS customer_last_name')
            ->select('items.supplier_id, suppliers.company_name AS supplier_name')
            ->join('sales', 'sales.sale_id = sales_items.sale_id')
            ->join('items', 'items.item_id = sales_items.item_id')
            ->join('people AS customers', 'customers.person_id = sales.customer_id', 'left')
            ->join('suppliers', 'suppliers.person_id = items.supplier_id', 'left')
            ->where([
                'sales_items.serialnumber'         => $serialNumber,
                'sales.sale_status'                => COMPLETED,
                'sales.sale_type !='               => SALE_TYPE_RETURN,
                'sales_items.quantity_purchased >' => 0,
            ])
            ->orderBy('sales.sale_time', 'DESC')
            ->orderBy('sales.sale_id', 'DESC')
            ->limit(1)
            ->get()
            ->getRow();
    }

    public function saveValue(array &$warrantyData, int $warrantyId = NEW_ENTRY): bool
    {
        if ($warrantyId !== NEW_ENTRY) {
            return $this->db->table('warranties')->where('warranty_id', $warrantyId)->update($warrantyData);
        }

        if (!$this->db->table('warranties')->insert($warrantyData)) {
            return false;
        }

        $warrantyData['warranty_id'] = (int) $this->db->insertID();

        return true;
    }

    public function deleteList(array $warrantyIds): bool
    {
        return $warrantyIds !== [] && $this->db->table('warranties')->whereIn('warranty_id', $warrantyIds)->update(['deleted' => 1]);
    }

    private function claimBuilder(): BaseBuilder
    {
        return $this->db->table('warranties')
            ->select('warranties.*, suppliers.company_name AS supplier_name')
            ->select('customers.first_name AS customer_first_name, customers.last_name AS customer_last_name')
            ->select('employees.first_name AS employee_first_name, employees.last_name AS employee_last_name')
            ->join('suppliers', 'suppliers.person_id = warranties.supplier_id', 'left')
            ->join('people AS customers', 'customers.person_id = warranties.customer_id', 'left')
            ->join('people AS employees', 'employees.person_id = warranties.employee_id', 'left')
            ->where('warranties.deleted', 0);
    }

    private function filteredBuilder(string $search, array $filters): BaseBuilder
    {
        $builder = $this->claimBuilder();

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $sentDate = $this->db->prefixTable('warranties') . '.sent_date';
            $column = empty(config(OSPOS::class)->settings['date_or_time_format']) ? "DATE({$sentDate})" : $sentDate;
            $builder->where("{$column} >=", rawurldecode($filters['start_date']))
                ->where("{$column} <=", rawurldecode($filters['end_date']));
        }

        if (!empty($filters['statuses'])) {
            $builder->whereIn('warranties.status', $filters['statuses']);
        }

        if (($filters['supplier_id'] ?? 0) > 0) {
            $builder->where('warranties.supplier_id', $filters['supplier_id']);
        }

        if ($search !== '') {
            $builder->groupStart()
                ->like('warranties.serial_number', $search)
                ->orLike('warranties.item_name', $search)
                ->orLike('warranties.claim_reference', $search)
                ->orLike('warranties.issue_description', $search)
                ->orLike('warranties.status', $search)
                ->orLike('suppliers.company_name', $search)
                ->orLike("CONCAT_WS(' ', customers.first_name, customers.last_name)", $search)
                ->groupEnd();
        }

        return $builder;
    }
}
