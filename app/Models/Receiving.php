<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Model;
use Config\OSPOS;
use ReflectionException;

/**
 * Receiving class
 */
class Receiving extends Model
{
    protected $table = 'receivings';
    protected $primaryKey = 'receiving_id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes = false;
    protected $allowedFields = [
        'receiving_time',
        'supplier_id',
        'employee_id',
        'comment',
        'receiving_id',
        'payment_type',
        'reference',
    ];

    public function get_info(int $receivingId): ResultInterface
    {
        $builder = $this->db->table('receivings');
        $builder->join('people', 'people.person_id = receivings.supplier_id', 'LEFT');
        $builder->join('suppliers', 'suppliers.person_id = receivings.supplier_id', 'LEFT');
        $builder->where('receiving_id', $receivingId);

        return $builder->get();
    }

    public function get_receiving_by_reference(string $reference): ResultInterface
    {
        $builder = $this->db->table('receivings');
        $builder->where('reference', $reference);

        return $builder->get();
    }

    public function getPurchasesBySupplier(int $supplierId): array
    {
        if ($supplierId <= 0) {
            return [];
        }

        $dbPrefix   = $this->db->getPrefix();
        $itemsTable = $dbPrefix . 'receivings_items';

        return $this->db->table('receivings')
            ->select('receivings.receiving_id, receivings.receiving_time, receivings.reference')
            ->select('SUM(`' . $itemsTable . '`.`quantity_purchased` * `' . $itemsTable . '`.`receiving_quantity`) AS quantity', false)
            ->select('SUM(`' . $itemsTable . '`.`quantity_purchased` * `' . $itemsTable . '`.`receiving_quantity` * `' . $itemsTable . '`.`item_unit_price`) AS total_amount', false)
            ->join('receivings_items', 'receivings_items.receiving_id = receivings.receiving_id', 'left')
            ->where('receivings.supplier_id', $supplierId)
            ->groupBy(['receivings.receiving_id', 'receivings.receiving_time', 'receivings.reference'])
            ->orderBy('receivings.receiving_time', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function getTotalPurchasesBySupplier(int $supplierId): string
    {
        if ($supplierId <= 0) {
            return '0.00';
        }

        $dbPrefix   = $this->db->getPrefix();
        $itemsTable = $dbPrefix . 'receivings_items';
        $row        = $this->db->table('receivings')
            ->select('SUM(`' . $itemsTable . '`.`quantity_purchased` * `' . $itemsTable . '`.`receiving_quantity` * `' . $itemsTable . '`.`item_unit_price`) AS total_purchases', false)
            ->join('receivings_items', 'receivings_items.receiving_id = receivings.receiving_id', 'inner')
            ->where('receivings.supplier_id', $supplierId)
            ->get()
            ->getRowArray() ?? [];

        return number_format((float) ($row['total_purchases'] ?? 0), 2, '.', '');
    }

    public function getPurchaseTotalsBySuppliers(array $supplierIds): array
    {
        $supplierIds = array_values(array_filter(array_map('intval', $supplierIds), static fn (int $id): bool => $id > 0));
        if ($supplierIds === []) {
            return [];
        }

        $dbPrefix   = $this->db->getPrefix();
        $itemsTable = $dbPrefix . 'receivings_items';
        $totals     = [];

        foreach ($this->db->table('receivings')
            ->select('receivings.supplier_id')
            ->select('SUM(`' . $itemsTable . '`.`quantity_purchased` * `' . $itemsTable . '`.`receiving_quantity` * `' . $itemsTable . '`.`item_unit_price`) AS total_purchases', false)
            ->join('receivings_items', 'receivings_items.receiving_id = receivings.receiving_id', 'inner')
            ->whereIn('receivings.supplier_id', $supplierIds)
            ->groupBy('receivings.supplier_id')
            ->get()
            ->getResultArray() as $row) {
            $totals[(int) $row['supplier_id']] = number_format((float) ($row['total_purchases'] ?? 0), 2, '.', '');
        }

        return $totals;
    }

    public function getFoundRows(string $search, array $filters): int
    {
        return $this->listBuilder($search, $filters)->countAllResults();
    }

    public function search(string $search, array $filters, int $rows = 0, int $limitFrom = 0, string $sort = 'receiving_time', string $order = 'desc'): ResultInterface
    {
        $builder = $this->selectListColumns($this->listBuilder($search, $filters))
            ->orderBy($sort, strtolower($order) === 'asc' ? 'ASC' : 'DESC');

        if ($sort !== 'receiving_id') {
            $builder->orderBy('receiving_id', 'DESC');
        }

        if ($rows > 0) {
            $builder->limit($rows, $limitFrom);
        }

        return $builder->get();
    }

    public function getListRow(int $receivingId): ?object
    {
        return $this->selectListColumns($this->listBuilder('', []))
            ->where('receivings.receiving_id', $receivingId)
            ->get()
            ->getRow();
    }

    private function selectListColumns(BaseBuilder $builder): BaseBuilder
    {
        return $builder
            ->select('receivings.receiving_id, receivings.receiving_time, receivings.payment_type, receivings.reference')
            ->select('receivings.comment AS comments, suppliers.company_name AS supplier')
            ->select('item_totals.quantity, item_totals.total_amount', false)
            ->select('ROUND(item_totals.total_amount - IFNULL(payment_totals.total_payment, 0), ' . totals_decimals() . ') AS balance', false);
    }

    /**
     * Items and payments are summed per receiving before joining so their rows cannot multiply each other.
     */
    private function listBuilder(string $search, array $filters): BaseBuilder
    {
        $lineTotal  = 'item_unit_price * quantity_purchased * receiving_quantity';
        $itemTotals = $this->db->table('receivings_items')
            ->select('receiving_id, SUM(quantity_purchased) AS quantity')
            ->select('ROUND(SUM(CASE WHEN discount_type = ' . PERCENT . " THEN {$lineTotal} * (1 - discount / 100) ELSE {$lineTotal} - discount END), " . totals_decimals() . ') AS total_amount', false)
            ->groupBy('receiving_id')
            ->getCompiledSelect();
        $paymentTotals = $this->db->table('suppliers_payments')
            ->select('receiving_id, SUM(amount_tendered) AS total_payment')
            ->groupBy('receiving_id')
            ->getCompiledSelect();
        $receivingId = $this->db->prefixTable('receivings') . '.receiving_id';

        $builder = $this->db->table('receivings')
            ->join("({$itemTotals}) AS item_totals", "item_totals.receiving_id = {$receivingId}", 'inner', false)
            ->join("({$paymentTotals}) AS payment_totals", "payment_totals.receiving_id = {$receivingId}", 'left', false)
            ->join('people', 'people.person_id = receivings.supplier_id', 'left')
            ->join('suppliers', 'suppliers.person_id = receivings.supplier_id', 'left');

        if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
            $timeColumn = empty(config(OSPOS::class)->settings['date_or_time_format']) ? 'DATE(receiving_time)' : 'receiving_time';
            $builder->where("{$timeColumn} >=", rawurldecode($filters['start_date']))
                ->where("{$timeColumn} <=", rawurldecode($filters['end_date']));
        }

        if (!empty($filters['payment_types'])) {
            $builder->whereIn('receivings.payment_type', $filters['payment_types']);
        }

        if (preg_match('/^RECV\s+(\d+)$/i', trim($search), $matches) === 1) {
            $builder->where('receivings.receiving_id', (int) $matches[1]);
        } elseif ($search !== '') {
            $builder->groupStart()
                ->like('last_name', $search)
                ->orLike('first_name', $search)
                ->orLike('CONCAT(first_name, " ", last_name)', $search)
                ->orLike('company_name', $search)
                ->orLike('reference', $search)
                ->groupEnd();
        }

        return $builder;
    }

    public function is_valid_receipt(string $receipt_receiving_id): bool
    {
        if (!empty($receipt_receiving_id)) {
            // RECV #
            $pieces = explode(' ', $receipt_receiving_id);

            if (count($pieces) === 2 && $pieces[0] === 'RECV') {
                return ctype_digit($pieces[1]) && $this->exists((int) $pieces[1]);
            } else {
                return $this->get_receiving_by_reference($receipt_receiving_id)->getNumRows() > 0;
            }
        }

        return false;
    }

    public function exists(int $receivingId): bool
    {
        $builder = $this->db->table('receivings');
        $builder->where('receiving_id', $receivingId);

        return $builder->get()->getNumRows() == 1;
    }

    public function update($receivingId = null, $receiving_data = null): bool
    {
        $builder = $this->db->table('receivings');
        $builder->where('receiving_id', $receivingId);

        return $builder->update($receiving_data);
    }

    /**
     * Writes several tables, so callers run it inside a transaction on this model's connection and roll back on NEW_ENTRY.
     *
     * Passing an existing $receivingId replaces that receiving's lines: their stock is taken back before the new lines are added.
     * It keeps its employee, and its time unless $receivingTime is given.
     *
     * @throws ReflectionException
     */
    public function save_value(array $items, int $supplier_id, int $employeeId, string $comment, string $reference, ?string $payment_type, int $receivingId = NEW_ENTRY, ?string $receivingTime = null): int
    {
        if (count($items) === 0) {
            return NEW_ENTRY;
        }

        $attribute = model(Attribute::class);
        $item = model(Item::class);
        $supplier = model(Supplier::class);

        $receivings_data = [
            'supplier_id'  => $supplier->exists($supplier_id) ? $supplier_id : null,
            'payment_type' => $payment_type,
            'comment'      => $comment,
            'reference'    => $reference,
        ];

        if ($receivingTime !== null) {
            $receivings_data['receiving_time'] = $receivingTime;
        }

        $previousPrices = [];

        if ($receivingId === NEW_ENTRY) {
            $receivings_data += ['employee_id' => $employeeId, 'receiving_time' => date('Y-m-d H:i:s')];

            if (!$this->db->table('receivings')->insert($receivings_data)) {
                return NEW_ENTRY;
            }

            $receivingId = (int) $this->db->insertID();
        } else {
            $previousLines = $this->get_receiving_items($receivingId)->getResultArray();

            foreach ($previousLines as $line) {
                $previousPrices[(int) $line['item_id']][] = (float) $line['item_unit_price'];
            }

            if (!$this->exists($receivingId)
                || !$this->update($receivingId, $receivings_data)
                || !$this->revertAverageCosts($previousLines, $items)
                || !$this->reverseStock($previousLines, $employeeId)
                || !$this->db->table('receivings_items')->where('receiving_id', $receivingId)->delete()) {
                return NEW_ENTRY;
            }
        }

        foreach ($items as $item_data) {
            $itemId        = (int) $item_data['item_id'];
            $cur_item_info = $item->getInfo($itemId);

            $receivings_items_data = [
                'receiving_id'       => $receivingId,
                'item_id'            => $itemId,
                'line'               => $item_data['line'],
                'description'        => $item_data['description'],
                'serialnumber'       => $item_data['serialnumber'],
                'quantity_purchased' => $item_data['quantity'],
                'receiving_quantity' => $item_data['receiving_quantity'],
                'discount'           => $item_data['discount'],
                'discount_type'      => $item_data['discount_type'],
                'item_cost_price'    => $cur_item_info->cost_price,
                'item_unit_price'    => $item_data['price'],
                'item_location'      => $item_data['item_location'],
            ];

            if (!$this->db->table('receivings_items')->insert($receivings_items_data)) {
                return NEW_ENTRY;
            }

            if ((int) $cur_item_info->stock_type === HAS_STOCK) {
                $itemsReceived = $this->stockQuantity($item_data['quantity'], $item_data['receiving_quantity']);

                // Re-saving a line at its old price must not undo price changes made since then
                $priceChanged = !in_array((float) $item_data['price'], $previousPrices[$itemId] ?? [], true);

                // The average cost is calculated from the stock held before this receiving is added to it
                if (($priceChanged && !$this->updateItemPrices($cur_item_info, $itemsReceived, (float) $item_data['price']))
                    || !$this->moveStock($itemId, (int) $item_data['item_location'], $itemsReceived, $receivingId, $employeeId, 'RECV ' . $receivingId)) {
                    return NEW_ENTRY;
                }
            }

            if (!isset($previousPrices[$itemId])) {
                $attribute->copy_attribute_links($itemId, 'receiving_id', $receivingId);
            }
        }

        return $receivingId;
    }

    private function stockQuantity(float|int|string $quantity, float|int|string $packQuantity): float
    {
        return (float) $packQuantity !== 0.0 ? (float) $quantity * (float) $packQuantity : (float) $quantity;
    }

    private function updateItemPrices(object $itemInfo, float $itemsReceived, float $price): bool
    {
        $config    = config(OSPOS::class)->settings;
        $item      = model(Item::class);
        $itemId    = (int) $itemInfo->item_id;
        $costPrice = (float) $itemInfo->cost_price;

        if ($price === $costPrice) {
            return true;
        }

        if ((bool) $config['receiving_calculate_average_price']) {
            return $item->change_cost_price($itemId, $itemsReceived, $price, $costPrice);
        }

        // Goods going back to a supplier at an old price say nothing about the current cost
        if ($itemsReceived <= 0.0) {
            return true;
        }

        $itemData = ['cost_price' => $price];

        if ((bool) ($config['receiving_calculate_new_price'] ?? false)) {
            $itemData['unit_price'] = (float) $itemInfo->unit_price + $price - $costPrice;
        }

        return $item->save_value($itemData, $itemId);
    }

    /**
     * With average costing, takes lines whose price is being corrected back out of the item's average.
     */
    private function revertAverageCosts(array $previousLines, array $newItems): bool
    {
        if (!config(OSPOS::class)->settings['receiving_calculate_average_price']) {
            return true;
        }

        $newPrices = [];

        foreach ($newItems as $newItem) {
            $newPrices[(int) $newItem['item_id']][] = (float) $newItem['price'];
        }

        foreach ($previousLines as $line) {
            $prices = $newPrices[(int) $line['item_id']] ?? [];

            if ((int) $line['stock_type'] !== HAS_STOCK || $prices === [] || in_array((float) $line['item_unit_price'], $prices, true)) {
                continue;
            }

            $quantity = -$this->stockQuantity($line['quantity_purchased'], $line['receiving_quantity']);

            if (!model(Item::class)->change_cost_price((int) $line['item_id'], $quantity, (float) $line['item_unit_price'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @throws ReflectionException
     */
    private function reverseStock(array $lines, int $employeeId): bool
    {
        foreach ($lines as $line) {
            if ((int) $line['stock_type'] !== HAS_STOCK) {
                continue;
            }

            $receivingId = (int) $line['receiving_id'];
            $quantity    = -$this->stockQuantity($line['quantity_purchased'], $line['receiving_quantity']);

            if (!$this->moveStock((int) $line['item_id'], (int) $line['item_location'], $quantity, $receivingId, $employeeId, 'Deleting receiving ' . $receivingId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @throws ReflectionException
     */
    private function moveStock(int $itemId, int $locationId, float $quantity, int $receivingId, int $employeeId, string $comment): bool
    {
        return model(Item_quantity::class)->changeQuantity($itemId, $locationId, $quantity)
            && model(Inventory::class)->insert([
                'trans_date'      => date('Y-m-d H:i:s'),
                'trans_items'     => $itemId,
                'trans_user'      => $employeeId,
                'trans_location'  => $locationId,
                'trans_comment'   => $comment,
                'trans_inventory' => $quantity,
                'source'          => 'receiving',
                'source_id'       => $receivingId,
            ], false) !== false;
    }

    /**
     * @throws ReflectionException
     */
    public function delete_list(array $receiving_ids, int $employeeId, bool $updateInventory = true): bool
    {
        $success = true;

        // Start a transaction to assure data integrity
        $this->db->transStart();

        foreach ($receiving_ids as $receivingId) {
            $success &= $this->delete_value($receivingId, $employeeId, $updateInventory);
        }

        // Execute transaction
        $this->db->transComplete();

        $success &= $this->db->transStatus();

        return $success;
    }

    /**
     * @throws ReflectionException
     */
    public function delete_value(int $receivingId, int $employeeId, bool $updateInventory = true): bool
    {
        // Start a transaction to assure data integrity
        $this->db->transStart();

        if ($updateInventory) {
            $items = $this->get_receiving_items($receivingId)->getResultArray();

            $inventory = model('Inventory');
            $itemQuantity = model(Item_quantity::class);

            foreach ($items as $item) {
                // Create query to update inventory tracking
                $invData = [
                    'trans_date'      => date('Y-m-d H:i:s'),
                    'trans_items'     => $item['item_id'],
                    'trans_user'      => $employeeId,
                    'trans_comment'   => 'Deleting receiving ' . $receivingId,
                    'trans_location'  => $item['item_location'],
                    'trans_inventory' => $item['quantity_purchased'] * (-$item['receiving_quantity']),
                ];
                // Update inventory
                $inventory->insert($invData, false);

                // Update quantities
                $itemQuantity->changeQuantity($item['item_id'], $item['item_location'], $item['quantity_purchased'] * (-$item['receiving_quantity']));
            }
        }

        // Delete all items
        $builder = $this->db->table('receivings_items');
        $builder->delete(['receiving_id' => $receivingId]);

        // Delete sale itself
        $builder = $this->db->table('receivings');
        $builder->delete(['receiving_id' => $receivingId]);

        // Execute transaction
        $this->db->transComplete();

        return $this->db->transStatus();
    }

    public function get_receiving_items(int $receivingId): ResultInterface
    {
        $builder = $this->db->table('receivings_items');
        $builder->select('receivings_items.*, items.stock_type');
        $builder->join('items', 'items.item_id = receivings_items.item_id');
        $builder->where('receiving_id', $receivingId);
        $builder->orderBy('line');

        return $builder->get();
    }

    public function get_supplier(int $receivingId): object
    {
        $builder = $this->db->table('receivings');
        $builder->where('receiving_id', $receivingId);

        $supplier = model(Supplier::class);
        return $supplier->getInfo($builder->get()->getRow()->supplier_id);
    }

    public function get_payment_options(): array
    {
        return [
            lang('Sales.cash') => lang('Sales.cash'),
            lang('Sales.check') => lang('Sales.check'),
            lang('Sales.debit') => lang('Sales.debit'),
            lang('Sales.credit') => lang('Sales.credit'),
            lang('Sales.due') => lang('Sales.due'),
            lang('Sales.bank_transfer') => lang('Sales.bank_transfer'),
            lang('Sales.wallet') => lang('Sales.wallet'),
        ];
    }

    /**
     * Create a temp table that allows us to do easy report/receiving queries
     */
    public function create_temp_table(array $inputs): void
    {
        $config = config(OSPOS::class)->settings;
        $dbPrefix = $this->db->getPrefix();

        if (empty($inputs['receiving_id'])) {
            $where = empty($config['date_or_time_format'])
                ? 'DATE(`receiving_time`) BETWEEN ' . $this->db->escape($inputs['start_date']) . ' AND ' . $this->db->escape($inputs['end_date'])
                : 'receiving_time BETWEEN ' . $this->db->escape(rawurldecode($inputs['start_date'])) . ' AND ' . $this->db->escape(rawurldecode($inputs['end_date']));
        } else {
            $where = 'receivings_items.receiving_id = ' . $this->db->escape($inputs['receiving_id']);
        }

        $builder = $this->db->table('receivings_items');
        $builder->select([
            'MAX(DATE(`receiving_time`)) AS receiving_date',
            'MAX(`receiving_time`) AS receiving_time',
            'receivings_items.receiving_id AS receiving_id',
            'MAX(`comment`) AS comment',
            'MAX(`item_location`) AS item_location',
            'MAX(`reference`) AS reference',
            'MAX(`payment_type`) AS payment_type',
            'MAX(`employee_id`) AS employee_id',
            'items.item_id AS item_id',
            'MAX(`' . $dbPrefix . 'receivings`.`supplier_id`) AS supplier_id',
            'MAX(`quantity_purchased`) AS quantity_purchased',
            'MAX(`' . $dbPrefix . 'receivings_items`.`receiving_quantity`) AS item_receiving_quantity',
            'MAX(`item_cost_price`) AS item_cost_price',
            'MAX(`item_unit_price`) AS item_unit_price',
            'MAX(`discount`) AS discount',
            'MAX(`discount_type`) AS discount_type',
            'receivings_items.line AS line',
            'MAX(`serialnumber`) AS serialnumber',
            'MAX(`' . $dbPrefix . 'receivings_items`.`description`) AS description',
            'MAX(CASE WHEN `' . $dbPrefix . 'receivings_items`.`discount_type` = ' . PERCENT . ' THEN `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` - `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` * `discount` / 100 ELSE `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` - `discount` END) AS subtotal',
            'MAX(CASE WHEN `' . $dbPrefix . 'receivings_items`.`discount_type` = ' . PERCENT . ' THEN `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` - `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` * `discount` / 100 ELSE `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` - `discount` END) AS total',
            'MAX((CASE WHEN `' . $dbPrefix . 'receivings_items`.`discount_type` = ' . PERCENT . ' THEN `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` - `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` * `discount` / 100 ELSE `item_unit_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` - discount END) - (`item_cost_price` * `quantity_purchased`)) AS profit',
            'MAX(`item_cost_price` * `quantity_purchased` * `' . $dbPrefix . 'receivings_items`.`receiving_quantity` ) AS cost',
        ]);
        $builder->join('receivings', 'receivings_items.receiving_id = receivings.receiving_id', 'inner');
        $builder->join('items', 'receivings_items.item_id = items.item_id', 'inner');
        $builder->where($where);
        $builder->groupBy(['receivings_items.receiving_id', 'items.item_id', 'receivings_items.line']);
        $selectQuery = $builder->getCompiledSelect();

        // QueryBuilder does not support creating temporary tables.
        $sql = 'CREATE TEMPORARY TABLE IF NOT EXISTS ' . $this->db->prefixTable('receivings_items_temp') .
            ' (INDEX(receiving_date), INDEX(receiving_time), INDEX(receiving_id)) AS (' . $selectQuery . ')';

        $this->db->query($sql);
    }
}
