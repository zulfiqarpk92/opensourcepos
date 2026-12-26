<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Customer;
use App\Models\Sale;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;

class CustomersControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use EmployeeFixtureTrait;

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

    public function testPostAddPayment_RecordsSalePayment(): void
    {
        $employeeId = $this->createCustomersEmployee();
        $this->loginAsCustomersEmployee($employeeId);
        $customerId = $this->createCustomer();
        $saleId     = $this->createDueSale($customerId, $employeeId, '40.00');

        $dialog = $this->get('/customers/addPayment/' . $customerId);
        $dialog->assertSee((string) $saleId);

        $settings    = config(OSPOS::class)->settings;
        $paymentDate = date($settings['dateformat'] . ' ' . $settings['timeformat']);

        $result = json_decode($this->post('/customers/addPayment/' . $customerId, [
            'sale_id'         => (string) $saleId,
            'amount_tendered' => '15.00',
            'payment_date'    => $paymentDate,
            'reference'       => 'CUST-18',
        ])->getJSON(), true);

        $this->assertTrue($result['success']);

        $cash = Database::connect()->table('sales_payments')
            ->where('sale_id', $saleId)
            ->where('payment_type', lang('Sales.cash'))
            ->get()
            ->getRowArray();
        $this->assertNotNull($cash);
        $this->assertSame('15.00', number_format((float) $cash['payment_amount'], 2, '.', ''));
        $this->assertSame('CUST-18', $cash['reference_code']);

        $due = Database::connect()->table('sales_payments')
            ->where('sale_id', $saleId)
            ->where('payment_type', lang('Sales.due'))
            ->get()
            ->getRowArray();
        $this->assertNotNull($due);
        $this->assertSame('25.00', number_format((float) $due['payment_amount'], 2, '.', ''));
    }

    public function testPostAddPayment_SpreadsAmountOverUnpaidSales(): void
    {
        $employeeId = $this->createCustomersEmployee();
        $this->loginAsCustomersEmployee($employeeId);
        $customerId = $this->createCustomer();
        $newest = $this->createDueSale($customerId, $employeeId, '30.00');
        $oldest = $this->createDueSale($customerId, $employeeId, '50.00');
        $middle = $this->createDueSale($customerId, $employeeId, '20.00');

        foreach ([$oldest => '2026-01-01', $middle => '2026-01-02', $newest => '2026-01-03'] as $saleId => $day) {
            Database::connect()->table('sales')->where('sale_id', $saleId)->update(['sale_time' => $day . ' 10:00:00']);
        }

        $settings = config(OSPOS::class)->settings;
        $payment = [
            'sale_id'      => '0',
            'payment_date' => date($settings['dateformat'] . ' ' . $settings['timeformat']),
            'reference'    => 'SPREAD',
        ];
        $dueAmounts = static fn (): array => array_map(static fn (int $saleId): string => model(Sale::class)->getDueTotal($saleId), [$oldest, $middle, $newest]);

        $tooMuch = json_decode($this->post('/customers/addPayment/' . $customerId, $payment + ['amount_tendered' => '100.01'])->getJSON(), true);
        $this->assertFalse($tooMuch['success']);
        $this->assertSame(['50.00', '20.00', '30.00'], $dueAmounts());
        $this->assertSame(0, Database::connect()->table('sales_payments')->where('reference_code', 'SPREAD')->countAllResults());

        $longReference = ['reference' => str_repeat('R', 41), 'amount_tendered' => '5.00'] + $payment;
        $this->assertFalse(json_decode($this->post('/customers/addPayment/' . $customerId, $longReference)->getJSON(), true)['success']);
        $this->assertSame(['50.00', '20.00', '30.00'], $dueAmounts());

        $result = json_decode($this->post('/customers/addPayment/' . $customerId, $payment + ['amount_tendered' => '75.00'])->getJSON(), true);
        $this->assertTrue($result['success']);
        $this->assertStringContainsString("POS {$middle}", $result['message']);
        $this->assertSame(['0.00', '0.00', '25.00'], $dueAmounts());
    }

    public function testGetSearch_SortsByBalance(): void
    {
        $employeeId = $this->createCustomersEmployee();
        $this->loginAsCustomersEmployee($employeeId);
        $company = 'Balance' . uniqid();
        $customers = ['5.00' => $this->createCustomer(), '120.00' => $this->createCustomer(), '40.00' => $this->createCustomer()];
        Database::connect()->table('customers')->whereIn('person_id', $customers)->update(['company_name' => $company]);
        Database::connect()->table('customers')->where('person_id', $customers['120.00'])->update(['init_balance' => '20.00']);
        $this->createDueSale($customers['5.00'], $employeeId, '5.00');
        $this->createDueSale($customers['120.00'], $employeeId, '100.00');
        $partlyPaid = $this->createDueSale($customers['40.00'], $employeeId, '200.00');
        $this->assertNotFalse(model(Sale::class)->addCashPayment($partlyPaid, '160.00', 'PART', date('Y-m-d H:i:s'), $employeeId));

        $list = json_decode((string) $this->get('/customers/search', ['search' => $company, 'sort' => 'balance', 'order' => 'desc', 'limit' => 2, 'offset' => 0])->getJSON(), true);

        $this->assertSame(3, (int) $list['total']);
        $this->assertSame([$customers['120.00'], $customers['40.00']], array_map('intval', array_column($list['rows'], 'people.person_id')));
        $this->assertSame([to_currency('120.00'), to_currency('40.00')], array_column($list['rows'], 'balance'));
        $this->assertSame([to_currency('120.00'), to_currency('200.00')], array_column($list['rows'], 'total'));
        $this->assertSame([to_currency('0.00'), to_currency('160.00')], array_column($list['rows'], 'payment'));

        $row = json_decode((string) $this->get('/customers/row/' . $customers['40.00'])->getJSON(), true);
        $this->assertSame(to_currency('40.00'), $row['balance']);
        $this->assertSame('40.00', model(Customer::class)->get_closing_balance($customers['40.00']));
    }

    public function testGetAddPayment_LetsPickerReadAfternoonTimes(): void
    {
        $this->loginAsCustomersEmployee($this->createCustomersEmployee());
        config(OSPOS::class)->settings['timeformat'] = 'h:i:s A';

        $dialog = (string) $this->get('/customers/addPayment/' . $this->createCustomer())->getBody();

        $this->assertStringContainsString('meridiem: ["am", "pm"]', $dialog);
        $this->assertStringContainsString('showMeridian: true', $dialog);
    }

    public function testGetView_AcceptsMissingLastName(): void
    {
        $this->loginAsCustomersEmployee($this->createCustomersEmployee());
        $customerId = $this->createCustomer();
        Database::connect()->table('people')->where('person_id', $customerId)->update(['last_name' => '']);

        $body = $this->get("/customers/view/{$customerId}")->getBody();

        $this->assertStringContainsString('name="last_name"', $body);
        $this->assertStringNotContainsString("last_name: 'required'", $body);
        $this->assertMatchesRegularExpression('/<label for="last_name" class="control-label col-xs-3">/', $body);
    }

    public function testPostSave_PersistsInitBalance(): void
    {
        $this->loginAsCustomersEmployee($this->createCustomersEmployee());
        $settings = config(OSPOS::class)->settings;

        $result = json_decode($this->post('/customers/save/' . NEW_ENTRY, [
            'first_name'     => 'Open',
            'last_name'      => '',
            'email'          => 'open.' . uniqid() . '@test.com',
            'company_name'   => 'OpenBalance' . uniqid(),
            'account_number' => '',
            'tax_id'         => '',
            'init_balance'   => '100.00',
            'gender'         => '1',
            'phone_number'   => '',
            'address_1'      => '',
            'address_2'      => '',
            'city'           => '',
            'state'          => '',
            'zip'            => '',
            'country'        => '',
            'comments'       => '',
            'consent'        => '1',
            'discount'       => '0',
            'discount_type'  => '0',
            'taxable'        => '1',
            'date'           => date($settings['dateformat'] . ' ' . $settings['timeformat']),
            'employee_id'    => '1',
        ])->getJSON(), true);

        $this->assertTrue($result['success']);
        $saved = Database::connect()->table('customers')->where('person_id', $result['id'])->get()->getRowArray();
        $this->assertNotNull($saved);
        $this->assertSame('100.00', number_format((float) $saved['init_balance'], 2, '.', ''));
    }

    public function testPostSave_RejectsUnreadableInitBalance(): void
    {
        $this->loginAsCustomersEmployee($this->createCustomersEmployee());
        $personId = $this->createCustomer();
        $table = Database::connect()->table('customers');
        $table->where('person_id', $personId)->update(['init_balance' => '5000.00']);

        foreach (['Rs 500', '5O0', '12abc'] as $unreadable) {
            $result = json_decode($this->post("/customers/save/{$personId}", ['init_balance' => $unreadable])->getJSON(), true);

            $this->assertFalse($result['success']);
            $this->assertSame(lang('Common.init_balance_number'), $result['message']);
            $this->assertSame('5000.00', $table->where('person_id', $personId)->get()->getRow()->init_balance);
        }
    }

    public function testGetView_PreselectsGenderForNewRecord(): void
    {
        $this->loginAsCustomersEmployee($this->createCustomersEmployee());

        $this->assertMatchesRegularExpression('/name="gender" value="1" checked/', (string) $this->get('/customers/view')->getBody());
        $this->assertDoesNotMatchRegularExpression('/name="gender" value="\d" checked/', (string) $this->get('/customers/view/' . $this->createCustomer())->getBody());
    }

    protected function createCustomersEmployee(): int
    {
        return $this->createEmployee(
            grants: [
                ['permission_id' => 'customers', 'menu_group' => 'home'],
            ],
        );
    }

    protected function loginAsCustomersEmployee(int $personId): void
    {
        $this->withSession([
            'person_id'  => $personId,
            'menu_group' => 'home',
        ]);
    }

    protected function createCustomer(): int
    {
        $personData = [
            'first_name'   => 'Pay',
            'last_name'    => 'Customer',
            'email'        => 'customer.' . uniqid() . '@test.com',
            'phone_number' => '',
        ];
        $customerData = [
            'company_name'   => 'PayCustomer' . uniqid(),
            'account_number' => null,
            'taxable'        => 1,
            'discount'       => 0,
            'discount_type'  => PERCENT,
        ];

        $this->assertTrue(model(Customer::class)->saveCustomer($personData, $customerData));

        return (int) $personData['person_id'];
    }

    protected function createDueSale(int $customerId, int $employeeId, string $amount): int
    {
        $db     = Database::connect();
        $unique = uniqid();

        $db->table('items')->insert([
            'name'        => 'Due Item ' . $unique,
            'category'    => 'Test',
            'description' => 'Due item',
            'cost_price'  => 1,
            'unit_price'  => $amount,
            'item_number' => 'DUE-' . $unique,
        ]);
        $itemId = (int) $db->insertID();

        $db->table('sales')->insert([
            'sale_time'      => date('Y-m-d H:i:s'),
            'customer_id'    => $customerId,
            'employee_id'    => $employeeId,
            'comment'        => 'due sale',
            'sale_status'    => COMPLETED,
            'sale_type'      => SALE_TYPE_POS,
            'invoice_number' => null,
        ]);
        $saleId = (int) $db->insertID();

        $db->table('sales_items')->insert([
            'sale_id'            => $saleId,
            'item_id'            => $itemId,
            'line'               => 1,
            'quantity_purchased' => 1,
            'item_cost_price'    => 1,
            'item_unit_price'    => $amount,
            'discount'           => 0,
            'discount_type'      => PERCENT,
            'item_location'      => 1,
        ]);

        $db->table('sales_payments')->insert([
            'sale_id'         => $saleId,
            'payment_type'    => lang('Sales.due'),
            'payment_amount'  => $amount,
            'cash_refund'     => 0,
            'cash_adjustment' => 0,
            'employee_id'     => $employeeId,
            'payment_time'    => date('Y-m-d H:i:s'),
            'reference_code'  => '',
        ]);

        return $saleId;
    }
}
