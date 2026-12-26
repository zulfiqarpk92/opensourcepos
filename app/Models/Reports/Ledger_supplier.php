<?php

namespace App\Models\Reports;

use App\Libraries\Ledger_lib;
use App\Models\Receiving;
use App\Models\Supplier;
use App\Models\Supplier_payment;

/**
 * Account of one supplier. A positive balance is what the shop owes, as on the supplier form.
 * Inputs: supplier_id, start_date and end_date (Y-m-d, both days included).
 */
class Ledger_supplier extends Report
{
    public function getDataColumns(): array
    {
        return [];
    }

    /**
     * The result of Ledger_lib::build(), with the item lines of each receiving.
     */
    public function getData(array $inputs): array
    {
        $receiving   = model(Receiving::class);
        $supplierId  = (int) $inputs['supplier_id'];
        $asOf        = $inputs['end_date'] . ' 23:59:59';
        $initBalance = number_format((float) model(Supplier::class)->getInfo($supplierId)->init_balance, 2, '.', '');

        $documents = array_map(static fn (array $row): array => [
            'id'      => (int) $row['receiving_id'],
            'time'    => $row['receiving_time'],
            'amount'  => number_format((float) $row['total_amount'], 2, '.', ''),
            'voucher' => implode(' / ', array_filter(['RECV ' . $row['receiving_id'], trim((string) $row['reference'])])),
            'comment' => $row['comment'],
        ], $receiving->getPurchasesBySupplier($supplierId, $asOf));

        $payments = array_map(static fn (array $row): array => [
            'id'      => (int) $row['supplier_payment_id'],
            'time'    => $row['payment_date'],
            'amount'  => $row['amount_tendered'],
            'voucher' => 'SPAY-' . $row['supplier_payment_id'],
            'comment' => implode(' - ', array_filter([trim((string) $row['reference']), trim((string) $row['comments'])])),
        ] + ((int) $row['receiving_id'] > 0 ? ['against' => 'RECV ' . $row['receiving_id']] : []), model(Supplier_payment::class)->getBySupplier($supplierId, $asOf));

        $ledger = (new Ledger_lib())->build($initBalance, $documents, $payments, $inputs['start_date'], $inputs['end_date']);
        $items  = $receiving->getItemLines(array_column(array_filter($ledger['entries'], static fn (array $entry): bool => $entry['isDocument']), 'id'));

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
