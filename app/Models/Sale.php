<?php

namespace App\Models;

use App\Libraries\Sale_lib;
use App\Libraries\Tax_lib;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Model;
use Config\OSPOS;
use ReflectionException;

/**
 * Sale class
 */
class Sale extends Model
{
    protected $table = 'sales';
    protected $primaryKey = 'sale_id';
    protected $useAutoIncrement = true;
    protected $useSoftDeletes = false;
    protected $allowedFields = [
        'sale_time',
        'customer_id',
        'employee_id',
        'comment',
        'quote_number',
        'sale_status',
        'invoice_number',
        'dinner_table_id',
        'work_order_number',
        'sale_type',
    ];

    public function __construct()
    {
        parent::__construct();
        helper('text');
    }

    /**
     * Get sale info
     */
    public function getInfo(int $saleId): ResultInterface
    {
        $config = config(OSPOS::class)->settings;
        $this->create_temp_table(['sale_id' => $saleId]);

        $decimals = totals_decimals();
        $sales_tax = 'IFNULL(SUM(sales_items_taxes.sales_tax), 0)';
        $cash_adjustment = 'IFNULL(SUM(payments.sale_cash_adjustment), 0)';
        $sale_price = self::lineTotalSql('sales_items.', $decimals);

        $sale_total = $config['tax_included']
            ? "ROUND(SUM($sale_price), $decimals) + $cash_adjustment"
            : "ROUND(SUM($sale_price), $decimals) + $sales_tax + $cash_adjustment";

        $sql = 'sales.sale_id AS sale_id,
                MAX(DATE(sales.sale_time)) AS sale_date,
                MAX(sales.sale_time) AS sale_time,
                MAX(sales.comment) AS comment,
                MAX(sales.sale_status) AS sale_status,
                MAX(sales.invoice_number) AS invoice_number,
                MAX(sales.quote_number) AS quote_number,
                MAX(sales.employee_id) AS employee_id,
                MAX(sales.customer_id) AS customer_id,
                MAX(CONCAT(customer_p.first_name, " ", customer_p.last_name)) AS customer_name,
                MAX(customer_p.first_name) AS first_name,
                MAX(customer_p.last_name) AS last_name,
                MAX(customer_p.email) AS email,
                MAX(customer_p.comments) AS comments,
                MAX(IFnull(payments.sale_cash_adjustment, 0)) AS cash_adjustment,
                MAX(IFnull(payments.sale_cash_refund, 0)) AS cash_refund,
                ' . "
                $sale_total AS amount_due,
                MAX(IFnull(payments.sale_payment_amount, 0)) AS amount_tendered,
                (MAX(payments.sale_payment_amount)) - ($sale_total) AS change_due,
                " . '
                MAX(payments.payment_type) AS payment_type,
                MAX(payments.reference_code) AS reference_code';

        $builder = $this->db->table('sales_items AS sales_items');
        $builder->select($sql);

        $builder->join('sales AS sales', 'sales_items.sale_id = sales.sale_id', 'inner');
        $builder->join('people AS customer_p', 'sales.customer_id = customer_p.person_id', 'LEFT');
        $builder->join('customers AS customer', 'sales.customer_id = customer.person_id', 'LEFT');
        $builder->join('sales_payments_temp AS payments', 'sales.sale_id = payments.sale_id', 'LEFT OUTER');
        $builder->join(
            'sales_items_taxes_temp AS sales_items_taxes',
            'sales_items.sale_id = sales_items_taxes.sale_id AND sales_items.item_id = sales_items_taxes.item_id AND sales_items.line = sales_items_taxes.line',
            'LEFT OUTER'
        );

        $builder->where('sales.sale_id', $saleId);

        $builder->groupBy('sales.sale_id, payments.reference_code');
        $builder->orderBy('sales.sale_time', 'asc');

        return $builder->get();
    }

    /**
     * Get number of rows for the takings (sales/manage) view
     */
    public function get_found_rows(?string $search, array $filters): int
    {
        return $this->search($search, $filters, 0, 0, 'sales.sale_time', 'desc', true);
    }

    /**
     * Get the sales data for the takings (sales/manage) view
     */
    public function search(?string $search, array $filters, ?int $rows = 0, ?int $limit_from = 0, ?string $sort = 'sales.sale_time', ?string $order = 'desc', ?bool $count_only = false)
    {
        // Set default values
        if ($rows == null) $rows = 0;
        if ($limit_from == null) $limit_from = 0;
        if ($sort == null) $sort = 'sales.sale_time';
        if ($order == null) $order = 'desc';
        if ($count_only == null) $count_only = false;

        $config = config(OSPOS::class)->settings;
        $db_prefix = $this->db->getPrefix();
        $decimals = totals_decimals();

        // Only non-suspended records
        $where = 'sales.sale_status = 0 AND ';
        $where .= empty($config['date_or_time_format'])
            ? 'DATE(' . $db_prefix . 'sales.sale_time) BETWEEN ' . $this->db->escape($filters['start_date']) . ' AND ' . $this->db->escape($filters['end_date'])
            : 'sales.sale_time BETWEEN ' . $this->db->escape(rawurldecode($filters['start_date'])) . ' AND ' . $this->db->escape(rawurldecode($filters['end_date']));

        $this->create_temp_table_sales_payments_data($where);

        $sale_price = self::lineTotalSql('sales_items.', $decimals);

        $sale_cost = 'SUM(`sales_items`.`item_cost_price` * `sales_items`.`quantity_purchased`)';

        $tax = 'IFNULL(SUM(`sales_items_taxes`.`tax`), 0)';
        $sales_tax = 'IFNULL(SUM(`sales_items_taxes`.`sales_tax`), 0)';
        $internal_tax = 'IFNULL(SUM(`sales_items_taxes`.`internal_tax`), 0)';
        $cash_adjustment = 'IFNULL(SUM(`payments`.`sale_cash_adjustment`), 0)';

        $sale_subtotal = "ROUND(SUM($sale_price), $decimals) - $internal_tax";
        $sale_total = "ROUND(SUM($sale_price), $decimals) + $sales_tax + $cash_adjustment";

        $this->create_temp_table_sales_items_taxes_data($where);

        $builder = $this->db->table('sales_items AS sales_items');

        // get_found_rows case
        if ($count_only) {
            $builder->select('COUNT(DISTINCT `' . $db_prefix . 'sales`.`sale_id`) AS count');
        } else {
            $builder->select([
                '`' . $db_prefix . 'sales`.`sale_id` AS sale_id',
                'MAX(DATE(`' . $db_prefix . 'sales`.`sale_time`)) AS sale_date',
                'MAX(`' . $db_prefix . 'sales`.`sale_time`) AS sale_time',
                'MAX(`' . $db_prefix . 'sales`.`invoice_number`) AS invoice_number',
                'MAX(`' . $db_prefix . 'sales`.`quote_number`) AS quote_number',
                'SUM(`sales_items`.`quantity_purchased`) AS items_purchased',
                'MAX(CONCAT(`customer_p`.`first_name`, " ", `customer_p`.`last_name`)) AS customer_name',
                'MAX(`customer`.`company_name`) AS company_name',
                $sale_subtotal . ' AS subtotal',
                $tax . ' AS tax',
                $sale_total . ' AS total',
                $sale_cost . ' AS cost',
                '(' . $sale_total . ' - ' . $sale_cost . ') AS profit',
                $sale_total . ' AS amount_due',
                'MAX(`payments`.`sale_payment_amount`) AS amount_tendered',
                '(MAX(`payments`.`sale_payment_amount`)) - (' . $sale_total . ') AS change_due',
                'MAX(`payments`.`payment_type`) AS payment_type',
            ], false);
        }

        $builder->join('sales', '`sales_items`.`sale_id` = `' . $db_prefix . 'sales`.`sale_id`', 'inner');
        $builder->join('people AS customer_p', '`' . $db_prefix . 'sales`.`customer_id` = `customer_p`.`person_id`', 'LEFT');
        $builder->join('customers AS customer', '`' . $db_prefix . 'sales`.`customer_id` = `customer`.`person_id`', 'LEFT');
        $builder->join('sales_search_payments_temp AS payments', '`' . $db_prefix . 'sales`.`sale_id` = `payments`.`sale_id`', 'LEFT OUTER');
        $builder->join(
            'sales_items_taxes_temp AS sales_items_taxes',
            'sales_items.sale_id = sales_items_taxes.sale_id AND sales_items.item_id = sales_items_taxes.item_id AND sales_items.line = sales_items_taxes.line',
            'LEFT OUTER'
        );

        $builder->where($where);

        $this->add_filters_to_query($search, $filters, $builder);

        // get_found_rows
        if ($count_only) {
            return $builder->get()->getRow()->count;
        }

        $builder->groupBy('sales.sale_id');

        // Order by sale time by default
        $builder->orderBy($sort, $order);

        if ($rows > 0) {
            $builder->limit($rows, $limit_from);
        }

        return $builder->get();
    }

    /**
     * Get the payment summary for the takings (sales/manage) view
     */
    public function getPaymentsSummary(?string $search, array $filters): array
    {
        $config = config(OSPOS::class)->settings;

        // Get payment summary
        $builder = $this->db->table('sales AS sales');
        $builder->select('payment_type, COUNT(payment_amount) AS count, SUM(payment_amount - cash_refund) AS payment_amount');
        $builder->join('sales_payments', 'sales_payments.sale_id = sales.sale_id');
        $builder->join('people AS customer_p', 'sales.customer_id = customer_p.person_id', 'LEFT');
        $builder->join('customers AS customer', 'sales.customer_id = customer.person_id', 'LEFT');

        if (empty($config['date_or_time_format'])) {
            $builder->where('DATE(sales.sale_time) BETWEEN ' . $this->db->escape($filters['start_date']) . ' AND ' . $this->db->escape($filters['end_date']));
        } else {
            $builder->where('sales.sale_time BETWEEN ' . $this->db->escape(rawurldecode($filters['start_date'])) . ' AND ' . $this->db->escape(rawurldecode($filters['end_date'])));
        }

        if (!empty($search)) {
            if ($filters['is_valid_receipt']) {
                $pieces = explode(' ', $search);
                $builder->where('sales.sale_id', $pieces[1]);
            } else {
                $builder->groupStart();
                $builder->like('customer_p.last_name', $search);    // Customer last name
                $builder->orLike('customer_p.first_name', $search);    // Customer first name
                $builder->orLike('CONCAT(customer_p.first_name, " ", customer_p.last_name)', $search);    // Customer first and last name
                $builder->orLike('customer.company_name', $search);    // Customer company name
                if (ctype_digit($search)) {
                    $builder->orWhere('sales.sale_id', $search);    // Sale ID
                }
                $builder->groupEnd();
            }
        }

        if ($filters['sale_type'] == 'sales') {
            $builder->where('sales.sale_status = ' . COMPLETED . ' AND payment_amount > 0');
        } elseif ($filters['sale_type'] == 'quotes') {
            $builder->where('sales.sale_status = ' . SUSPENDED . ' AND sales.quote_number IS NOT NULL');
        } elseif ($filters['sale_type'] == 'returns') {
            $builder->where('sales.sale_status = ' . COMPLETED . ' AND payment_amount < 0');
        } elseif ($filters['sale_type'] == 'all') {
            $builder->where('sales.sale_status = ' . COMPLETED);
        }

        if ($filters['only_invoices']) {
            $builder->where('invoice_number IS NOT NULL');
        }

        if ($filters['only_cash']) {
            $builder->like('payment_type', lang('Sales.cash'));
        }

        if ($filters['only_due']) {
            $builder->like('payment_type', lang('Sales.due'));
        }

        if ($filters['only_check']) {
            $builder->like('payment_type', lang('Sales.check'));
        }

        if ($filters['only_creditcard']) {
            $builder->like('payment_type', lang('Sales.credit'));
        }

        if ($filters['only_debit']) {
            $builder->like('payment_type', lang('Sales.debit'));
        }

        if ($filters['only_bank_transfer']) {
            $builder->like('payment_type', lang('Sales.bank_transfer'));
        }

        if ($filters['only_wallet']) {
            $builder->like('payment_type', lang('Sales.wallet'));
        }

        $builder->groupBy('payment_type');

        $payments = $builder->get()->getResultArray();

        // Consider Gift Card as only one type of payment and do not show "Gift Card: 1, Gift Card: 2, etc." in the total
        $gift_card_count = 0;
        $gift_card_amount = 0;

        foreach ($payments as $key => $payment) {
            if (strstr($payment['payment_type'], lang('Sales.giftcard'))) {
                $gift_card_count  += $payment['count'];
                $gift_card_amount += $payment['payment_amount'];

                // Remove the "Gift Card: 1", "Gift Card: 2", etc. payment string
                unset($payments[$key]);
            }
        }

        if ($gift_card_count > 0) {
            $payments[] = ['payment_type' => lang('Sales.giftcard'), 'count' => $gift_card_count, 'payment_amount' => $gift_card_amount];
        }

        return $payments;
    }

    /**
     * Gets total of rows
     */
    public function get_total_rows(): int
    {
        $builder = $this->db->table('sales');

        return $builder->countAllResults();
    }

    /**
     * Gets search suggestions
     */
    public function get_search_suggestions(?string $search, int $limit = 25): array
    {
        $suggestions = [];

        if (!$this->isValidReceipt($search)) {
            $builder = $this->db->table('sales');
            $builder->distinct()->select('first_name, last_name');
            $builder->join('people', 'people.person_id = sales.customer_id');
            $builder->like('last_name', $search);
            $builder->orLike('first_name', $search);
            $builder->orLike('CONCAT(first_name, " ", last_name)', $search);
            $builder->orLike('company_name', $search);
            $builder->orderBy('last_name', 'asc');

            foreach ($builder->get()->getResultArray() as $result) {
                $suggestions[] = ['label' => $result['first_name'] . ' ' . $result['last_name']];
            }
        } else {
            $suggestions[] = ['label' => $search];
        }

        return $suggestions;
    }

    /**
     * Gets total of invoice rows
     */
    public function get_invoice_count(): int
    {
        $builder = $this->db->table('sales');
        $builder->where('invoice_number IS NOT NULL');

        return $builder->countAllResults();
    }

    /**
     * Gets sale by invoice number
     */
    public function get_sale_by_invoice_number(string $invoice_number): ResultInterface
    {
        $builder = $this->db->table('sales');
        $builder->where('invoice_number', $invoice_number);

        return $builder->get();
    }

    public function get_invoice_number_for_year(string $year = '', int $start_from = 0): int
    {
        return $this->get_number_for_year('invoice_number', $year, $start_from);
    }

    public function get_quote_number_for_year(string $year = '', int $start_from = 0): int
    {
        return $this->get_number_for_year('quote_number', $year, $start_from);
    }

    /**
     * Gets invoice number by year
     */
    private function get_number_for_year(string $field, string $year = '', int $start_from = 0): int
    {
        $year = $year == '' ? date('Y') : $year;

        $builder = $this->db->table('sales');
        $builder->select('COUNT( 1 ) AS number_year');
        $builder->where('DATE_FORMAT(sale_time, "%Y" ) = ', $year);
        $builder->where("$field IS NOT NULL");
        $result = $builder->get()->getRowArray();

        return $start_from + $result['number_year'];
    }

    /**
     * Checks if valid receipt
     */
    public function isValidReceipt(string|null &$receiptSaleId): bool
    {
        $config = config(OSPOS::class)->settings;

        if (!empty($receiptSaleId)) {
            // POS #
            $pieces = explode(' ', trim($receiptSaleId));

            if (count($pieces) == 2 && strtoupper($pieces[0]) === 'POS' && ctype_digit($pieces[1])) {
                return $this->exists((int)$pieces[1]);
            } elseif ($config['invoice_enable']) {
                $saleInfo = $this->get_sale_by_invoice_number($receiptSaleId);

                if ($saleInfo->getNumRows() > 0) {
                    $receiptSaleId = 'POS ' . $saleInfo->getRow()->sale_id;

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Checks if sale exists
     */
    public function exists(int $saleId): bool
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        return $builder->get()->getNumRows() == 1;
    }

    /**
     * Update sale
     */
    public function update($saleId = null, $sale_data = null): bool
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);
        $update_data = $sale_data;
        unset($update_data['payments']);
        $success = $builder->update($update_data);

        // Touch payment only if update sale is successful and there is a payments object otherwise the result would be to delete all the payments associated to the sale
        if ($success && !empty($sale_data['payments'])) {
            // Run these queries as a transaction, we want to make sure we do all or nothing
            $this->db->transStart();

            $builder = $this->db->table('sales_payments');

            // Add new payments
            foreach ($sale_data['payments'] as $payment) {
                $payment_id = $payment['payment_id'];
                $payment_type = $payment['payment_type'];
                $payment_amount = $payment['payment_amount'];
                $cash_refund = $payment['cash_refund'];
                $cash_adjustment = $payment['cash_adjustment'];
                $employee_id = $payment['employee_id'];

                if ($payment_id == NEW_ENTRY && $payment_amount != 0) {
                    // Add a new payment transaction
                    $sales_payments_data = [
                        'sale_id'         => $saleId,
                        'payment_type'    => $payment_type,
                        'payment_amount'  => $payment_amount,
                        'cash_refund'     => $cash_refund,
                        'cash_adjustment' => $cash_adjustment,
                        'employee_id'     => $employee_id,
                        'reference_code'  => $payment['reference_code'] ?? '',
                    ];
                    $success = $builder->insert($sales_payments_data);
                } elseif ($payment_id != NEW_ENTRY) {
                    if ($payment_amount != 0 || $cash_refund != 0) {
                        // Update existing payment transactions (payment_type only)
                        $sales_payments_data = [
                            'payment_type'    => $payment_type,
                            'payment_amount'  => $payment_amount,
                            'cash_refund'     => $cash_refund,
                            'cash_adjustment' => $cash_adjustment,
                        ];

                        $builder->where('payment_id', $payment_id);
                        $success = $builder->update($sales_payments_data);
                    } else {
                        // Remove existing payment transactions without an amount or a refund
                        $success = $builder->delete(['payment_id' => $payment_id]);
                    }
                }
            }

            $this->db->transComplete();
            $success &= $this->db->transStatus();
        }

        return $success;
    }

    /**
     * Save the sale information after the sales is complete but before the final document is printed
     * The sales_taxes variable needs to be initialized to an empty array before calling
     * @throws ReflectionException
     */
    public function save_value(
        int     $saleId,
        string  &$saleStatus,
        array   &$items,
        int     $customerId,
        int     $employeeId,
        string  $comment,
        ?string $invoiceNumber,
        ?string $workOrderNumber,
        ?string $quoteNumber,
        int     $saleType,
        ?array  $payments,
        ?int    $dinnerTableId,
        ?array  &$salesTaxes,
        ?string $saleTime = null,
        bool    $isEdit = false,
        ?string $loadedVersion = null
    ): int {
        $config = config(OSPOS::class)->settings;
        $attribute = model(Attribute::class);
        $customer = model(Customer::class);
        $inventory = model('Inventory');
        $item = model(Item::class);

        $itemQuantity = model(Item_quantity::class);

        if (count($items) == 0) {
            return -1;
        }

        $now = date('Y-m-d H:i:s');
        $salesData = [
            'sale_time'         => $saleTime ?? $now,
            'customer_id'       => $customer->exists($customerId) ? $customerId : null,
            'employee_id'       => $employeeId,
            'comment'           => $comment,
            'sale_status'       => $saleStatus,
            'invoice_number'    => $invoiceNumber,
            'quote_number'      => $quoteNumber,
            'work_order_number' => $workOrderNumber,
            'dinner_table_id'   => $dinnerTableId,
            'sale_type'         => $saleType,
        ];

        // Run these queries as a transaction, we want to make sure we do all or nothing
        $this->db->transStart();

        if ($saleId != NEW_ENTRY) {
            if (!$this->lockSale($saleId, $isEdit ? COMPLETED : SUSPENDED)) {
                $this->db->transComplete();

                return -1;
            }

            if ($isEdit) {
                $previousSale = $this->getHeader($saleId);
                $previousItems = $this->getSaleItems($saleId)->getResultArray();
                unset($salesData['employee_id']);

                if ($saleTime === null) {
                    unset($salesData['sale_time']);
                }

                if ($this->getVersion($saleId) !== $loadedVersion) {
                    $this->db->transRollback();

                    return SALE_CHANGED;
                }

                $storedPaymentIds = array_map('intval', array_column($this->getSalePayments($saleId)->getResultArray(), 'payment_id'));
                $removedPaymentIds = array_diff($storedPaymentIds, array_map('intval', array_column($payments, 'payment_id')));

                if (!$this->removePayments($saleId, $removedPaymentIds, $previousSale)) {
                    $this->db->transRollback();

                    return -1;
                }
            }

            $this->clear_suspended_sale_detail($saleId, $isEdit);
        }

        $builder = $this->db->table('sales');
        if ($saleId == NEW_ENTRY) {
            $builder->insert($salesData);
            $saleId = $this->db->insertID();
        } else {
            $builder->where('sale_id', $saleId);
            $builder->update($salesData);
        }

        $totalAmount = 0;
        $totalAmountUsed = 0;

        foreach ($payments as $paymentId => $payment) {
            $splitPayment = explode(':', $payment['payment_type'], 2);
            $paymentPrefix = $splitPayment[0];

            if ($isEdit && isset($payment['payment_id'])) {
                $this->db->table('sales_payments')
                    ->where(['payment_id' => $payment['payment_id'], 'sale_id' => $saleId])
                    ->update(['payment_amount' => $payment['payment_amount']]);

                // A discount is not money spent, so it earns no points
                if ($paymentPrefix !== PAYMENT_TYPE_ORDER_DISCOUNT) {
                    $totalAmount = floatval($totalAmount) + floatval($payment['payment_amount']) - floatval($payment['cash_refund']);
                }

                if ($paymentPrefix === lang('Sales.rewards')) {
                    $totalAmountUsed = floatval($totalAmountUsed) + floatval($payment['payment_amount']);
                }

                continue;
            }

            // A suspended sale can still change or be discarded, so gift cards and points are only used when it completes
            if ((int) $saleStatus !== COMPLETED) {
                $paymentPrefix = '';
            }

            if ($paymentPrefix === lang('Sales.giftcard')) {
                if (! $this->applyGiftcardPayment(
                    $splitPayment[1] ?? null,
                    (float) $payment['payment_amount'],
                    // An older return can be stored as an ordinary sale with a negative total
                    $isEdit && (float) $payment['payment_amount'] < 0 ? SALE_TYPE_RETURN : $saleType,
                    $saleStatus
                )) {
                    $this->db->transRollback();

                    return INSUFFICIENT_GIFTCARD_BALANCE;
                }
            } elseif ($paymentPrefix === lang('Sales.rewards')) {
                if (! $customer->adjustRewardPoints($customerId, -(float) $payment['payment_amount'])) {
                    $this->db->transRollback();

                    return INSUFFICIENT_REWARD_POINTS;
                }

                $totalAmountUsed = floatval($totalAmountUsed) + floatval($payment['payment_amount']);
            }

            $salesPaymentsData = [
                'sale_id'         => $saleId,
                'payment_type'    => $payment['payment_type'],
                'payment_amount'  => $payment['payment_amount'],
                'cash_refund'     => $payment['cash_refund'],
                'cash_adjustment' => $payment['cash_adjustment'],
                'employee_id'     => $employeeId,
                'payment_time'    => $isEdit ? $now : ($saleTime ?? $now),
                'reference_code'  => $payment['reference_code'] ?? '',
            ];

            $builder = $this->db->table('sales_payments');
            $builder->insert($salesPaymentsData);

            if ($payment['payment_type'] !== PAYMENT_TYPE_ORDER_DISCOUNT) {
                $totalAmount = floatval($totalAmount) + floatval($payment['payment_amount']) - floatval($payment['cash_refund']);
            }
        }

        $previousPoints = $isEdit ? model(Rewards::class)->takeBySale($saleId) : 0.0;

        if ((int) $saleStatus === COMPLETED) {
            $this->save_customer_rewards($customerId, $saleId, $totalAmount, $totalAmountUsed);
        }

        if ($previousPoints !== 0.0 && !$customer->adjustRewardPoints((int) $previousSale->customer_id, -$previousPoints)) {
            $this->db->transRollback();

            return INSUFFICIENT_REWARD_POINTS;
        }

        $customer = $customer->getInfo($customerId);

        foreach ($items as $line => $itemData) {
            $curItemInfo = $item->getInfo($itemData['item_id']);

            if ($itemData['price'] == 0.00) {
                $itemData['discount'] = 0.00;
            }

            $salesItemsData = [
                'sale_id'            => $saleId,
                'item_id'            => $itemData['item_id'],
                'line'               => $itemData['line'],
                'description'        => character_limiter($itemData['description'], 255),
                'serialnumber'       => character_limiter($itemData['serialnumber'], 30),
                'quantity_purchased' => $itemData['quantity'],
                'discount'           => $itemData['discount'],
                'discount_type'      => $itemData['discount_type'],
                'item_cost_price'    => $itemData['cost_price'],
                'item_unit_price'    => $itemData['price'],
                'item_location'      => $itemData['item_location'],
                'print_option'       => $itemData['print_option'],
            ];

            $builder = $this->db->table('sales_items');
            $builder->insert($salesItemsData);

            if (!$isEdit && $curItemInfo->stock_type == HAS_STOCK && $saleStatus == COMPLETED) {
                // Update stock quantity if item type is a standard stock item and the sale is a standard sale
                if (! $itemQuantity->changeQuantity(
                    $itemData['item_id'],
                    $itemData['item_location'],
                    -(float) $itemData['quantity'],
                )) {
                    $this->db->transRollback();

                    return INSUFFICIENT_STOCK;
                }

                // If an items was deleted but later returned it's restored with this rule
                if ($itemData['quantity'] < 0) {
                    $item->undelete($itemData['item_id']);
                }

                // Inventory Count Details
                $saleRemarks = 'POS ' . $saleId;
                $invData = [
                    'trans_date'      => date('Y-m-d H:i:s'),
                    'trans_items'     => $itemData['item_id'],
                    'trans_user'      => $employeeId,
                    'trans_location'  => $itemData['item_location'],
                    'trans_comment'   => $saleRemarks,
                    'trans_inventory' => -$itemData['quantity'],
                ];

                $inventory->insert($invData, false);
            }

            if (!$isEdit || !in_array((int) $itemData['item_id'], array_map('intval', array_column($previousItems, 'item_id')), true)) {
                $attribute->copy_attribute_links($itemData['item_id'], 'sale_id', $saleId);
            }
        }

        if ($isEdit && !$this->moveStockDifference($saleId, $previousItems, $items, $employeeId)) {
            $this->db->transRollback();

            return INSUFFICIENT_STOCK;
        }

        if ($customerId == NEW_ENTRY || $customer->taxable) {
            $this->save_sales_tax($saleId, $salesTaxes[0]);
            $this->save_sales_items_taxes($saleId, $salesTaxes[1]);
        }

        if (!$isEdit && $config['dinner_table_enable']) {
            $dinnerTable = model(Dinner_table::class);
            if ($saleStatus == COMPLETED) {
                $dinnerTable->release($dinnerTableId);
            } else {
                $dinnerTable->occupy($dinnerTableId);
            }
        }

        $this->db->transComplete();

        return $this->db->transStatus() ? $saleId : -1;
    }

    /**
     * Lock the sale until the current transaction ends.
     */
    private function lockSale(int $saleId, int $expectedStatus): bool
    {
        $query = $this->db->query(
            'SELECT sale_status FROM ' . $this->db->prefixTable('sales') . ' WHERE sale_id = ? FOR UPDATE',
            [$saleId]
        );

        if ($query === false) {
            return false;
        }

        $sale = $query->getRow();

        return $sale !== null && (int) $sale->sale_status === $expectedStatus;
    }

    /**
     * Books only the difference between the old and new lines, so an edit that keeps the quantities leaves no stock history.
     */
    private function moveStockDifference(int $saleId, array $previousItems, array $newItems, int $employeeId): bool
    {
        $changes = [];

        foreach ($previousItems as $line) {
            $changes[(int) $line['item_id']][(int) $line['item_location']] = bcadd($changes[(int) $line['item_id']][(int) $line['item_location']] ?? '0', (string) $line['quantity_purchased'], 3);
        }

        foreach ($newItems as $line) {
            $changes[(int) $line['item_id']][(int) $line['item_location']] = bcsub($changes[(int) $line['item_id']][(int) $line['item_location']] ?? '0', (string) $line['quantity'], 3);
        }

        $item         = model(Item::class);
        $itemQuantity = model(Item_quantity::class);
        $inventory    = model(Inventory::class);

        foreach ($changes as $itemId => $locations) {
            if ((int) $item->getInfo($itemId)->stock_type !== HAS_STOCK) {
                continue;
            }

            foreach ($locations as $locationId => $change) {
                if (bccomp($change, '0', 3) === 0) {
                    continue;
                }

                $movement = [
                    'trans_date'      => date('Y-m-d H:i:s'),
                    'trans_items'     => $itemId,
                    'trans_user'      => $employeeId,
                    'trans_location'  => $locationId,
                    'trans_comment'   => 'POS ' . $saleId,
                    'trans_inventory' => $change,
                ];

                if (!$itemQuantity->changeQuantity($itemId, $locationId, (float) $change) || !$inventory->insert($movement, false)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Deletes payments taken off a completed sale and gives back the gift card value or points they had used.
     */
    private function removePayments(int $saleId, array $paymentIds, object $sale): bool
    {
        foreach ($this->getSalePayments($saleId)->getResultArray() as $payment) {
            if (!in_array((int) $payment['payment_id'], $paymentIds, true)) {
                continue;
            }

            [$type, $giftcardNumber] = explode(':', $payment['payment_type'], 2) + [1 => ''];
            $amount = (float) $payment['payment_amount'];

            if ($type === lang('Sales.giftcard') && $amount !== 0.0) {
                $giftcard = model(Giftcard::class);
                $isReversed = $amount > 0.0
                    ? $giftcard->incrementGiftcardValue($giftcardNumber, $amount)
                    : $giftcard->decrementGiftcardValue($giftcardNumber, abs($amount));
            } elseif ($type === lang('Sales.rewards') && $amount !== 0.0) {
                $isReversed = model(Customer::class)->adjustRewardPoints((int) $sale->customer_id, $amount);
            } else {
                $isReversed = true;
            }

            if (!$isReversed || !$this->db->table('sales_payments')->where('payment_id', $payment['payment_id'])->delete()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Changes whenever the stored sale, its lines or its payments change.
     */
    public function getVersion(int $saleId): string
    {
        $rows = [$this->getHeader($saleId)];

        foreach (['sales_items' => 'line', 'sales_payments' => 'payment_id'] as $table => $order) {
            $rows[] = $this->db->table($table)->where('sale_id', $saleId)->orderBy($order)->get()->getResultArray();
        }

        return sha1(json_encode($rows, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * Tax rates the items of a sale were sold with, keyed by item id. An item sold without tax has an empty list.
     * Empty when the customer of the sale is not taxable, because no rates were stored then.
     *
     * @return array<int, list<array{name: string, percent: string}>>
     */
    public function getStoredTaxRates(int $saleId): array
    {
        $items = $this->db->table('sales_items')
            ->distinct()
            ->select('sales_items.item_id')
            ->join('sales', 'sales.sale_id = sales_items.sale_id')
            ->join('customers', 'customers.person_id = sales.customer_id', 'left')
            ->where('sales_items.sale_id', $saleId)
            ->groupStart()
                ->where('sales.customer_id', null)
                ->orWhere('customers.taxable', 1)
            ->groupEnd()
            ->get()->getResultArray();
        $rates = array_fill_keys(array_map('intval', array_column($items, 'item_id')), []);

        if ($rates === []) {
            return [];
        }

        $taxes = $this->db->table('sales_items_taxes')
            ->distinct()
            ->select('item_id, name, percent')
            ->where('sale_id', $saleId)
            ->get()->getResultArray();

        foreach ($taxes as $tax) {
            $rates[(int) $tax['item_id']][] = ['name' => $tax['name'], 'percent' => $tax['percent']];
        }

        return $rates;
    }

    /**
     * SQL for the total of one sales_items row after its discount, the same way as Sale_lib::get_item_discount().
     * $prefix is the table alias with its dot, or empty.
     */
    public static function lineTotalSql(string $prefix, int $decimals): string
    {
        $amount = "{$prefix}quantity_purchased * {$prefix}item_unit_price";

        return "CASE WHEN {$prefix}discount_type = " . PERCENT
            . " THEN {$amount} - ROUND({$amount} * {$prefix}discount / 100, {$decimals})"
            . " ELSE {$amount} - SIGN({$prefix}quantity_purchased) * ABS({$prefix}discount) END";
    }

    public function getHeader(int $saleId): ?object
    {
        return $this->db->table('sales')->where('sale_id', $saleId)->get()->getRow();
    }

    private function applyGiftcardPayment(?string $giftcardNumber, float $amount, int $saleType, string $saleStatus): bool
    {
        $isReturnCredit = $saleType === SALE_TYPE_RETURN && $amount < 0;

        if ($isReturnCredit && $saleStatus != COMPLETED) {
            return true;
        }

        if (empty($giftcardNumber)) {
            return false;
        }

        $giftcard = model(Giftcard::class);

        if ($isReturnCredit) {
            return $giftcard->incrementGiftcardValue($giftcardNumber, abs($amount));
        }

        return $giftcard->decrementGiftcardValue($giftcardNumber, $amount);
    }

    /**
     * Saves sale tax
     */
    public function save_sales_tax(int $saleId, array $sales_taxes): void
    {
        $builder = $this->db->table('sales_taxes');

        foreach ($sales_taxes as $line => $sales_tax) {
            $sales_tax['sale_id'] = $saleId;
            $builder->insert($sales_tax);
        }
    }

    /**
     * Apply customer sales tax if the customer sales tax is enabled
     * The original tax is still supported if the user configures it,
     * but it won't make sense unless it's used exclusively for the purpose
     * of VAT tax which becomes a price component.  VAT taxes must still be reported
     * as a separate tax entry on the invoice.
     */
    public function save_sales_items_taxes(int $saleId, array $sales_item_taxes): void
    {
        $builder = $this->db->table('sales_items_taxes');

        foreach ($sales_item_taxes as $line => $tax_item) {
            $sales_items_taxes = [
                'sale_id'           => $saleId,
                'item_id'           => $tax_item['item_id'],
                'line'              => $tax_item['line'],
                'name'              => $tax_item['name'],
                'percent'           => $tax_item['percent'],
                'tax_type'          => $tax_item['tax_type'],
                'rounding_code'     => $tax_item['rounding_code'],
                'cascade_sequence'  => $tax_item['cascade_sequence'],
                'item_tax_amount'   => $tax_item['item_tax_amount'],
                'sales_tax_code_id' => $tax_item['sales_tax_code_id'],
                'tax_category_id'   => $tax_item['tax_category_id'],
                'jurisdiction_id'   => $tax_item['jurisdiction_id'],
            ];

            $builder->insert($sales_items_taxes);
        }
    }

    /**
     * Return the taxes that were charged
     */
    public function get_sales_taxes(int $saleId): array
    {
        $builder = $this->db->table('sales_taxes');
        $builder->where('sale_id', $saleId);
        $builder->orderBy('print_sequence', 'asc');

        $query = $builder->get();

        return $query->getResultArray();
    }

    /**
     * Return the taxes applied to a sale for a particular item
     */
    public function get_sales_item_taxes(int $saleId, int $item_id): array
    {
        $builder = $this->db->table('sales_items_taxes');
        $builder->select('item_id, name, percent');
        $builder->where('sale_id', $saleId);
        $builder->where('item_id', $item_id);

        // Return an array of taxes for an item
        return $builder->get()->getResultArray();
    }

    /**
     * Deletes list of sales
     * @throws ReflectionException
     */
    public function delete_list(array $sale_ids, int $employee_id, bool $update_inventory = true): bool
    {
        $result = true;

        foreach ($sale_ids as $saleId) {
            $result &= $this->delete($saleId, false, $update_inventory, $employee_id);
        }

        return $result;
    }

    /**
     * Restores list of sales
     */
    public function restore_list(array $sale_ids, int $employee_id, bool $update_inventory = true): bool
    {
        foreach ($sale_ids as $saleId) {
            $this->update_sale_status($saleId, SUSPENDED);
        }

        return true;
    }

    /**
     * Delete sale.  Hard deletes are not supported for sales transactions.
     * When a sale is "deleted" it is simply changed to a status of canceled.
     * However, if applicable the inventory still needs to be updated
     * @throws ReflectionException
     */
    public function delete($saleId = null, bool $purge = false, bool $update_inventory = true, $employee_id = null): bool
    {
        // Start a transaction to assure data integrity
        $this->db->transStart();

        $sale_status = $this->getSaleStatus($saleId);

        if ($update_inventory && $sale_status == COMPLETED) {
            // Defect, not all item deletions will be undone?
            // Get array with all the items involved in the sale to update the inventory tracking
            $inventory = model('Inventory');
            $item = model(Item::class);
            $item_quantity = model(Item_quantity::class);

            $items = $this->getSaleItems($saleId)->getResultArray();

            foreach ($items as $item_data) {
                $cur_item_info = $item->getInfo($item_data['item_id']);

                if ($cur_item_info->stock_type == HAS_STOCK) {
                    // Create query to update inventory tracking
                    $inv_data = [
                        'trans_date'      => date('Y-m-d H:i:s'),
                        'trans_items'     => $item_data['item_id'],
                        'trans_user'      => $employee_id,
                        'trans_comment'   => 'Deleting sale ' . $saleId,
                        'trans_location'  => $item_data['item_location'],
                        'trans_inventory' => $item_data['quantity_purchased'],
                    ];
                    // Update inventory
                    $inventory->insert($inv_data, false);

                    // Update quantities
                    $item_quantity->changeQuantity($item_data['item_id'], $item_data['item_location'], $item_data['quantity_purchased']);
                }
            }
        }

        $this->update_sale_status($saleId, CANCELED);

        // Execute transaction
        $this->db->transComplete();

        return $this->db->transStatus();
    }

    /**
     * Gets sale item
     */
    public function getSaleItems(int $saleId): ResultInterface
    {
        $builder = $this->db->table('sales_items');
        $builder->where('sale_id', $saleId);

        return $builder->get();
    }

    /**
     * Used by the invoice and receipt programs
     */
    public function get_sale_items_ordered(int $saleId): ResultInterface
    {
        $config = config(OSPOS::class)->settings;
        $item = model(Item::class);

        $builder = $this->db->table('sales_items AS sales_items');
        $builder->select('
            sales_items.sale_id,
            sales_items.item_id,
            sales_items.description,
            serialnumber,
            line,
            quantity_purchased,
            item_cost_price,
            item_unit_price,
            discount,
            discount_type,
            item_location,
            print_option,
            ' . $item->get_item_name('name') . ',
            category,
            item_type,
            stock_type');
        $builder->join('items AS items', 'sales_items.item_id = items.item_id');
        $builder->where('sales_items.sale_id', $saleId);

        // Entry sequence (this will render kits in the expected sequence)
        if ($config['line_sequence'] == '0') {
            $builder->orderBy('line', 'asc');
        }
        // Group by Stock Type (nonstock first - type 1, stock next - type 0)
        elseif ($config['line_sequence'] == '1') {
            $builder->orderBy('stock_type', 'desc');
            $builder->orderBy('sales_items.description', 'asc');
            $builder->orderBy('items.name', 'asc');
            $builder->orderBy('items.qty_per_pack', 'asc');
        }
        // Group by Item Category
        elseif ($config['line_sequence'] == '2') {
            $builder->orderBy('category', 'asc');
            $builder->orderBy('sales_items.description', 'asc');
            $builder->orderBy('items.name', 'asc');
            $builder->orderBy('items.qty_per_pack', 'asc');
        }
        // Group by entry sequence in descending sequence (the Standard)
        else {
            $builder->orderBy('line', 'desc');
        }

        return $builder->get();
    }

    /**
     * Gets sale payments
     */
    public function getSalePayments(int $saleId): ResultInterface
    {
        $builder = $this->db->table('sales_payments');
        $builder->where('sale_id', $saleId);

        return $builder->get();
    }

    public function getOrderDiscountTotal(int $saleId): float
    {
        $row = $this->db->table('sales_payments')
            ->select('SUM(payment_amount - cash_refund) AS discount', false)
            ->where(['sale_id' => $saleId, 'payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT])
            ->get()->getRow();

        return (float) ($row?->discount ?? 0);
    }

    /**
     * Gets sale payment options
     */
    public function get_payment_options(bool $giftcard = true, bool $reward_points = true): array
    {
        $payments = get_payment_options();

        if ($giftcard) {
            $payments[lang('Sales.giftcard')] = lang('Sales.giftcard');
        }

        if ($reward_points) {
            $payments[lang('Sales.rewards')] = lang('Sales.rewards');
        }
        $sale_lib = new Sale_lib();
        if ($sale_lib->get_mode() == 'sale_work_order') {
            $payments[lang('Sales.cash_deposit')] = lang('Sales.cash_deposit');
            $payments[lang('Sales.credit_deposit')] = lang('Sales.credit_deposit');
        }

        return $payments;
    }

    /**
     * Gets sale customer name
     */
    public function get_customer(int $saleId): object
    {
        $customer = model(Customer::class);

        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        return $customer->getInfo($builder->get()->getRow()->customer_id);
    }

    /**
     * Gets sale employee name
     */
    public function get_employee(int $saleId): object
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        $employee = model(Employee::class);

        return $employee->getInfo($builder->get()->getRow()->employee_id);
    }

    /**
     * Checks if quote number exists
     */
    public function check_quote_number_exists(string $quote_number, string $saleId = ''): bool
    {
        $builder = $this->db->table('sales');
        $builder->where('quote_number', $quote_number);

        if (!empty($saleId)) {
            $builder->where('sale_id !=', $saleId);
        }

        return $builder->get()->getNumRows() == 1;
    }

    /**
     * Checks if invoice number exists
     */
    public function check_invoice_number_exists(string $invoice_number, string $saleId = ''): bool
    {
        $builder = $this->db->table('sales');
        $builder->where('invoice_number', $invoice_number);

        if (!empty($saleId)) {
            $builder->where('sale_id !=', $saleId);
        }

        return $builder->get()->getNumRows() == 1;
    }

    /**
     * Checks if work order number exists
     */
    public function check_work_order_number_exists(string $workOrderNumber, string $saleId = ''): bool
    {
        $builder = $this->db->table('sales');
        $builder->where('invoice_number', $workOrderNumber);
        if (!empty($saleId)) {
            $builder->where('sale_id !=', $saleId);
        }

        return $builder->get()->getNumRows() == 1;
    }

    /**
     * Gets Giftcard value
     */
    public function get_giftcard_value(string $giftcardNumber): float
    {
        $giftcard = model(Giftcard::class);

        if (!$giftcard->exists($giftcard->getGiftcardId($giftcardNumber))) {
            return 0;
        }

        $builder = $this->db->table('giftcards');
        $builder->where('giftcard_number', $giftcardNumber);

        return $builder->get()->getRow()->value;
    }

    /**
     * Creates sales temporary dimensional table
     * We create a temp table that allows us to do easy report/sales queries
     */
    public function create_temp_table(array $inputs): void
    {
        $config = config(OSPOS::class)->settings;

        if (empty($inputs['sale_id'])) {
            if (empty($config['date_or_time_format'])) {
                $where = 'DATE(sales.sale_time) BETWEEN ' . $this->db->escape($inputs['start_date']) . ' AND ' . $this->db->escape($inputs['end_date']);
            } else {
                $where = 'sales.sale_time BETWEEN ' . $this->db->escape(rawurldecode($inputs['start_date'])) . ' AND ' . $this->db->escape(rawurldecode($inputs['end_date']));
            }
        } else {
            $where = 'sales.sale_id = ' . $this->db->escape($inputs['sale_id']);
        }

        $decimals = totals_decimals();

        $sale_price = self::lineTotalSql('sales_items.', $decimals);

        $sale_cost = 'SUM(sales_items.item_cost_price * sales_items.quantity_purchased)';

        $tax = 'IFNULL(SUM(sales_items_taxes.tax), 0)';
        $sales_tax = 'IFNULL(SUM(sales_items_taxes.sales_tax), 0)';
        $internal_tax = 'IFNULL(SUM(sales_items_taxes.internal_tax), 0)';
        $cash_adjustment = 'IFNULL(SUM(payments.sale_cash_adjustment), 0)';

        if ($config['tax_included']) {
            $sale_total = "ROUND(SUM($sale_price), $decimals) + $cash_adjustment";
            $sale_subtotal = "$sale_total - $internal_tax";
        } else {
            $sale_subtotal = "ROUND(SUM($sale_price), $decimals) - $internal_tax + $cash_adjustment";
            $sale_total = "ROUND(SUM($sale_price), $decimals) + $sales_tax + $cash_adjustment";
        }

        // Create a temporary table to contain all the sum of taxes per sale item
        $sql = 'CREATE TEMPORARY TABLE IF NOT EXISTS ' . $this->db->prefixTable('sales_items_taxes_temp') .
            ' (INDEX(sale_id), INDEX(item_id)) ENGINE=MEMORY
            (
                SELECT sales_items_taxes.sale_id AS sale_id,
                    sales_items_taxes.item_id AS item_id,
                    sales_items_taxes.line AS line,
                    SUM(ROUND(sales_items_taxes.item_tax_amount, ' . $decimals . ')) AS tax,
                    SUM(ROUND(CASE WHEN sales_items_taxes.tax_type = 0 THEN sales_items_taxes.item_tax_amount ELSE 0 END, ' . $decimals . ')) AS internal_tax,
                    SUM(ROUND(CASE WHEN sales_items_taxes.tax_type = 1 THEN sales_items_taxes.item_tax_amount ELSE 0 END, ' . $decimals . ')) AS sales_tax
                FROM ' . $this->db->prefixTable('sales_items_taxes') . ' AS sales_items_taxes
                INNER JOIN ' . $this->db->prefixTable('sales') . ' AS sales
                    ON sales.sale_id = sales_items_taxes.sale_id
                INNER JOIN ' . $this->db->prefixTable('sales_items') . ' AS sales_items
                    ON sales_items.sale_id = sales_items_taxes.sale_id AND sales_items.line = sales_items_taxes.line
                WHERE ' . $where . '
                GROUP BY sales_items_taxes.sale_id, sales_items_taxes.item_id, sales_items_taxes.line
            )';

        $this->db->query($sql);

        // Create a temporary table to contain all the payment types and amount
        $sql = 'CREATE TEMPORARY TABLE IF NOT EXISTS ' . $this->db->prefixTable('sales_payments_temp') .
            ' (PRIMARY KEY(sale_id), INDEX(sale_id))
            (
                SELECT payments.sale_id AS sale_id,
                    SUM(CASE WHEN payments.cash_adjustment = 0 THEN payments.payment_amount ELSE 0 END) AS sale_payment_amount,
                    SUM(CASE WHEN payments.cash_adjustment = 1 THEN payments.payment_amount ELSE 0 END) AS sale_cash_adjustment,
                    SUM(payments.cash_refund) AS sale_cash_refund,
                    GROUP_CONCAT(CONCAT(payments.payment_type, " ", (payments.payment_amount - payments.cash_refund)) SEPARATOR ", ") AS payment_type,
                    GROUP_CONCAT(NULLIF(payments.reference_code, "") SEPARATOR ", ") AS reference_code
                FROM ' . $this->db->prefixTable('sales_payments') . ' AS payments
                INNER JOIN ' . $this->db->prefixTable('sales') . ' AS sales
                    ON sales.sale_id = payments.sale_id
                WHERE ' . $where . '
                GROUP BY payments.sale_id
            )';

        $this->db->query($sql);
        $item = model(Item::class);
        $sql = 'CREATE TEMPORARY TABLE IF NOT EXISTS ' . $this->db->prefixTable('sales_items_temp') .
            ' (INDEX(sale_date), INDEX(sale_time), INDEX(sale_id))
            (
                SELECT
                    MAX(DATE(sales.sale_time)) AS sale_date,
                    MAX(sales.sale_time) AS sale_time,
                    sales.sale_id AS sale_id,
                    MAX(sales.sale_status) AS sale_status,
                    MAX(sales.sale_type) AS sale_type,
                    MAX(sales.comment) AS comment,
                    MAX(sales.invoice_number) AS invoice_number,
                    MAX(sales.quote_number) AS quote_number,
                    MAX(sales.customer_id) AS customer_id,
                    MAX(CONCAT(customer_p.first_name, " ", customer_p.last_name)) AS customer_name,
                    MAX(customer_p.first_name) AS customer_first_name,
                    MAX(customer_p.last_name) AS customer_last_name,
                    MAX(customer_p.email) AS customer_email,
                    MAX(customer_p.comments) AS customer_comments,
                    MAX(customer.company_name) AS customer_company_name,
                    MAX(sales.employee_id) AS employee_id,
                    MAX(CONCAT(employee.first_name, " ", employee.last_name)) AS employee_name,
                    items.item_id AS item_id,
                    MAX(' . $item->get_item_name() . ') AS name,
                    MAX(items.item_number) AS item_number,
                    MAX(items.category) AS category,
                    MAX(items.supplier_id) AS supplier_id,
                    MAX(sales_items.quantity_purchased) AS quantity_purchased,
                    MAX(sales_items.item_cost_price) AS item_cost_price,
                    MAX(sales_items.item_unit_price) AS item_unit_price,
                    MAX(sales_items.discount) AS discount,
                    sales_items.discount_type AS discount_type,
                    sales_items.line AS line,
                    MAX(sales_items.serialnumber) AS serialnumber,
                    MAX(sales_items.item_location) AS item_location,
                    MAX(sales_items.description) AS description,
                    MAX(payments.payment_type) AS payment_type,
                    MAX(payments.sale_payment_amount) AS sale_payment_amount,
                    ' . "
                    $sale_subtotal AS subtotal,
                    $tax AS tax,
                    $sale_total AS total,
                    $sale_cost AS cost,
                    ($sale_subtotal - $sale_cost) AS profit
                    " . '
                FROM ' . $this->db->prefixTable('sales_items') . ' AS sales_items
                INNER JOIN ' . $this->db->prefixTable('sales') . ' AS sales
                    ON sales_items.sale_id = sales.sale_id
                INNER JOIN ' . $this->db->prefixTable('items') . ' AS items
                    ON sales_items.item_id = items.item_id
                LEFT OUTER JOIN ' . $this->db->prefixTable('sales_payments_temp') . ' AS payments
                    ON sales_items.sale_id = payments.sale_id
                LEFT OUTER JOIN ' . $this->db->prefixTable('suppliers') . ' AS supplier
                    ON items.supplier_id = supplier.person_id
                LEFT OUTER JOIN ' . $this->db->prefixTable('people') . ' AS customer_p
                    ON sales.customer_id = customer_p.person_id
                LEFT OUTER JOIN ' . $this->db->prefixTable('customers') . ' AS customer
                    ON sales.customer_id = customer.person_id
                LEFT OUTER JOIN ' . $this->db->prefixTable('people') . ' AS employee
                    ON sales.employee_id = employee.person_id
                LEFT OUTER JOIN ' . $this->db->prefixTable('sales_items_taxes_temp') . ' AS sales_items_taxes
                    ON sales_items.sale_id = sales_items_taxes.sale_id AND sales_items.item_id = sales_items_taxes.item_id AND sales_items.line = sales_items_taxes.line
                WHERE ' . $where . '
                GROUP BY sales.sale_id, items.item_id, sales_items.line, sales_items.discount_type
            )';

        $this->db->query($sql);
    }

    /**
     * Retrieves all sales that are in a suspended state
     */
    public function get_all_suspended(?int $customer_id = null): array
    {
        if ($customer_id == NEW_ENTRY) {
            $query = $this->db->query("SELECT sale_id, case when sale_type = '" . SALE_TYPE_QUOTE . "' THEN quote_number WHEN sale_type = '" . SALE_TYPE_WORK_ORDER . "' THEN work_order_number else sale_id end as doc_id, sale_id as suspended_sale_id, sale_status, sale_time, dinner_table_id, customer_id, employee_id, comment FROM "
                . $this->db->prefixTable('sales') . ' where sale_status = ' . SUSPENDED);
        } else {
            $query = $this->db->query("SELECT sale_id, case when sale_type = '" . SALE_TYPE_QUOTE . "' THEN quote_number WHEN sale_type = '" . SALE_TYPE_WORK_ORDER . "' THEN work_order_number else sale_id end as doc_id, sale_status, sale_time, dinner_table_id, customer_id, employee_id, comment FROM "
                . $this->db->prefixTable('sales') . ' where sale_status = ' . SUSPENDED . ' AND customer_id = ' . $customer_id);
        }

        return $query ? $query->getResultArray() : [];
    }

    /**
     * Gets the dinner table for the selected sale
     */
    public function get_dinner_table(int $saleId)
    {
        if ($saleId == NEW_ENTRY) {
            return null;
        }

        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        return $builder->get()->getRow()->dinner_table_id;
    }

    /**
     * Gets the sale type for the selected sale
     */
    public function get_sale_type(int $saleId)
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        return $builder->get()->getRow()->sale_type;
    }

    /**
     * Gets the sale status for the selected sale
     */
    public function getSaleStatus(int $saleId): ?int
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        $row = $builder->get()->getRow();

        return $row === null ? null : $row->sale_status;
    }

    public function update_sale_status(int $saleId, int $sale_status): void
    {
        $builder = $this->db->table('sales');

        $builder->where('sale_id', $saleId);
        $builder->update(['sale_status' => $sale_status]);
    }

    /**
     * Gets the quote_number for the selected sale
     */
    public function get_quote_number(int $saleId): ?string
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        $row = $builder->get()->getRow();

        if ($row != null) {
            return $row->quote_number;
        }

        return null;
    }

    /**
     * Gets the work order number for the selected sale
     */
    public function get_work_order_number(int $saleId): ?string
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        $row = $builder->get()->getRow();

        if ($row != null) {
            return $row->work_order_number;
        }

        return null;
    }

    /**
     * Gets the quote_number for the selected sale
     */
    public function get_comment(int $saleId): ?string
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);

        $row = $builder->get()->getRow();

        if ($row != null) {
            return $row->comment;
        }

        return null;
    }

    /**
     * Gets total of suspended invoices rows
     */
    public function get_suspended_invoice_count(): int
    {
        $builder = $this->db->table('sales');
        $builder->where('invoice_number IS NOT NULL');
        $builder->where('sale_status', SUSPENDED);

        return $builder->countAllResults();
    }

    /**
     * Removes a selected sale from the sales table.
     * This function should only be called for suspended sales that are being restored to the current cart
     */
    public function delete_suspended_sale(int $saleId): bool
    {
        // Run these queries as a transaction, we want to make sure we do all or nothing
        $this->db->transStart();
        $config = config(OSPOS::class)->settings;

        if ($config['dinner_table_enable']) {
            $dinnerTable = model(Dinner_table::class);
            $dinnerTableId = $this->get_dinner_table($saleId);
            $dinnerTable->release($dinnerTableId);
        }

        $this->update_sale_status($saleId, CANCELED);

        $this->db->transComplete();

        return $this->db->transStatus();
    }

    /**
     * This clears the sales detail for a given sale_id before the detail is re-saved.
     * This allows us to reuse the same sale_id
     */
    public function clear_suspended_sale_detail(int $saleId, bool $isEdit = false): bool
    {
        $this->db->transStart();
        $config = config(OSPOS::class)->settings;

        // The table of a completed sale may already be in use by someone else
        if (!$isEdit && $config['dinner_table_enable']) {
            $dinnerTable = model(Dinner_table::class);
            $dinnerTableId = $this->get_dinner_table($saleId);
            $dinnerTable->release($dinnerTableId);
        }

        if (!$isEdit) {
            $this->db->table('sales_payments')->delete(['sale_id' => $saleId]);
        }

        $builder = $this->db->table('sales_items_taxes');
        $builder->delete(['sale_id' => $saleId]);

        $builder = $this->db->table('sales_items');
        $builder->delete(['sale_id' => $saleId]);

        $builder = $this->db->table('sales_taxes');
        $builder->delete(['sale_id' => $saleId]);

        $this->db->transComplete();

        return $this->db->transStatus();
    }

    /**
     * Gets suspended sale info
     */
    public function get_suspended_sale_info(int $saleId): ResultInterface
    {
        $builder = $this->db->table('sales');
        $builder->where('sale_id', $saleId);
        $builder->join('people', 'people.person_id = sales.customer_id', 'LEFT');
        $builder->where('sale_status', SUSPENDED);

        return $builder->get();
    }

    private function save_customer_rewards(int $customer_id, int $saleId, float $total_amount, float $total_amount_used): void
    {
        $config = config(OSPOS::class)->settings;

        if (!empty($customer_id) && $config['customer_reward_enable']) {
            $customer = model(Customer::class);
            $customerRewards = model(Customer_rewards::class);
            $rewards = model(Rewards::class);

            $packageId = $customer->getInfo($customer_id)->package_id;

            if (! empty($packageId)) {
                $pointsPercent     = $customerRewards->get_points_percent($packageId);
                $pointsPercent     = ($pointsPercent === null ? 0 : $pointsPercent);
                $totalAmountEarned = ($total_amount * $pointsPercent / 100);

                $customer->adjustRewardPoints($customer_id, $totalAmountEarned);

                $rewardsData = ['sale_id' => $saleId, 'earned' => $totalAmountEarned, 'used' => $total_amount_used];

                $rewards->save_value($rewardsData);
            }
        }
    }

    /**
     * Creates a temporary table to store the sales_payments data
     */
    private function create_temp_table_sales_payments_data(string $where): void
    {
        $builder = $this->db->table('sales_payments AS payments');
        $builder->select([
            'payments.sale_id',
            'SUM(CASE WHEN `payments`.`cash_adjustment` = 0 THEN `payments`.`payment_amount` ELSE 0 END) AS sale_payment_amount',
            'SUM(CASE WHEN `payments`.`cash_adjustment` = 1 THEN `payments`.`payment_amount` ELSE 0 END) AS sale_cash_adjustment',
            'SUM(`payments`.`cash_refund`) AS sale_cash_refund',
            'GROUP_CONCAT(CONCAT(`payments`.`payment_type`, " ", (`payments`.`payment_amount` - `payments`.`cash_refund`)) SEPARATOR ", ") AS payment_type',
            'GROUP_CONCAT(NULLIF(`payments`.`reference_code`, "") SEPARATOR ", ") AS reference_code',
        ]);
        $builder->join('sales', 'sales.sale_id = payments.sale_id', 'inner');
        $builder->where($where);
        $builder->groupBy('payments.sale_id');

        $subQuery = $builder->getCompiledSelect();
        log_message('error', $subQuery);

        $this->db->query('CREATE TEMPORARY TABLE IF NOT EXISTS '
            . $this->db->prefixTable('sales_search_payments_temp')
            . ' (PRIMARY KEY(`sale_id`), INDEX(`sale_id`)) AS (' . $subQuery . ')');
    }

    /**
     * Temporary table to store the sales_items_taxes data
     */
    private function create_temp_table_sales_items_taxes_data(string $where): void
    {

        $builder = $this->db->table('sales_items_taxes AS sales_items_taxes');
        $builder->select([
            'sales_items_taxes.sale_id AS sale_id',
            'sales_items_taxes.item_id AS item_id',
            'sales_items_taxes.line AS line',
            'SUM(sales_items_taxes.item_tax_amount) AS tax',
            'SUM(CASE WHEN sales_items_taxes.tax_type = 0 THEN sales_items_taxes.item_tax_amount ELSE 0 END) AS internal_tax',
            'SUM(CASE WHEN sales_items_taxes.tax_type = 1 THEN sales_items_taxes.item_tax_amount ELSE 0 END) AS sales_tax',
        ]);
        $builder->join('sales', 'sales.sale_id = sales_items_taxes.sale_id', 'inner');
        $builder->join('sales_items', 'sales_items.sale_id = sales_items_taxes.sale_id AND sales_items.line = sales_items_taxes.line', 'inner');
        $builder->where($where);
        $builder->groupBy(['sale_id', 'item_id', 'line']);
        $subQuery = $builder->getCompiledSelect();

        $this->db->query('CREATE TEMPORARY TABLE IF NOT EXISTS '
            . $this->db->prefixTable('sales_items_taxes_temp')
            . ' (INDEX(sale_id), INDEX(item_id)) ENGINE=MEMORY AS (' . $subQuery . ')');
    }

    /**
     * @param string $search
     */
    private function add_filters_to_query(?string $search, array $filters, BaseBuilder $builder): void
    {
        if (!empty($search)) {
            if ($filters['is_valid_receipt']) {
                $pieces = explode(' ', $search);
                $builder->where('sales.sale_id', $pieces[1]);
            } else {
                $builder->groupStart();
                // Customer last name
                $builder->like('customer_p.last_name', $search);
                // Customer first name
                $builder->orLike('customer_p.first_name', $search);
                // Customer first and last name
                $builder->orLike('CONCAT(customer_p.first_name, " ", customer_p.last_name)', $search);
                // Customer company name
                $builder->orLike('customer.company_name', $search);
                if (ctype_digit($search)) {
                    $builder->orWhere('sales.sale_id', $search);    // Sale ID
                }
                $builder->groupEnd();
            }
        }

        if ($filters['location_id'] != 'all') {
            $builder->where('sales_items.item_location', $filters['location_id']);
        }

        if ($filters['selected_customer'] != false) {
            $sale_lib = new Sale_lib();
            $builder->where('sales.customer_id', $sale_lib->get_customer());
        }


        if ($filters['only_invoices']) {
            $builder->where('sales.invoice_number IS NOT NULL');
        }

        if ($filters['only_cash']) {
            $builder->groupStart();
            $builder->like('payments.payment_type', lang('Sales.cash'));
            $builder->orWhere('payments.payment_type IS NULL');
            $builder->groupEnd();
        }

        if ($filters['only_creditcard']) {
            $builder->like('payments.payment_type', lang('Sales.credit'));
        }

        if ($filters['only_debit']) {
            $builder->like('payments.payment_type', lang('Sales.debit'));
        }

        if ($filters['only_due']) {
            $builder->like('payments.payment_type', lang('Sales.due'));
        }

        if ($filters['only_check']) {
            $builder->like('payments.payment_type', lang('Sales.check'));
        }

        if ($filters['only_bank_transfer']) {
            $builder->like('payments.payment_type', lang('Sales.bank_transfer'));
        }

        if ($filters['only_wallet']) {
            $builder->like('payments.payment_type', lang('Sales.wallet'));
        }
    }

    public function getCustomerSales(int $customerId, bool $dueOnly = false): array
    {
        if ($customerId <= 0) {
            return [];
        }

        $dbPrefix   = $this->db->getPrefix();
        $itemsTable = $dbPrefix . 'sales_items';
        $payTable   = $dbPrefix . 'sales_payments';
        $cashType   = $this->db->escape(lang('Sales.cash'));
        $discType   = $this->db->escape(PAYMENT_TYPE_ORDER_DISCOUNT);
        $dueType    = $this->db->escape(lang('Sales.due'));
        $saleTotal  = self::lineTotalSql("`{$itemsTable}`.", totals_decimals());

        $rows = $this->db->table('sales')
            ->select('sales.sale_id, sales.sale_time')
            ->select('(SELECT ROUND(IFNULL(SUM(' . $saleTotal . '), 0), 2) FROM `' . $itemsTable . '` WHERE `' . $itemsTable . '`.`sale_id` = `' . $dbPrefix . 'sales`.`sale_id`) AS sale_total', false)
            ->select('(SELECT ROUND(IFNULL(SUM(`' . $payTable . '`.`payment_amount` - `' . $payTable . '`.`cash_refund`), 0), 2) FROM `' . $payTable . '` WHERE `' . $payTable . '`.`sale_id` = `' . $dbPrefix . 'sales`.`sale_id` AND `' . $payTable . '`.`payment_type` IN (' . $cashType . ', ' . $discType . ')) AS payment_total', false)
            ->select('(SELECT ROUND(IFNULL(SUM(`' . $payTable . '`.`payment_amount`), 0), 2) FROM `' . $payTable . '` WHERE `' . $payTable . '`.`sale_id` = `' . $dbPrefix . 'sales`.`sale_id` AND `' . $payTable . '`.`payment_type` = ' . $dueType . ') AS balance', false)
            ->where('sales.customer_id', $customerId)
            ->where('sales.sale_type <>', SALE_TYPE_RETURN)
            ->where('sales.sale_status', COMPLETED)
            ->orderBy('sales.sale_time', 'ASC')
            ->get()
            ->getResultArray();

        if (!$dueOnly) {
            return $rows;
        }

        return array_values(array_filter($rows, static fn (array $sale): bool => (float) $sale['balance'] > 0.0));
    }

    public function getPaymentsByCustomer(int $customerId): array
    {
        if ($customerId <= 0) {
            return [];
        }

        return $this->db->table('sales_payments')
            ->select('sales_payments.payment_id, sales_payments.sale_id, sales_payments.payment_time, sales_payments.reference_code, sales_payments.payment_amount, sales_payments.cash_refund')
            ->join('sales', 'sales.sale_id = sales_payments.sale_id')
            ->where('sales.customer_id', $customerId)
            ->groupStart()
            ->where('sales_payments.payment_type', lang('Sales.cash'))
            ->orWhere('sales_payments.payment_type', PAYMENT_TYPE_ORDER_DISCOUNT)
            ->groupEnd()
            ->orderBy('sales_payments.payment_time', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function addCashPayment(int $saleId, string $cashAmount, string $reference, string $paymentTime, int $employeeId): false|int
    {
        return $this->addDuePayment($saleId, lang('Sales.cash'), $cashAmount, $reference, $paymentTime, $employeeId);
    }

    /**
     * Spreads a cash payment over the customer's unpaid sales, oldest first.
     *
     * @return array<int, string>|false The amount added to each sale, or false when the customer does not owe that much
     */
    public function addCashPaymentToUnpaidSales(int $customerId, string $amount, string $reference, string $paymentTime, int $employeeId): array|false
    {
        if (bccomp($amount, '0', 2) <= 0 || !$this->db->transBegin()) {
            return false;
        }

        // Lock before the first plain read, or a second payment made at the same time would still see the old debt
        $this->db->query(
            'SELECT sale_id FROM ' . $this->db->prefixTable('sales') . ' WHERE customer_id = ? ORDER BY sale_id FOR UPDATE',
            [$customerId]
        );
        $added = [];

        foreach ($this->getCustomerSales($customerId, true) as $sale) {
            $part = bccomp($amount, $sale['balance'], 2) > 0 ? $sale['balance'] : $amount;

            if (bccomp($amount, '0', 2) <= 0 || $this->addCashPayment((int) $sale['sale_id'], $part, $reference, $paymentTime, $employeeId) === false) {
                break;
            }

            $added[(int) $sale['sale_id']] = $part;
            $amount = bcsub($amount, $part, 2);
        }

        return $this->finishTransaction(bccomp($amount, '0', 2) === 0) ? $added : false;
    }

    /**
     * Records a payment on a completed sale and lowers what is still due by the same amount.
     *
     * @return false|int The new payment id, or false when the sale does not owe that much
     */
    public function addDuePayment(int $saleId, string $paymentType, string $amount, string $reference, string $paymentTime, int $employeeId): false|int
    {
        if (bccomp($amount, '0', 2) <= 0 || !$this->db->transBegin()) {
            return false;
        }

        $paymentId = false;

        if ($this->lockSale($saleId, COMPLETED) && bccomp($amount, $this->getDueTotal($saleId), 2) <= 0) {
            $isSaved = $this->lowerDuePayments($saleId, $amount) && $this->db->table('sales_payments')->insert([
                'sale_id'         => $saleId,
                'payment_type'    => $paymentType,
                'payment_amount'  => $amount,
                'cash_refund'     => 0,
                'cash_adjustment' => CASH_ADJUSTMENT_FALSE,
                'employee_id'     => $employeeId,
                'payment_time'    => $paymentTime,
                'reference_code'  => $reference,
            ]);
            $paymentId = $isSaved ? (int) $this->db->insertID() : false;
        }

        return $this->finishTransaction($paymentId !== false) ? $paymentId : false;
    }

    /**
     * Removes a payment from a completed sale and adds its amount back to what is due.
     */
    public function removeDuePayment(int $saleId, int $paymentId, int $employeeId): bool
    {
        if (!$this->db->transBegin()) {
            return false;
        }

        $isRemoved = false;

        if ($this->lockSale($saleId, COMPLETED)) {
            $payments = array_column($this->getSalePayments($saleId)->getResultArray(), null, 'payment_id');
            $payment = $payments[$paymentId] ?? null;

            $isRemoved = $payment !== null
                && $this->isRemovablePayment($payment)
                && $this->db->table('sales_payments')->where('payment_id', $paymentId)->delete()
                && $this->raiseDuePayment($saleId, bcsub((string) $payment['payment_amount'], (string) $payment['cash_refund'], 2), $employeeId);
        }

        return $this->finishTransaction($isRemoved);
    }

    /**
     * Gift card and reward payments also move card values and points, so they are removed by editing the sale.
     */
    public function isRemovablePayment(array $payment): bool
    {
        $type = explode(':', (string) $payment['payment_type'], 2)[0];

        return !in_array($type, [lang('Sales.due'), lang('Sales.giftcard'), lang('Sales.rewards')], true)
            && (int) $payment['cash_adjustment'] === CASH_ADJUSTMENT_FALSE
            && bccomp((string) $payment['payment_amount'], (string) $payment['cash_refund'], 2) > 0;
    }

    /**
     * What is still due on a sale, from its Due payments.
     */
    public function getDueTotal(int $saleId): string
    {
        $row = $this->db->table('sales_payments')
            ->selectSum('payment_amount', 'due')
            ->where(['sale_id' => $saleId, 'payment_type' => lang('Sales.due')])
            ->get()->getRow();

        return number_format((float) ($row?->due ?? 0), 2, '.', '');
    }

    private function lowerDuePayments(int $saleId, string $amount): bool
    {
        foreach ($this->getDuePayments($saleId) as $due) {
            if (bccomp($amount, '0', 2) <= 0) {
                break;
            }

            $remaining = bcsub((string) $due['payment_amount'], $amount, 2);
            $builder = $this->db->table('sales_payments')->where('payment_id', $due['payment_id']);
            $isPartlyPaid = bccomp($remaining, '0', 2) > 0;

            if (!($isPartlyPaid ? $builder->update(['payment_amount' => $remaining]) : $builder->delete())) {
                return false;
            }

            $amount = $isPartlyPaid ? '0' : ltrim($remaining, '-');
        }

        return true;
    }

    private function raiseDuePayment(int $saleId, string $amount, int $employeeId): bool
    {
        $due = $this->getDuePayments($saleId)[0] ?? null;

        if ($due !== null) {
            return $this->db->table('sales_payments')->where('payment_id', $due['payment_id'])
                ->update(['payment_amount' => bcadd((string) $due['payment_amount'], $amount, 2)]);
        }

        return $this->db->table('sales_payments')->insert([
            'sale_id'         => $saleId,
            'payment_type'    => lang('Sales.due'),
            'payment_amount'  => $amount,
            'cash_refund'     => 0,
            'cash_adjustment' => CASH_ADJUSTMENT_FALSE,
            'employee_id'     => $employeeId,
            'payment_time'    => $this->getHeader($saleId)->sale_time,
            'reference_code'  => '',
        ]);
    }

    private function getDuePayments(int $saleId): array
    {
        return $this->db->table('sales_payments')
            ->where(['sale_id' => $saleId, 'payment_type' => lang('Sales.due')])
            ->orderBy('payment_id')
            ->get()->getResultArray();
    }

    /**
     * Ends a manual transaction. Returns true only when it was committed.
     */
    private function finishTransaction(bool $isSuccessful): bool
    {
        if ($isSuccessful && $this->db->transStatus() && $this->db->transCommit()) {
            return true;
        }

        $this->db->transRollback();

        return false;
    }

    public function getCompletedSalesTotalForCustomer(int $customerId, ?string $asOf = null, ?int $excludedSaleId = null): string
    {
        return $this->sumColumn($this->getCompletedSaleTotalsForCustomer($customerId, $asOf, $excludedSaleId), 'total');
    }

    public function getAppliedPaymentsTotalForCustomer(int $customerId, ?string $asOf = null, ?int $excludedSaleId = null): string
    {
        return $this->sumColumn($this->getAppliedPaymentsForCustomer($customerId, $asOf, $excludedSaleId), 'amount');
    }

    /**
     * Completed sales of a customer up to and including $asOf, each with the total the customer had to pay.
     */
    public function getCompletedSaleTotalsForCustomer(int $customerId, ?string $asOf = null, ?int $excludedSaleId = null): array
    {
        return $this->completedSaleTotals([$customerId], $asOf, $excludedSaleId);
    }

    /**
     * Completed sales and the payments on them, added up per customer.
     *
     * @return array<int, array{sales: string, paid: string}>
     */
    public function getAccountTotalsByCustomer(array $customerIds): array
    {
        $totals = array_fill_keys(array_map('intval', $customerIds), ['sales' => '0.00', 'paid' => '0.00']);

        foreach ($this->completedSaleTotals(array_keys($totals)) as $row) {
            $totals[(int) $row['customer_id']]['sales'] = bcadd($totals[(int) $row['customer_id']]['sales'], $row['total'], 2);
        }

        foreach ($this->appliedPayments(array_keys($totals)) as $row) {
            $totals[(int) $row['customer_id']]['paid'] = bcadd($totals[(int) $row['customer_id']]['paid'], $row['amount'], 2);
        }

        return $totals;
    }

    private function completedSaleTotals(array $customerIds, ?string $asOf = null, ?int $excludedSaleId = null): array
    {
        $customerIds = array_filter($customerIds, static fn (int $id): bool => $id > 0);

        if ($customerIds === []) {
            return [];
        }

        $decimals    = totals_decimals();
        $saleId      = $this->db->prefixTable('sales') . '.sale_id';
        $lineTotals  = $this->db->table('sales_items')
            ->select('sale_id, SUM(' . self::lineTotalSql('', $decimals) . ') AS amount', false)
            ->groupBy('sale_id');
        $taxTotals   = $this->db->table('sales_items_taxes')
            ->select('sale_id, SUM(item_tax_amount) AS amount', false)
            ->where('tax_type', Tax_lib::TAX_TYPE_EXCLUDED)
            ->groupBy('sale_id');
        $adjustments = $this->db->table('sales_payments')
            ->select('sale_id, SUM(payment_amount) AS amount', false)
            ->where('cash_adjustment', CASH_ADJUSTMENT_TRUE)
            ->groupBy('sale_id');
        $total       = 'IFNULL(line_totals.amount, 0) + IFNULL(adjustments.amount, 0)';
        $joins       = ['line_totals' => $lineTotals, 'adjustments' => $adjustments];

        if ((int) config(OSPOS::class)->settings['tax_included'] !== 1) {
            $joins['tax_totals'] = $taxTotals;
            $total .= ' + IFNULL(tax_totals.amount, 0)';
        }

        $customerSales = $this->db->table('sales')->select('sale_id')->whereIn('customer_id', $customerIds)->getCompiledSelect();
        $joins         = array_map(static fn (BaseBuilder $query): string => $query->where("sale_id IN ({$customerSales})", null, false)->getCompiledSelect(), $joins);
        $builder       = $this->db->table('sales')
            ->select('sales.sale_id, sales.customer_id, sales.sale_time, sales.sale_type, sales.invoice_number, sales.comment')
            ->select("ROUND({$total}, {$decimals}) AS total", false)
            ->whereIn('sales.customer_id', $customerIds)
            ->where('sales.sale_status', COMPLETED)
            ->orderBy('sales.sale_time')
            ->orderBy('sales.sale_id');

        foreach ($joins as $alias => $query) {
            $builder->join("({$query}) AS {$alias}", "{$alias}.sale_id = {$saleId}", 'left', false);
        }

        if ($asOf !== null && $asOf !== '') {
            $builder->where('sales.sale_time <=', $asOf);
        }

        if ($excludedSaleId !== null) {
            $builder->where('sales.sale_id !=', $excludedSaleId);
        }

        return array_map(
            static fn (array $row): array => ['total' => number_format((float) $row['total'], 2, '.', '')] + $row,
            $builder->get()->getResultArray()
        );
    }

    /**
     * Payments of a customer's completed sales up to and including $asOf, by their own time, so an advance counts before its sale does.
     */
    public function getAppliedPaymentsForCustomer(int $customerId, ?string $asOf = null, ?int $excludedSaleId = null): array
    {
        return $this->appliedPayments([$customerId], $asOf, $excludedSaleId);
    }

    private function appliedPayments(array $customerIds, ?string $asOf = null, ?int $excludedSaleId = null): array
    {
        $customerIds = array_filter($customerIds, static fn (int $id): bool => $id > 0);

        if ($customerIds === []) {
            return [];
        }

        $builder = $this->db->table('sales_payments')
            ->select('sales_payments.payment_id, sales_payments.sale_id, sales.customer_id, sales_payments.payment_type, sales_payments.payment_time, sales_payments.reference_code, sales.invoice_number')
            ->select($this->db->prefixTable('sales_payments') . '.payment_amount - ' . $this->db->prefixTable('sales_payments') . '.cash_refund AS amount', false)
            ->join('sales', 'sales.sale_id = sales_payments.sale_id')
            ->whereIn('sales.customer_id', $customerIds)
            ->where('sales.sale_status', COMPLETED)
            ->where('sales_payments.cash_adjustment', CASH_ADJUSTMENT_FALSE)
            ->where('sales_payments.payment_type !=', lang('Sales.due'))
            ->orderBy('sales_payments.payment_time')
            ->orderBy('sales_payments.payment_id');

        if ($asOf !== null && $asOf !== '') {
            $builder->where('sales_payments.payment_time <=', $asOf);
        }

        if ($excludedSaleId !== null) {
            $builder->where('sales_payments.sale_id !=', $excludedSaleId);
        }

        return array_map(
            static fn (array $row): array => ['amount' => number_format((float) $row['amount'], 2, '.', '')] + $row,
            $builder->get()->getResultArray()
        );
    }

    /**
     * Item lines for a statement, by sale.
     *
     * @return array<int, list<array>>
     */
    public function getItemLines(array $saleIds): array
    {
        if ($saleIds === []) {
            return [];
        }

        $rows = $this->db->table('sales_items AS sales_items')
            ->select('sales_items.sale_id, items.category, sales_items.quantity_purchased AS quantity, sales_items.item_unit_price AS price, sales_items.discount, sales_items.discount_type')
            ->select(model(Item::class)->get_item_name('name') . ', ' . self::lineTotalSql('sales_items.', totals_decimals()) . ' AS total', false)
            ->join('items AS items', 'items.item_id = sales_items.item_id')
            ->whereIn('sales_items.sale_id', array_map('intval', $saleIds))
            ->orderBy('sales_items.sale_id')
            ->orderBy('sales_items.line')
            ->get()
            ->getResultArray();
        $lines = [];

        foreach ($rows as $row) {
            $lines[(int) $row['sale_id']][] = $row;
        }

        return $lines;
    }

    private function sumColumn(array $rows, string $column): string
    {
        return array_reduce($rows, static fn (string $sum, array $row): string => bcadd($sum, $row[$column], 2), '0.00');
    }
}
