<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Receiving;
use App\Models\Supplier;
use App\Models\Supplier_payment;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;
use Tests\Support\ItemFixtureTrait;

class SuppliersControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use EmployeeFixtureTrait;
    use ItemFixtureTrait;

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
    }

    public function testGetSuggest_ReturnsAllMatches(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $supplierIds = [$this->createSupplier(), $this->createSupplier()];
        $companyName = 'Suggest' . uniqid();
        Database::connect()->table('suppliers')->whereIn('person_id', $supplierIds)->update(['company_name' => $companyName]);

        $suggestions = json_decode((string) $this->get('/suppliers/suggest', ['term' => $companyName])->getJSON(), true);

        $this->assertEqualsCanonicalizing($supplierIds, array_map('intval', array_column($suggestions, 'value')));
    }

    public function testGetSearch_SortsByBalance(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $company = 'Balance' . uniqid();
        $suppliers = [$this->createSupplier('5.00'), $this->createSupplier('120.00'), $this->createSupplier('40.00')];
        Database::connect()->table('suppliers')->whereIn('person_id', $suppliers)->update(['company_name' => $company]);

        $list = json_decode((string) $this->get('/suppliers/search', ['search' => $company, 'sort' => 'total_due', 'order' => 'asc', 'limit' => 2, 'offset' => 1])->getJSON(), true);

        $this->assertSame([$suppliers[2], $suppliers[1]], array_map('intval', array_column($list['rows'], 'people.person_id')));
    }

    public function testPostAddPayment_SavesPayment(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $supplierId = $this->createSupplier();
        $settings = config(OSPOS::class)->settings;
        $paymentDate = date($settings['dateformat'] . ' ' . $settings['timeformat']);

        $result = json_decode($this->post('/suppliers/addPayment/' . $supplierId, [
            'amount_tendered' => '12.50',
            'payment_date'    => $paymentDate,
            'reference'       => 'CHK-16',
            'comments'        => 'Installment',
        ])->getJSON(), true);

        $this->assertTrue($result['success']);
        $saved = Database::connect()->table('suppliers_payments')->where('supplier_id', $supplierId)->get()->getRowArray();
        $this->assertNotNull($saved);
        $this->assertSame('12.50', number_format((float) $saved['amount_tendered'], 2, '.', ''));
        $this->assertSame('CHK-16', $saved['reference']);
        $this->assertSame('Installment', $saved['comments']);
    }

    public function testPostAddPayment_RejectsNegativeAmount(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $supplierId = $this->createSupplier();
        $settings = config(OSPOS::class)->settings;
        $paymentDate = date($settings['dateformat'] . ' ' . $settings['timeformat']);

        $result = json_decode($this->post('/suppliers/addPayment/' . $supplierId, [
            'amount_tendered' => '-5.00',
            'payment_date'    => $paymentDate,
            'reference'       => '',
            'comments'        => '',
        ])->getJSON(), true);

        $this->assertFalse($result['success']);
        $this->assertSame(0, Database::connect()->table('suppliers_payments')->where('supplier_id', $supplierId)->countAllResults());
    }

    public function testPostDeletePayment_RequiresPost(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $supplierId = $this->createSupplier();
        $paymentId = model(Supplier_payment::class)->insertPayment([
            'supplier_id'     => $supplierId,
            'receiving_id'    => 0,
            'amount_tendered' => '8.00',
            'payment_date'    => date('Y-m-d H:i:s'),
            'reference'       => 'DEL-16',
            'comments'        => '',
        ]);
        $this->assertNotFalse($paymentId);

        try {
            $response = $this->get('/suppliers/deletePayment/' . $paymentId);
            $this->assertNotSame(200, $response->response()->getStatusCode());
        } catch (PageNotFoundException) {
            $this->assertTrue(true);
        }

        $saved = Database::connect()->table('suppliers_payments')->where('supplier_payment_id', $paymentId)->get()->getRowArray();
        $this->assertNotNull($saved);
    }

    public function testPostSave_PersistsInitBalance(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $companyName = 'BalanceSupplier' . uniqid();

        $result = json_decode($this->post('/suppliers/save/' . NEW_ENTRY, [
            'first_name'     => 'Open',
            'last_name'      => 'Balance',
            'email'          => 'balance.' . uniqid() . '@test.com',
            'company_name'   => $companyName,
            'agency_name'    => '',
            'category'       => '0',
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
        ])->getJSON(), true);

        $this->assertTrue($result['success']);
        $saved = Database::connect()->table('suppliers')->where('person_id', $result['id'])->get()->getRowArray();
        $this->assertNotNull($saved);
        $this->assertSame('100.00', number_format((float) $saved['init_balance'], 2, '.', ''));
    }

    public function testGetView_ShowsOutstandingBalance(): void
    {
        $employeeId = $this->createSuppliersEmployee();
        $this->loginAsSuppliersEmployee($employeeId);
        $supplierId = $this->createSupplier('100.00');
        $itemId     = $this->createTestItem(HAS_STOCK);

        $receivingId = model(Receiving::class)->save_value(
            [
                0 => [
                    'item_id'            => $itemId,
                    'line'               => 0,
                    'description'        => 'Test Item',
                    'serialnumber'       => '',
                    'quantity'           => 2,
                    'receiving_quantity' => 1,
                    'discount'           => 0,
                    'discount_type'      => 0,
                    'price'              => 25.00,
                    'item_location'      => 1,
                ],
            ],
            $supplierId,
            $employeeId,
            'outstanding',
            'OUT-' . uniqid(),
            'Cash',
        );
        $this->assertGreaterThan(0, $receivingId);

        $this->assertNotFalse(model(Supplier_payment::class)->insertPayment([
            'supplier_id'     => $supplierId,
            'receiving_id'    => 0,
            'amount_tendered' => '20.00',
            'payment_date'    => date('Y-m-d H:i:s'),
            'reference'       => 'OUT-PAY',
            'comments'        => '',
        ]));

        $response = $this->get('/suppliers/view/' . $supplierId);
        $response->assertSee(to_currency('130.00'));
        $response->assertSee(lang('Suppliers.outstanding_balance'));
        $response->assertSee(lang('Suppliers.purchases'));
    }

    public function testPostAddPayment_RejectsLongReference(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $supplierId = $this->createSupplier();

        $result = json_decode($this->post('/suppliers/addPayment/' . $supplierId, ['amount_tendered' => '5', 'payment_date' => to_datetime(time()), 'reference' => str_repeat('R', 33)])->getJSON(), true);

        $this->assertFalse($result['success']);
        $this->assertSame(0, Database::connect()->table('suppliers_payments')->where('supplier_id', $supplierId)->countAllResults());
    }

    public function testGetView_ShowsLabAndXrayCategoriesWhenConfigured(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        Database::connect()->table('app_config')->where('key', 'lab_category')->update(['value' => 'Lab Work']);
        Database::connect()->table('app_config')->where('key', 'xray_category')->update(['value' => 'X-Ray Work']);
        config(OSPOS::class)->update_settings();

        $supplierId = $this->createSupplier();
        $response   = $this->get('/suppliers/view/' . $supplierId);

        $response->assertSee(lang('Suppliers.goods'));
        $response->assertSee(lang('Suppliers.cost'));
        $response->assertSee('Lab Work');
        $response->assertSee('X-Ray Work');

        Database::connect()->table('app_config')->where('key', 'lab_category')->update(['value' => '']);
        Database::connect()->table('app_config')->where('key', 'xray_category')->update(['value' => '']);
        config(OSPOS::class)->update_settings();
    }

    public function testGetView_KeepsStoredCategoryWithoutConfiguredName(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $supplierId = $this->createSupplier();
        Database::connect()->table('suppliers')->where('person_id', $supplierId)->update(['category' => XRAY_SUPPLIER]);

        $this->assertMatchesRegularExpression('~<option value="' . XRAY_SUPPLIER . '"\s+selected~', $this->get('/suppliers/view/' . $supplierId)->getBody());
    }

    public function testPostSave_RejectsUnreadableInitBalance(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());
        $personId = $this->createSupplier();
        $table = Database::connect()->table('suppliers');
        $table->where('person_id', $personId)->update(['init_balance' => '5000.00']);

        foreach (['Rs 500', '5O0', '12abc'] as $unreadable) {
            $result = json_decode($this->post("/suppliers/save/{$personId}", ['init_balance' => $unreadable])->getJSON(), true);

            $this->assertFalse($result['success']);
            $this->assertSame(lang('Common.init_balance_number'), $result['message']);
            $this->assertSame('5000.00', $table->where('person_id', $personId)->get()->getRow()->init_balance);
        }
    }

    public function testGetView_PreselectsGenderForNewRecord(): void
    {
        $this->loginAsSuppliersEmployee($this->createSuppliersEmployee());

        $this->assertMatchesRegularExpression('/name="gender" value="1" checked/', (string) $this->get('/suppliers/view')->getBody());
        $this->assertDoesNotMatchRegularExpression('/name="gender" value="\d" checked/', (string) $this->get('/suppliers/view/' . $this->createSupplier())->getBody());
    }

    protected function createSuppliersEmployee(): int
    {
        return $this->createEmployee(
            grants: [
                ['permission_id' => 'suppliers', 'menu_group' => 'home'],
            ]
        );
    }

    protected function loginAsSuppliersEmployee(int $personId): void
    {
        $this->withSession([
            'person_id'  => $personId,
            'menu_group' => 'home',
        ]);
    }

    protected function createSupplier(string $initBalance = '0.00'): int
    {
        $personData = [
            'first_name'   => 'Pay',
            'last_name'    => 'Supplier',
            'email'        => 'supplier.' . uniqid() . '@test.com',
            'phone_number' => '',
        ];
        $supplierData = [
            'company_name'   => 'PaySupplier' . uniqid(),
            'agency_name'    => '',
            'category'       => 0,
            'account_number' => null,
            'tax_id'         => '',
            'init_balance'   => $initBalance,
        ];

        $this->assertTrue(model(Supplier::class)->save_supplier($personData, $supplierData));

        return (int) $personData['person_id'];
    }
}
