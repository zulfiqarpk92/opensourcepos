<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Customer;
use App\Models\Sale;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;

class CustomerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
        service('request')->setLocale('en');
        service('language')->setLocale('en');
    }

    public function testGetClosingBalance_CombinesOpeningSalesAndPayments(): void
    {
        $customerId = $this->createCustomer('100.00');
        $this->createCompletedSale($customerId, '40.00', '2026-01-10 10:00:00', [
            ['type' => lang('Sales.due'), 'amount' => '25.00', 'time' => '2026-01-10 10:00:00'],
            ['type' => lang('Sales.cash'), 'amount' => '15.00', 'time' => '2026-01-11 09:00:00'],
        ]);
        $this->createCompletedSale($customerId, '20.00', '2026-02-01 10:00:00', [
            ['type' => lang('Sales.due'), 'amount' => '20.00', 'time' => '2026-02-01 10:00:00'],
        ]);

        $customer = model(Customer::class);

        $this->assertSame('125.00', $customer->get_closing_balance($customerId, '2026-01-31 23:59:59'));
        $this->assertSame('145.00', $customer->get_closing_balance($customerId, null));
    }

    public function testGetClosingBalance_AppliesLineFixedDiscount(): void
    {
        $customerId = $this->createCustomer('0.00');
        $saleId     = $this->createCompletedSale($customerId, '100.00', '2026-01-10 10:00:00', [
            ['type' => lang('Sales.due'), 'amount' => '190.00', 'time' => '2026-01-10 10:00:00'],
        ], '2.000', '10.00', FIXED);

        $this->assertGreaterThan(0, $saleId);
        $this->assertSame('190.00', model(Customer::class)->get_closing_balance($customerId, null));
    }

    public function testGetClosingBalance_SubtractsOrderDiscount(): void
    {
        $customerId = $this->createCustomer('0.00');
        $saleId     = $this->createCompletedSale($customerId, '100.00', '2026-01-10 10:00:00', [
            ['type' => lang('Sales.due'), 'amount' => '90.00', 'time' => '2026-01-10 10:00:00'],
            ['type' => 'Discount', 'amount' => '10.00', 'time' => '2026-01-10 10:00:00'],
        ]);

        $this->assertSame('90.00', model(Customer::class)->get_closing_balance($customerId, null));
        $this->assertSame([$saleId], array_map('intval', array_column(model(Sale::class)->getPaymentsByCustomer($customerId), 'sale_id')));
        $this->assertEqualsWithDelta(10.0, (float) model(Sale::class)->getCustomerSales($customerId)[0]['payment_total'], 0.001);
    }

    public function testGetClosingBalance_ExcludesGivenSale(): void
    {
        $customerId = $this->createCustomer('5.00');
        $this->createCompletedSale($customerId, '100.00', '2026-01-10 10:00:00', [['type' => lang('Sales.cash'), 'amount' => '30.00', 'time' => '2026-01-10 10:00:00']]);
        $excludedId = $this->createCompletedSale($customerId, '40.00', '2026-01-11 10:00:00', [['type' => lang('Sales.cash'), 'amount' => '15.00', 'time' => '2026-01-11 10:00:00']]);

        $this->assertSame('75.00', model(Customer::class)->get_closing_balance($customerId, null, $excludedId));
        $this->assertSame('100.00', model(Customer::class)->get_closing_balance($customerId));
    }

    public function testGetClosingBalance_SettlesCashRoundedSale(): void
    {
        $customerId = $this->createCustomer('0.00');
        $this->createCompletedSale($customerId, '99.97', '2026-01-10 10:00:00', [
            ['type' => lang('Sales.cash'), 'amount' => '100.00', 'time' => '2026-01-10 10:00:00'],
            ['type' => lang('Sales.cash_adjustment'), 'amount' => '0.03', 'time' => '2026-01-10 10:00:00', 'adjustment' => CASH_ADJUSTMENT_TRUE],
        ]);

        $this->assertSame('0.00', model(Customer::class)->get_closing_balance($customerId, null));
    }

    private function createCustomer(string $initBalance): int
    {
        $db = Database::connect();

        $db->table('people')->insert([
            'first_name'   => 'Close',
            'last_name'    => 'Balance',
            'phone_number' => '',
            'email'        => 'closing.' . uniqid() . '@test.com',
        ]);
        $customerId = (int) $db->insertID();

        $db->table('customers')->insert([
            'person_id'     => $customerId,
            'company_name'  => 'CloseBalance' . uniqid(),
            'taxable'       => 1,
            'discount'      => 0,
            'discount_type' => PERCENT,
            'init_balance'  => $initBalance,
            'deleted'       => 0,
        ]);

        return $customerId;
    }

    /**
     * @param list<array{type: string, amount: string, time: string, adjustment?: int}> $payments
     */
    private function createCompletedSale(int $customerId, string $amount, string $saleTime, array $payments, string $quantity = '1.000', string $discount = '0.00', int $discountType = PERCENT): int
    {
        $db     = Database::connect();
        $unique = uniqid();

        $db->table('items')->insert([
            'name'        => 'Balance Item ' . $unique,
            'category'    => 'Test',
            'description' => 'Balance item',
            'cost_price'  => 1,
            'unit_price'  => $amount,
            'item_number' => 'BAL-' . $unique,
        ]);
        $itemId = (int) $db->insertID();

        $db->table('sales')->insert([
            'sale_time'      => $saleTime,
            'customer_id'    => $customerId,
            'employee_id'    => 1,
            'comment'        => 'closing balance sale',
            'sale_status'    => COMPLETED,
            'sale_type'      => SALE_TYPE_POS,
            'invoice_number' => null,
        ]);
        $saleId = (int) $db->insertID();

        $db->table('sales_items')->insert([
            'sale_id'            => $saleId,
            'item_id'            => $itemId,
            'line'               => 1,
            'quantity_purchased' => $quantity,
            'item_cost_price'    => 1,
            'item_unit_price'    => $amount,
            'discount'           => $discount,
            'discount_type'      => $discountType,
            'item_location'      => 1,
        ]);

        foreach ($payments as $payment) {
            $db->table('sales_payments')->insert([
                'sale_id'         => $saleId,
                'payment_type'    => $payment['type'],
                'payment_amount'  => $payment['amount'],
                'cash_refund'     => 0,
                'cash_adjustment' => $payment['adjustment'] ?? CASH_ADJUSTMENT_FALSE,
                'employee_id'     => 1,
                'payment_time'    => $payment['time'],
                'reference_code'  => '',
            ]);
        }

        return $saleId;
    }
}
