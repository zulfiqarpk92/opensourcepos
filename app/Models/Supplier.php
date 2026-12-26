<?php

namespace App\Models;

use CodeIgniter\Database\ResultInterface;
use Config\OSPOS;

/**
 * Supplier class
 */
class Supplier extends Person
{
    protected $table = 'suppliers';
    protected $primaryKey = 'person_id';
    protected $useAutoIncrement = false;
    protected $useSoftDeletes = false;
    protected $allowedFields = [
        'company_name',
        'account_number',
        'tax_id',
        'deleted',
        'agency_name',
        'category',
        'init_balance',
    ];

    /**
     * Determines if a given person_id is a customer
     */
    public function exists(int $person_id): bool
    {
        $builder = $this->db->table('suppliers');
        $builder->join('people', 'people.person_id = suppliers.person_id');
        $builder->where('suppliers.person_id', $person_id);

        return $builder->get()->getNumRows() == 1;
    }

    /**
     * Gets total of rows
     */
    public function get_total_rows(): int
    {
        $builder = $this->db->table('suppliers');
        $builder->where('deleted', 0);

        return $builder->countAllResults();
    }

    /**
     * Returns all the suppliers
     */
    public function get_all(int $limit = 0, int $offset = 0, int $category = GOODS_SUPPLIER): ResultInterface
    {
        $builder = $this->db->table('suppliers');
        $builder->join('people', 'suppliers.person_id = people.person_id');
        $builder->where('category', $category);
        $builder->where('deleted', 0);
        $builder->orderBy('company_name', 'asc');

        if ($limit > 0) {
            $builder->limit($limit, $offset);
        }

        return $builder->get();
    }

    /**
     * Company names of all suppliers, of every category, by supplier id.
     *
     * @return array<int, string>
     */
    public function getCompanyNames(): array
    {
        $rows = $this->db->table('suppliers')->select('person_id, company_name')->where('deleted', 0)->orderBy('company_name')->get()->getResultArray();

        return array_column($rows, 'company_name', 'person_id');
    }

    /**
     * Gets information about a particular supplier
     */
    public function getInfo(?int $person_id): object
    {
        $builder = $this->db->table('suppliers');
        $builder->join('people', 'people.person_id = suppliers.person_id');
        $builder->where('suppliers.person_id', $person_id);
        $query = $builder->get();

        if ($query->getNumRows() == 1) {
            return $query->getRow();
        } else {
            $person_obj = parent::getInfo(NEW_ENTRY);

            // Get all the fields from supplier table
            // Append those fields to base parent object, we have a complete empty object
            foreach ($this->db->getFieldNames('suppliers') as $field) {
                $person_obj->{$field} = '';
            }

            return $person_obj;
        }
    }

    public function getMultipleInfo(array $personIds, array $columns = []): array
    {
        $builder = $this->db->table('suppliers')
            ->join('people', 'people.person_id = suppliers.person_id')
            ->whereIn('suppliers.person_id', $personIds);
        if (!empty($columns)) {
            $builder->select(implode(', ', $columns));
        }
        return $builder->get()->getResultArray();
    }

    /**
     * Inserts or updates a supplier
     */
    public function save_supplier(array &$person_data, array &$supplier_data, int $supplier_id = NEW_ENTRY): bool
    {
        $success = false;

        // Run these queries as a transaction, we want to make sure we do all or nothing
        $this->db->transStart();

        if (parent::save_value($person_data, $supplier_id)) {
            $builder = $this->db->table('suppliers');
            if ($supplier_id == NEW_ENTRY || !$this->exists($supplier_id)) {
                $supplier_data['person_id'] = $person_data['person_id'];
                $success = $builder->insert($supplier_data);
            } else {
                $builder->where('person_id', $supplier_id);
                $success = $builder->update($supplier_data);
            }
        }

        $this->db->transComplete();

        $success &= $this->db->transStatus();

        return $success;
    }

    /**
     * Deletes one supplier
     */
    public function delete($supplier_id = null, bool $purge = false): bool
    {
        $builder = $this->db->table('suppliers');
        $builder->where('person_id', $supplier_id);

        return $builder->update(['deleted' => 1]);
    }

    /**
     * Deletes a list of suppliers
     */
    public function delete_list(array $person_ids): bool
    {
        $builder = $this->db->table('suppliers');
        $builder->whereIn('person_id', $person_ids);

        return $builder->update(['deleted' => 1]);
    }

    /**
     * Get search suggestions to find suppliers
     */
    public function get_search_suggestions(string $search, int $limit = 25, bool $unique = false): array
    {
        $suggestions = [];

        $builder = $this->db->table('suppliers');
        $builder->join('people', 'suppliers.person_id = people.person_id');
        $builder->where('deleted', 0);
        $builder->like('company_name', $search);
        $builder->orderBy('company_name', 'asc');

        foreach ($builder->get()->getResult() as $row) {
            $suggestions[] = ['value' => $row->person_id, 'label' => $row->company_name];
        }

        $builder = $this->db->table('suppliers');
        $builder->join('people', 'suppliers.person_id = people.person_id');
        $builder->where('deleted', 0);
        $builder->distinct();
        $builder->like('agency_name', $search);
        $builder->where('agency_name IS NOT NULL');
        $builder->orderBy('agency_name', 'asc');

        foreach ($builder->get()->getResult() as $row) {
            $suggestions[] = ['value' => $row->person_id, 'label' => $row->agency_name];
        }

        $builder = $this->db->table('suppliers');
        $builder->join('people', 'suppliers.person_id = people.person_id');
        $builder->groupStart();
        $builder->like('first_name', $search);
        $builder->orLike('last_name', $search);
        $builder->orLike('CONCAT(first_name, " ", last_name)', $search);
        $builder->groupEnd();
        $builder->where('deleted', 0);
        $builder->orderBy('last_name', 'asc');

        foreach ($builder->get()->getResult() as $row) {
            $suggestions[] = ['value' => $row->person_id, 'label' => $row->first_name . ' ' . $row->last_name];
        }

        if (!$unique) {
            $builder = $this->db->table('suppliers');
            $builder->join('people', 'suppliers.person_id = people.person_id');
            $builder->where('deleted', 0);
            $builder->like('email', $search);
            $builder->orderBy('email', 'asc');

            foreach ($builder->get()->getResult() as $row) {
                $suggestions[] = ['value' => $row->person_id, 'label' => $row->email];
            }

            $builder = $this->db->table('suppliers');
            $builder->join('people', 'suppliers.person_id = people.person_id');
            $builder->where('deleted', 0);
            $builder->like('phone_number', $search);
            $builder->orderBy('phone_number', 'asc');

            foreach ($builder->get()->getResult() as $row) {
                $suggestions[] = ['value' => $row->person_id, 'label' => $row->phone_number];
            }

            $builder = $this->db->table('suppliers');
            $builder->join('people', 'suppliers.person_id = people.person_id');
            $builder->where('deleted', 0);
            $builder->like('account_number', $search);
            $builder->orderBy('account_number', 'asc');

            foreach ($builder->get()->getResult() as $row) {
                $suggestions[] = ['value' => $row->person_id, 'label' => $row->account_number];
            }
        }

        // Only return $limit suggestions
        if (count($suggestions) > $limit) {
            $suggestions = array_slice($suggestions, 0, $limit);
        }

        return $suggestions;
    }

    /**
     * Gets rows
     */
    public function get_found_rows(string $search): int
    {
        return $this->search($search, 0, 0, 'last_name', 'asc', true);
    }

    /**
     * Perform a search on suppliers
     */
    public function search(string $search, ?int $rows = 25, ?int $limit_from = 0, ?string $sort = 'last_name', ?string $order = 'asc', ?bool $count_only = false)
    {
        // Set default values on null
        $rows = $rows ?? 25;
        $limit_from = $limit_from ?? 0;
        $sort = $sort ?? 'last_name';
        $order = $order ?? 'asc';
        $count_only = $count_only ?? false;

        $builder = $this->db->table('suppliers AS suppliers');

        // get_found_rows case
        if ($count_only) {
            $builder->select('COUNT(suppliers.person_id) as count');
        }

        $builder->join('people', 'suppliers.person_id = people.person_id');
        $builder->groupStart();
        $builder->like('first_name', $search);
        $builder->orLike('last_name', $search);
        $builder->orLike('company_name', $search);
        $builder->orLike('agency_name', $search);
        $builder->orLike('email', $search);
        $builder->orLike('phone_number', $search);
        $builder->orLike('account_number', $search);
        $builder->orLike('CONCAT(first_name, " ", last_name)', $search);
        $builder->groupEnd();
        $builder->where('deleted', 0);

        if ($count_only) {
            return $builder->get()->getRow()->count;
        }

        $builder->orderBy($sort, $order);

        if ($rows > 0) {
            $builder->limit($rows, $limit_from);
        }

        return $builder->get();
    }

    /**
     * Return supplier categories
     */
    public function get_categories(): array
    {
        $categories = [
            GOODS_SUPPLIER => lang('Suppliers.goods'),
            COST_SUPPLIER  => lang('Suppliers.cost'),
        ];

        $settings    = config(OSPOS::class)->settings;
        $labCategory = trim((string) ($settings['lab_category'] ?? ''));
        if ($labCategory !== '') {
            $categories[LAB_SUPPLIER]  = $labCategory;
            $categories[XRAY_SUPPLIER] = trim((string) ($settings['xray_category'] ?? ''));
        }

        return $categories;
    }

    /**
     * Return a category name given its id.
     * @param int $supplier_type Constant representing the type of supplier.
     * @return string Language string for the given supplier type.
     */
    public function get_category_name(int $supplier_type): string
    {
        if ($supplier_type === GOODS_SUPPLIER) {
            return lang('Suppliers.goods');
        }

        if ($supplier_type === LAB_SUPPLIER || $supplier_type === XRAY_SUPPLIER) {
            $categories = $this->get_categories();

            return $categories[$supplier_type] ?? lang('Suppliers.cost');
        }

        return lang('Suppliers.cost');
    }

    /**
     * What the shop owes a supplier: opening balance plus receivings minus payments, up to and including $asOf when given.
     */
    public function getOutstandingBalance(int $supplierId, ?string $asOf = null): string
    {
        $opening   = number_format((float) $this->getInfo($supplierId)->init_balance, 2, '.', '');
        $purchases = model(Receiving::class)->getTotalPurchasesBySupplier($supplierId, $asOf);
        $payments  = model(Supplier_payment::class)->sumBySupplier($supplierId, $asOf);

        return bcsub(bcadd($opening, $purchases, 2), $payments, 2);
    }
}
