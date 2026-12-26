<?php

namespace App\Controllers;

use App\Models\Receiving;
use App\Models\Supplier;
use App\Models\Supplier_payment;
use CodeIgniter\HTTP\ResponseInterface;
use Config\OSPOS;

class Suppliers extends Persons
{
    private Supplier $supplier;
    private Supplier_payment $supplierPayment;
    private Receiving $receiving;
    private array $config;

    public function __construct()
    {
        parent::__construct('suppliers');

        $this->supplier        = model(Supplier::class);
        $this->supplierPayment = model(Supplier_payment::class);
        $this->receiving       = model(Receiving::class);
        $this->config          = config(OSPOS::class)->settings;
    }

    public function getIndex(): string
    {
        $data['table_headers'] = get_suppliers_manage_table_headers();

        return view('people/manage', $data);
    }

    /**
     * Gets one row for a supplier manage table. This is called using AJAX to update one row.
     */
    public function getRow($row_id): ResponseInterface
    {
        $supplier = $this->supplier->getInfo($row_id);
        $this->attachSupplierBalances([$supplier]);
        $data_row = get_supplier_data_row($supplier);
        $data_row['category'] = $this->supplier->get_category_name($data_row['category']);

        return $this->response->setJSON($data_row);
    }

    /**
     * Returns Supplier table data rows. This will be called with AJAX.
     **/
    public function getSearch(): ResponseInterface
    {
        $search = $this->request->getGet('search');
        $limit = $this->request->getGet('limit', FILTER_SANITIZE_NUMBER_INT);
        $offset = $this->request->getGet('offset', FILTER_SANITIZE_NUMBER_INT);
        $sort = $this->sanitizeSortColumn(supplier_headers(), $this->request->getGet('sort', FILTER_SANITIZE_FULL_SPECIAL_CHARS), 'people.person_id');
        $order = $this->request->getGet('order', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        $total_rows = $this->supplier->get_found_rows($search);

        if (in_array($sort, ['total_purchases', 'total_payments', 'total_due'], true)) {
            $supplierRows = $this->supplier->search($search, 0, 0, 'people.person_id', 'asc')->getResult();
            $this->attachSupplierBalances($supplierRows);
            $supplierRows = $this->pageSortedByAmount($supplierRows, $sort, $order, (int) $limit, (int) $offset);
        } else {
            $supplierRows = $this->supplier->search($search, $limit, $offset, $sort, $order)->getResult();
            $this->attachSupplierBalances($supplierRows);
        }

        $data_rows = [];

        foreach ($supplierRows as $supplier) {
            $row = get_supplier_data_row($supplier);
            $row['category'] = $this->supplier->get_category_name($row['category']);
            $data_rows[] = $row;
        }

        return $this->response->setJSON(['total' => $total_rows, 'rows' => $data_rows]);
    }

    /**
     * Gives search suggestions based on what is being searched for
     **/
    public function getSuggest(): ResponseInterface
    {
        $search = $this->request->getGet('term');
        $suggestions = $this->supplier->get_search_suggestions((string) $search, unique: true);

        return $this->response->setJSON($suggestions);
    }

    public function suggest_search(): ResponseInterface
    {
        $search = $this->request->getPost('term');
        $suggestions = $this->supplier->get_search_suggestions($search, false);

        return $this->response->setJSON($suggestions);
    }

    /**
     * Loads the supplier edit form
     */
    public function getView(int $supplier_id = NEW_ENTRY): string
    {
        $info = $this->supplier->getInfo($supplier_id);
        foreach (get_object_vars($info) as $property => $value) {
            $info->{$property} = $value;
        }
        $data['person_info']     = $info;

        if ($supplier_id === NEW_ENTRY) {
            $info->gender = '1';
        }

        $category                = (int) ($info->category ?? GOODS_SUPPLIER);
        $data['categories']      = $this->supplier->get_categories() + [$category => $this->supplier->get_category_name($category)];
        $data['payment_headers'] = [
            'payment_time'    => lang('Suppliers.payment_time'),
            'receiving_id'    => lang('Suppliers.receiving_id'),
            'amount_tendered' => lang('Suppliers.amount'),
            'reference'       => lang('Suppliers.reference'),
            'comments'        => lang('Common.comments'),
        ];
        $data['payments']         = (int) $supplier_id > 0 ? $this->formatSupplierPayments((int) $supplier_id) : [];
        $data['purchase_headers'] = [
            'receiving_time' => lang('Receivings.date'),
            'quantity'       => lang('Receivings.quantity'),
            'total_amount'   => lang('Receivings.total'),
            'balance'        => lang('Common.balance'),
        ];
        $data['purchases']           = (int) $supplier_id > 0 ? $this->formatSupplierPurchases((int) $supplier_id) : [];
        $data['outstanding_balance'] = (int) $supplier_id > 0
            ? to_currency($this->supplier->getOutstandingBalance((int) $supplier_id))
            : to_currency('0.00');

        return view("suppliers/form", $data);
    }

    public function getAddPayment(int $supplierId = NEW_ENTRY): string
    {
        $data['person_info'] = $this->supplier->getInfo($supplierId);

        return view('suppliers/add_payment', $data);
    }

    public function postAddPayment(int $supplierId = NEW_ENTRY): ResponseInterface
    {
        $employeeId = (int) $this->employee->get_logged_in_employee_info()->person_id;
        if (!$this->employee->has_module_grant('suppliers', $employeeId)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('Suppliers.error_adding_payment')]);
        }

        $info = $this->supplier->getInfo($supplierId);
        $companyName = esc((string) ($info->company_name ?? ''));
        $amount = parse_decimals((string) $this->request->getPost('amount_tendered'));
        $paymentDate = date_create_from_format(
            $this->config['dateformat'] . ' ' . $this->config['timeformat'],
            (string) $this->request->getPost('payment_date', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
        );

        $reference = (string) $this->request->getPost('reference', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        if (!$this->supplier->exists($supplierId) || mb_strlen($reference) > 32 || $amount === false || (float) $amount <= 0.0 || $paymentDate === false) {
            return $this->response->setJSON([
                'success' => false,
                'message' => lang('Suppliers.error_adding_payment') . ' ' . $companyName,
                'id'      => $supplierId,
            ]);
        }

        $paymentId = $this->supplierPayment->insertPayment([
            'supplier_id'     => $supplierId,
            'receiving_id'    => 0,
            'amount_tendered' => number_format((float) $amount, 2, '.', ''),
            'payment_date'    => $paymentDate->format('Y-m-d H:i:s'),
            'reference'       => $reference,
            'comments'        => $this->request->getPost('comments', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
        ]);

        if ($paymentId === false) {
            return $this->response->setJSON([
                'success' => false,
                'message' => lang('Suppliers.error_adding_payment') . ' ' . $companyName,
                'id'      => $supplierId,
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'message' => lang('Suppliers.successful_adding_payment') . ' ' . $companyName,
            'id'      => $supplierId,
        ]);
    }

    public function postDeletePayment(int $paymentId = 0): ResponseInterface
    {
        $employeeId = (int) $this->employee->get_logged_in_employee_info()->person_id;
        if (!$this->employee->has_module_grant('suppliers', $employeeId)) {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('Suppliers.error_deleting_payment')]);
        }

        $payment = $this->supplierPayment->getPayment($paymentId);
        if ($payment === null || !$this->supplierPayment->deletePayment($paymentId)) {
            return $this->response->setJSON([
                'success'  => false,
                'message'  => lang('Suppliers.error_deleting_payment'),
                'payments' => [],
            ]);
        }

        return $this->response->setJSON([
            'success'  => true,
            'message'  => lang('Suppliers.successful_deleting_payment'),
            'payments' => $this->formatSupplierPayments((int) $payment['supplier_id']),
        ]);
    }

    private function formatSupplierPayments(int $supplierId): array
    {
        $payments = [];
        $paymentsTotal = 0.0;

        foreach ($this->supplierPayment->getBySupplier($supplierId) as $payment) {
            $payments[] = [
                'id'              => $payment['supplier_payment_id'],
                'payment_time'    => to_datetime(strtotime($payment['payment_date'])),
                'receiving_id'    => $payment['receiving_id'],
                'amount_tendered' => to_currency($payment['amount_tendered']),
                'reference'       => $payment['reference'],
                'comments'        => $payment['comments'],
            ];
            $paymentsTotal += (float) $payment['amount_tendered'];
        }

        $payments[] = [
            'id'              => '',
            'payment_time'    => lang('Common.total'),
            'receiving_id'    => '',
            'amount_tendered' => to_currency($paymentsTotal),
            'reference'       => '',
            'comments'        => '',
        ];

        return $payments;
    }

    private function formatSupplierPurchases(int $supplierId): array
    {
        $purchases = [];

        foreach ($this->receiving->getPurchasesBySupplier($supplierId) as $purchase) {
            $totalAmount = number_format((float) ($purchase['total_amount'] ?? 0), 2, '.', '');
            $paidAmount  = $this->supplierPayment->sumByReceiving((int) $purchase['receiving_id']);
            $purchases[] = [
                'receiving_time' => to_datetime(strtotime((string) $purchase['receiving_time'])),
                'quantity'       => to_quantity_decimals((string) ($purchase['quantity'] ?? '0')),
                'total_amount'   => to_currency($totalAmount),
                'balance'        => to_currency(bcsub($totalAmount, $paidAmount, 2)),
            ];
        }

        return $purchases;
    }

    private function attachSupplierBalances(array $suppliers): void
    {
        $supplierIds = [];

        foreach ($suppliers as $supplier) {
            $supplierIds[] = (int) ($supplier->person_id ?? 0);
        }

        $purchaseTotals = $this->receiving->getPurchaseTotalsBySuppliers($supplierIds);
        $paymentTotals  = $this->supplierPayment->sumBySuppliers($supplierIds);

        foreach ($suppliers as $supplier) {
            $supplierId                = (int) ($supplier->person_id ?? 0);
            $opening                   = number_format((float) ($supplier->init_balance ?? 0), 2, '.', '');
            $purchases                 = $purchaseTotals[$supplierId] ?? '0.00';
            $payments                  = $paymentTotals[$supplierId] ?? '0.00';
            $supplier->total_purchases = bcadd($opening, $purchases, 2);
            $supplier->total_payments  = $payments;
            $supplier->total_due       = bcsub($supplier->total_purchases, $payments, 2);
        }
    }

    /**
     * Inserts/updates a supplier
     */
    public function postSave(int $supplier_id = NEW_ENTRY): ResponseInterface
    {
        $initBalance = $this->parsedInitBalance();

        if ($initBalance === null) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Common.init_balance_number'), 'id' => $supplier_id]);
        }

        $first_name = $this->request->getPost('first_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $last_name = $this->request->getPost('last_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $email = strtolower($this->request->getPost('email', FILTER_SANITIZE_EMAIL));

        // Format first and last name properly
        $first_name = $this->nameize($first_name);
        $last_name = $this->nameize($last_name);

        $person_data = [
            'first_name'   => $first_name,
            'last_name'    => $last_name,
            'gender'       => $this->request->getPost('gender'),
            'email'        => $email,
            'phone_number' => $this->request->getPost('phone_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'address_1'    => $this->request->getPost('address_1', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'address_2'    => $this->request->getPost('address_2', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'city'         => $this->request->getPost('city', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'state'        => $this->request->getPost('state', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'zip'          => $this->request->getPost('zip', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'country'      => $this->request->getPost('country', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'comments'     => $this->request->getPost('comments', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
        ];

        $supplier_data = [
            'company_name'   => $this->request->getPost('company_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'agency_name'    => $this->request->getPost('agency_name', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'category'       => $this->request->getPost('category', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'account_number' => $this->request->getPost('account_number') == '' ? null : $this->request->getPost('account_number', FILTER_SANITIZE_FULL_SPECIAL_CHARS),
            'tax_id'         => $this->request->getPost('tax_id', FILTER_SANITIZE_NUMBER_INT),
            'init_balance'   => $initBalance,
        ];

        if ($this->supplier->save_supplier($person_data, $supplier_data, $supplier_id)) {
            // New supplier
            if ($supplier_id == NEW_ENTRY) {
                return $this->response->setJSON([
                    'success' => true,
                    'message' => lang('Suppliers.successful_adding') . ' ' . $supplier_data['company_name'],
                    'id'      => $supplier_data['person_id'],
                ]);
            } else { // Existing supplier

                return $this->response->setJSON([
                    'success' => true,
                    'message' => lang('Suppliers.successful_updating') . ' ' . $supplier_data['company_name'],
                    'id'      => $supplier_id,
                ]);
            }
        } else { // Failure
            return $this->response->setJSON([
                'success' => false,
                'message' => lang('Suppliers.error_adding_updating') . ' ' .     $supplier_data['company_name'],
                'id'      => NEW_ENTRY,
            ]);
        }
    }

    /**
     * This deletes suppliers from the suppliers table
     */
    public function postDelete(): ResponseInterface
    {
        $suppliers_to_delete = $this->request->getPost('ids', FILTER_SANITIZE_NUMBER_INT);

        if ($this->supplier->delete_list($suppliers_to_delete)) {
            return $this->response->setJSON([
                'success' => true,
                'message' => lang('Suppliers.successful_deleted') . ' ' . count($suppliers_to_delete) . ' ' . lang('Suppliers.one_or_multiple'),
            ]);
        } else {
            return $this->response->setJSON(['success' => false, 'message' => lang('Suppliers.cannot_be_deleted')]);
        }
    }
}
