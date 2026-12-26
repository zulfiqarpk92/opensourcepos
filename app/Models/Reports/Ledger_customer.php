<?php

namespace App\Models\Reports;

use App\Libraries\Ledger_lib;
use App\Models\Customer;
use App\Models\Sale;

/**
 * Account of one customer. Inputs: customer_id, start_date and end_date (Y-m-d, both days included).
 */
class Ledger_customer extends Report
{
    public function getDataColumns(): array
    {
        return [];
    }

    /**
     * The result of Ledger_lib::build(), with the item lines of each sale.
     */
    public function getData(array $inputs): array
    {
        $sale        = model(Sale::class);
        $customerId  = (int) $inputs['customer_id'];
        $asOf        = $inputs['end_date'] . ' 23:59:59';
        $initBalance = number_format((float) model(Customer::class)->getInfo($customerId)->init_balance, 2, '.', '');

        $documents = array_map(static fn (array $row): array => [
            'id'      => (int) $row['sale_id'],
            'time'    => $row['sale_time'],
            'amount'  => $row['total'],
            'voucher' => $row['invoice_number'] ?: 'POS ' . $row['sale_id'],
            'comment' => $row['comment'],
        ], $sale->getCompletedSaleTotalsForCustomer($customerId, $asOf));

        $payments = array_map(static fn (array $row): array => [
            'id'      => (int) $row['payment_id'],
            'time'    => $row['payment_time'],
            'amount'  => $row['amount'],
            'voucher' => 'PAY-' . $row['payment_id'],
            'comment' => trim($row['payment_type'] . ' ' . $row['reference_code']),
            'against' => $row['invoice_number'] ?: 'POS ' . $row['sale_id'],
        ], $sale->getAppliedPaymentsForCustomer($customerId, $asOf));

        $ledger = (new Ledger_lib())->build($initBalance, $documents, $payments, $inputs['start_date'], $inputs['end_date']);
        $items  = $sale->getItemLines(array_column(array_filter($ledger['entries'], static fn (array $entry): bool => $entry['isDocument']), 'id'));

        foreach ($ledger['entries'] as &$entry) {
            $entry['items'] = $entry['isDocument'] ? $items[$entry['id']] ?? [] : [];
        }

        return $ledger;
    }

    public function getSummaryData(array $inputs): array
    {
        return array_intersect_key($this->getData($inputs), ['opening' => true, 'closing' => true]);
    }
}
