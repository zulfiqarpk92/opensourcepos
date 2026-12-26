<?php

namespace App\Models\Reports;

use App\Models\Receiving;

/**
 * Balance sheet of the whole shop as it stands now. Past stock values are not stored, so it has no date range.
 */
class Cash_in_hand extends Report
{
    public function getDataColumns(): array
    {
        return [];
    }

    /**
     * @return array<string, string>
     */
    public function getData(array $inputs): array
    {
        $payments         = $this->getSalePayments();
        $expenses         = $this->getExpenses();
        $supplierPayments = $this->sum('suppliers_payments', 'amount_tendered');
        $purchases        = bcadd(model(Receiving::class)->getTotalPurchases(), $this->sum('suppliers', 'init_balance'), 2);

        $data = [
            'investment'       => $expenses['investment'],
            'payment'          => $payments['cash'],
            'receivable'       => bcadd($payments['receivable'], $this->sum('customers', 'init_balance'), 2),
            'supplier_payment' => $supplierPayments,
            'payable'          => bcsub($purchases, $supplierPayments, 2),
            'expense'          => $expenses['expense'],
            'inventory'        => $this->getInventoryValue(),
        ];

        $cashFromSales        = bcsub(bcsub($data['payment'], $supplierPayments, 2), $data['expense'], 2);
        $data['cash_in_hand'] = bcadd($cashFromSales, $data['investment'], 2);
        $data['net_worth']    = bcsub(bcadd(bcadd($cashFromSales, $data['receivable'], 2), $data['inventory'], 2), $data['payable'], 2);

        return $data;
    }

    public function getSummaryData(array $inputs): array
    {
        return array_intersect_key($this->getData($inputs), ['cash_in_hand' => true, 'net_worth' => true]);
    }

    /**
     * Discounts, gift cards and reward points settle a sale without bringing in money.
     *
     * @return array{cash: string, receivable: string}
     */
    private function getSalePayments(): array
    {
        $due     = $this->db->escape(lang('Sales.due'));
        $amount  = 'sales_payments.payment_amount - sales_payments.cash_refund';
        $notCash = implode(' OR ', array_map(
            fn (string $type): string => "sales_payments.payment_type LIKE '" . $this->db->escapeLikeString($type) . "%' ESCAPE '!'",
            [PAYMENT_TYPE_ORDER_DISCOUNT, lang('Sales.giftcard'), lang('Sales.rewards')]
        ));

        $row = $this->db->table('sales_payments AS sales_payments')
            ->select("SUM(CASE WHEN sales_payments.payment_type = {$due} OR {$notCash} THEN 0 ELSE {$amount} END) AS cash", false)
            ->select("SUM(CASE WHEN sales_payments.payment_type = {$due} THEN {$amount} ELSE 0 END) AS receivable", false)
            ->join('sales AS sales', 'sales.sale_id = sales_payments.sale_id')
            ->where('sales.sale_status', COMPLETED)
            ->where('sales_payments.cash_adjustment', CASH_ADJUSTMENT_FALSE)
            ->get()
            ->getRowArray();

        return ['cash' => $this->money($row['cash'] ?? 0), 'receivable' => $this->money($row['receivable'] ?? 0)];
    }

    /**
     * A negative expense is money the owner put into the shop.
     *
     * @return array{expense: string, investment: string}
     */
    private function getExpenses(): array
    {
        $row = $this->db->table('expenses')
            ->select('SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) AS expense, SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END) AS investment', false)
            ->where('deleted', 0)
            ->get()
            ->getRowArray();

        return ['expense' => $this->money($row['expense'] ?? 0), 'investment' => $this->money($row['investment'] ?? 0)];
    }

    private function getInventoryValue(): string
    {
        $row = $this->db->table('items AS items')
            ->select('SUM(items.cost_price * item_quantities.quantity) AS inventory_value', false)
            ->join('item_quantities AS item_quantities', 'item_quantities.item_id = items.item_id')
            ->where('items.deleted', 0)
            ->get()
            ->getRowArray();

        return $this->money($row['inventory_value'] ?? 0);
    }

    private function sum(string $table, string $column): string
    {
        return $this->money($this->db->table($table)->selectSum($column)->get()->getRowArray()[$column] ?? 0);
    }

    private function money(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
