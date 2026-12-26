<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Employee;
use App\Models\Sale;
use App\Models\Stock_location;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Config\OSPOS;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\EmployeeFixtureTrait;
use Tests\Support\ItemFixtureTrait;
use Tests\Support\SaleFixtureTrait;

/**
 * Regression tests for the Sales per-endpoint access-control bypass.
 *
 * A cashier holding only the base "sales" grant (no "reports_sales") must
 * not be able to reach the per-sale endpoints that getManage() gates
 * behind reports_sales: getSearch, getRow, getEdit, postSave, getReceipt,
 * getInvoice, getSendPdf, getSendReceipt.
 *
 * Also covers: getSearch() (the AJAX endpoint that
 * supplies every row of the Sales Takings list) was the one sibling that
 * returned the full ledger and was missing the reports_sales check.
 */
class SalesControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use ItemFixtureTrait;
    use EmployeeFixtureTrait;
    use SaleFixtureTrait;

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

        // Fixtures store translated payment types, so they need the language the requests will use
        Services::language()->setLocale('en');

        $this->resetRequestLeftovers();
    }

    /**
     * Each web request starts without view data or temporary tables, but tests share one process and one connection.
     */
    private function resetRequestLeftovers(): void
    {
        Services::resetSingle('renderer');

        foreach (['sales_items_taxes_temp', 'sales_payments_temp', 'sales_items_temp'] as $table) {
            Database::connect()->query('DROP TEMPORARY TABLE IF EXISTS ' . Database::connect()->prefixTable($table));
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    /**
     * Cashier with bare "sales" + "sales_stock" grants. "sales_stock" is
     * required alongside "sales": Employee::has_module_grant('sales', ...)
     * treats the bare "sales" grant as insufficient once any sales_*
     * submodule permission exists in the permissions table (see
     * has_subpermissions()). Deliberately NOT "reports_sales" — that is the
     * grant this test exercises the gate on.
     */
    protected function createCashierEmployee(): int
    {
        return $this->createEmployee(
            first_name: 'Cashier',
            last_name:  'NoReports',
            email:      'cashier.' . uniqid() . '@test.com',
            username:   'cashier_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
    }

    protected function createReportsSalesEmployee(): int
    {
        return $this->createEmployee(
            first_name: 'Supervisor',
            last_name:  'WithReports',
            email:      'supervisor.' . uniqid() . '@test.com',
            username:   'supervisor_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        );
    }

    protected function createCashierWithoutChangePriceGrant(): int
    {
        return $this->createEmployee(
            first_name: 'Cashier',
            last_name:  'NoChangePrice',
            email:      'cashier-nochangeprice.' . uniqid() . '@test.com',
            username:   'cashier_nochangeprice_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
    }

    protected function createCashierWithChangePriceGrant(): int
    {
        return $this->createEmployee(
            first_name: 'Cashier',
            last_name:  'ChangePrice',
            email:      'cashier-changeprice.' . uniqid() . '@test.com',
            username:   'cashier_changeprice_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'sales_change_price', 'menu_group' => 'home'],
            ],
        );
    }

    protected function loginAs(int $personId): void
    {
        $this->withSession([
            'person_id'  => $personId,
            'menu_group' => 'home',
        ]);
    }

    /**
     * Seeds a single cart line directly in the session, mirroring the shape
     * Sale_lib::add_item() produces, so tests can target postEditItem's
     * authorization branch without exercising the full add-item flow.
     */
    protected function seedCartLine(int $line, string $price, int $itemId): void
    {
        $this->withSession(array_merge($this->session, [
            'sales_cart' => [
                $line => [
                    'item_id'               => $itemId,
                    'item_location'         => 1,
                    'stock_name'            => 'Test Location',
                    'line'                  => $line,
                    'name'                  => 'Test Item',
                    'item_number'           => 'TEST-1',
                    'attribute_values'      => null,
                    'attribute_dtvalues'    => null,
                    'description'           => 'Test Item',
                    'serialnumber'          => '',
                    'allow_alt_description' => false,
                    'is_serialized'         => false,
                    'quantity'              => '1',
                    'discount'              => '0',
                    'discount_type'         => 0,
                    'in_stock'              => '10',
                    'price'                 => $price,
                    'cost_price'            => '1.00',
                    'total'                 => $price,
                    'discounted_total'      => $price,
                    'print_option'          => PRINT_YES,
                    'stock_type'            => HAS_NO_STOCK,
                    'item_type'             => ITEM,
                    'hsn_code'              => null,
                    'tax_category_id'       => null,
                ],
            ],
        ]));
    }

    public function testCashierWithoutReportsSalesCannotGetRow(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/row/' . $saleId);

        $response->assertStatus(403);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);
    }

    public function testCashierWithoutReportsSalesCannotGetSearch(): void
    {
        $cashierId = $this->createCashierEmployee();
        $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/search');

        $response->assertStatus(403);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);
        $this->assertSame(lang('Sales.not_authorized'), $result['message']);
    }

    public function testCashierWithoutReportsSalesCannotGetEdit(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/edit/' . $saleId);

        $response->assertRedirect();
        $this->assertStringContainsString('no_access', $response->getRedirectUrl());
    }

    public function testCashierWithoutReportsSalesCannotGetReceipt(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/receipt/' . $saleId);

        $response->assertRedirect();
        $this->assertStringContainsString('no_access', $response->getRedirectUrl());
    }

    public function testCashierWithoutReportsSalesCannotGetInvoice(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/invoice/' . $saleId);

        $response->assertRedirect();
        $this->assertStringContainsString('no_access', $response->getRedirectUrl());
    }

    public function testCashierWithoutReportsSalesCannotSendPdf(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/sendpdf/' . $saleId);

        $response->assertStatus(403);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);
    }

    public function testCashierWithoutReportsSalesCannotSendReceipt(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->get('/sales/sendreceipt/' . $saleId);

        $response->assertStatus(403);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);
    }

    public function testCashierWithoutReportsSalesCannotPostSave(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->post('/sales/save/' . $saleId, [
            'date'              => date('m/d/Y H:i:s'),
            'customer_id'       => '',
            'employee_id'       => $cashierId,
            'comment'           => 'tampered',
            'invoice_number'    => '',
            'number_of_payments'=> 0,
            'payment_type_new'  => '--',
            'payment_amount_new'=> '',
        ]);

        $response->assertStatus(403);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);
        $this->assertSame(lang('Sales.not_authorized'), $result['message']);
    }

    public function testEmployeeWithReportsSalesCanGetSearch(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $this->createSale($supervisorId);
        $this->loginAs($supervisorId);

        $response = $this->get('/sales/search');

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertArrayNotHasKey('success', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertArrayHasKey('rows', $result);
        $this->assertArrayHasKey('payment_summary', $result);
    }

    public function testEmployeeWithReportsSalesCanGetRow(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $saleId = $this->createSale($supervisorId);
        $this->loginAs($supervisorId);

        $response = $this->get('/sales/row/' . $saleId);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertArrayNotHasKey('success', $result);
    }

    public function testEmployeeWithReportsSalesCanGetEdit(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $saleId = $this->createSale($supervisorId);
        $this->loginAs($supervisorId);

        $response = $this->get('/sales/edit/' . $saleId);

        $response->assertStatus(200);
    }

    public function testCashierWithoutGrantCannotChangePrice(): void
    {
        $cashierId = $this->createCashierWithoutChangePriceGrant();
        $this->loginAs($cashierId);
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->seedCartLine(1, '5.00', $itemId);

        $response = $this->post('/sales/editItem/1', [
            'description'  => 'Test Item',
            'serialnumber' => '',
            'price'        => '0.01',
            'quantity'     => '1',
            'discount'     => '0',
            'location'     => '1',
        ]);

        $response->assertStatus(200);
        $response->assertSee(lang('Sales.not_authorized'));

        $session = Services::session();
        $cart = $session->get('sales_cart');
        $this->assertEquals('5.00', $cart[1]['price']);
    }

    public function testCashierWithoutGrantCanEditQuantityAtSamePrice(): void
    {
        $cashierId = $this->createCashierWithoutChangePriceGrant();
        $this->loginAs($cashierId);
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->seedCartLine(1, '5.00', $itemId);

        $response = $this->post('/sales/editItem/1', [
            'description'  => 'Test Item',
            'serialnumber' => '',
            'price'        => '5.00',
            'quantity'     => '3',
            'discount'     => '0',
            'location'     => '1',
        ]);

        $response->assertStatus(200);

        $session = Services::session();
        $cart = $session->get('sales_cart');
        $this->assertEquals('3', $cart[1]['quantity']);
        $this->assertEquals('5.00', $cart[1]['price']);
    }

    public function testCashierWithGrantCanChangePrice(): void
    {
        $cashierId = $this->createCashierWithChangePriceGrant();
        $this->loginAs($cashierId);
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->seedCartLine(1, '5.00', $itemId);

        $response = $this->post('/sales/editItem/1', [
            'description'  => 'Test Item',
            'serialnumber' => '',
            'price'        => '0.01',
            'quantity'     => '1',
            'discount'     => '0',
            'location'     => '1',
        ]);

        $response->assertStatus(200);

        $session = Services::session();
        $cart = $session->get('sales_cart');
        $this->assertEquals('0.01', $cart[1]['price']);
    }

    public function testPostAddPaymentRejectsNegativeAmountTendered(): void
    {
        $cashierId = $this->createCashierWithoutChangePriceGrant();
        $this->loginAs($cashierId);
        $itemId = $this->createTestItem();
        $this->seedCartLine(1, '1.00', $itemId);

        $forgedPaymentType = lang('Sales.giftcard') . ':AUDIT-100';

        $response = $this->post('/sales/addPayment', [
            'payment_type'    => $forgedPaymentType,
            'amount_tendered' => '-500',
        ]);

        $response->assertStatus(200);
        $response->assertSee(lang('Sales.must_enter_numeric'));

        // ... and the negative payment must NOT have been added to the cart.
        $session  = Services::session();
        $payments = $session->get('sales_payments');
        $this->assertArrayNotHasKey($forgedPaymentType, (array) $payments);
    }

    public function testPostAddPaymentRejectsMalformedAmountTendered(): void
    {
        $cashierId = $this->createCashierWithoutChangePriceGrant();
        $this->loginAs($cashierId);
        $itemId = $this->createTestItem();
        $this->seedCartLine(1, '1.00', $itemId);

        $response = $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.cash'),
            'amount_tendered' => 'ABC123',
        ]);

        $response->assertStatus(200);
        $response->assertSee(lang('Sales.must_enter_numeric'));

        $session  = Services::session();
        $payments = $session->get('sales_payments');
        $this->assertArrayNotHasKey(lang('Sales.cash'), (array) $payments);
    }

    public function testCashierWithoutReportsSalesCannotUnsuspend(): void
    {
        $victimId = $this->createReportsSalesEmployee();
        $saleId = $this->createSuspendedSale($victimId);

        $cashierId = $this->createCashierEmployee();
        $this->loginAs($cashierId);

        $response = $this->post('/sales/unsuspend', [
            'suspended_sale_id' => $saleId,
        ]);

        $response->assertStatus(403);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);

        $session = Services::session();
        $this->assertNotEquals($saleId, $session->get('sale_id'));
    }

    public function testEmployeeWithReportsSalesCannotUnsuspendCompletedSale(): void
    {
        $victimId = $this->createReportsSalesEmployee();
        $saleId = $this->createSale($victimId);

        $supervisorId = $this->createReportsSalesEmployee();
        $this->loginAs($supervisorId);

        $this->post('/sales/unsuspend', [
            'suspended_sale_id' => $saleId,
        ]);

        $session = Services::session();
        $this->assertNotEquals($saleId, $session->get('sale_id'));
    }

    public function testEmployeeWithReportsSalesCanUnsuspendSale(): void
    {
        $ownerId = $this->createReportsSalesEmployee();
        $saleId = $this->createSuspendedSale($ownerId);

        $supervisorId = $this->createReportsSalesEmployee();
        $this->loginAs($supervisorId);

        $this->post('/sales/unsuspend', [
            'suspended_sale_id' => $saleId,
        ]);

        $session = Services::session();
        $this->assertEquals($saleId, $session->get('sale_id'));
    }

    protected function createGiftcard(float $value): int
    {
        $giftcardNumber = random_int(1000000, 9999999);

        Database::connect()->table('giftcards')->insert([
            'giftcard_number' => $giftcardNumber,
            'value'           => $value,
            'deleted'         => 0,
            'person_id'       => null,
        ]);

        return $giftcardNumber;
    }

    protected function getGiftcardValue(int $giftcardNumber): float
    {
        $row = Database::connect()->table('giftcards')
            ->where('giftcard_number', $giftcardNumber)
            ->get()
            ->getRow();

        return (float) $row->value;
    }

    public function testCashierCannotForgeGiftcardPaymentTypeWithNegativeAmount(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $giftcardNumber = $this->createGiftcard(100.00);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.giftcard') . ':' . $giftcardNumber,
            'amount_tendered' => '-500',
        ]);

        $payments = Services::session()->get('sales_payments');
        $this->assertEmpty($payments);
        $this->assertEqualsWithDelta(100.00, $this->getGiftcardValue($giftcardNumber), 0.001);
    }

    public function testCashierCanUseLegitimateGiftcardPayment(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $giftcardNumber = $this->createGiftcard(100.00);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.giftcard'),
            'amount_tendered' => (string) $giftcardNumber,
        ]);

        $payments = Services::session()->get('sales_payments');
        $this->assertNotEmpty($payments);
        $this->assertArrayHasKey(lang('Sales.giftcard') . ':' . $giftcardNumber, $payments);
    }

    public function testCashierCannotSubmitNegativeAmountForReferenceCodePayment(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.debit'),
            'amount_tendered' => '-25',
            'reference_code'  => 'ABC123',
        ]);

        $payments = Services::session()->get('sales_payments');
        $this->assertEmpty($payments);
    }

    public function testCashierCanUseLegitimateReferenceCodePayment(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.debit'),
            'amount_tendered' => '25.00',
            'reference_code'  => 'ABC123',
        ]);

        $payments = Services::session()->get('sales_payments');
        $this->assertNotEmpty($payments);
        $this->assertArrayHasKey(lang('Sales.debit'), $payments);
        $this->assertSame('ABC123', $payments[lang('Sales.debit')]['reference_code']);
    }

    public function testCashierCannotSubmitNegativeAmountForCashPayment(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.cash'),
            'amount_tendered' => '-10',
        ]);

        $payments = Services::session()->get('sales_payments');
        $this->assertEmpty($payments);
    }

    public function testCashierCanUseLegitimateCashPayment(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/addPayment', [
            'payment_type'    => lang('Sales.cash'),
            'amount_tendered' => '10.00',
        ]);

        $payments = Services::session()->get('sales_payments');
        $this->assertNotEmpty($payments);
        $this->assertArrayHasKey(lang('Sales.cash'), $payments);
    }

    public function testPostCompleteRejectsSaleWithInsufficientPayments(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '100.00', $itemId);
        $this->withSession(array_merge($this->session, ['sale_id' => NEW_ENTRY]));

        $salesCountBefore = Database::connect()->table('sales')->countAllResults();

        $this->post('/sales/complete');

        $salesCountAfter = Database::connect()->table('sales')->countAllResults();
        $this->assertSame($salesCountBefore, $salesCountAfter);
    }

    public function testPostComplete_RejectsGiftcardCreditExceedingReturnTotal(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $giftcardNumber = $this->createGiftcard(100.00);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '100.00', $itemId);
        $cart = $this->session['sales_cart'];
        $cart[1]['quantity'] = '-1';
        $cart[1]['total'] = '-100.00';
        $cart[1]['discounted_total'] = '-100.00';
        $this->withSession(array_merge($this->session, [
            'sale_id' => NEW_ENTRY,
            'sales_mode' => 'return',
            'sales_cart' => $cart,
        ]));

        $this->post('/sales/addPayment', [
            'payment_type' => lang('Sales.cash', [], 'en'),
            'amount_tendered' => '100',
        ])->assertStatus(200);
        $this->withSession();

        $this->post('/sales/addPayment', [
            'payment_type' => lang('Sales.giftcard', [], 'en'),
            'amount_tendered' => (string) $giftcardNumber,
        ])->assertStatus(200);

        $payments = Services::session()->get('sales_payments');
        $giftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $giftcardNumber;
        $this->assertArrayHasKey($giftcardPaymentType, $payments);
        $this->assertEquals(-200, $payments[$giftcardPaymentType]['payment_amount']);
        $this->withSession();

        $salesCountBefore = Database::connect()->table('sales')->countAllResults();

        $response = $this->post('/sales/complete');

        $response->assertStatus(200);
        $salesCountAfter = Database::connect()->table('sales')->countAllResults();
        $this->assertSame($salesCountBefore, $salesCountAfter);
        $this->assertEqualsWithDelta(100.00, $this->getGiftcardValue($giftcardNumber), 0.001);
    }

    public function testPostComplete_RejectsFractionalGiftcardCreditExceedingReturnTotal(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $giftcardNumber = $this->createGiftcard(100.00);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '100.00', $itemId);
        $cart = $this->session['sales_cart'];
        $cart[1]['quantity'] = '-1';
        $cart[1]['total'] = '-100.00';
        $cart[1]['discounted_total'] = '-100.00';
        $this->withSession(array_merge($this->session, [
            'sale_id' => NEW_ENTRY,
            'sales_mode' => 'return',
            'sales_cart' => $cart,
        ]));

        $this->post('/sales/addPayment', [
            'payment_type' => lang('Sales.cash', [], 'en'),
            'amount_tendered' => '0.99',
        ])->assertStatus(200);
        $this->withSession();

        $this->post('/sales/addPayment', [
            'payment_type' => lang('Sales.giftcard', [], 'en'),
            'amount_tendered' => (string) $giftcardNumber,
        ])->assertStatus(200);

        $payments = Services::session()->get('sales_payments');
        $giftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $giftcardNumber;
        $this->assertArrayHasKey($giftcardPaymentType, $payments);
        $this->assertEqualsWithDelta(-100.99, $payments[$giftcardPaymentType]['payment_amount'], 0.001);
        $this->withSession();

        $salesCountBefore = Database::connect()->table('sales')->countAllResults();

        $response = $this->post('/sales/complete');

        $response->assertStatus(200);
        $salesCountAfter = Database::connect()->table('sales')->countAllResults();
        $this->assertSame($salesCountBefore, $salesCountAfter);
        $this->assertEqualsWithDelta(100.00, $this->getGiftcardValue($giftcardNumber), 0.001);
    }

    public function testPostComplete_AllowsGiftcardCreditWithinReturnTotal(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $giftcardNumber = $this->createGiftcard(100.00);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '100.00', $itemId);
        $cart = $this->session['sales_cart'];
        $cart[1]['quantity'] = '-1';
        $cart[1]['total'] = '-100.00';
        $cart[1]['discounted_total'] = '-100.00';
        $this->withSession(array_merge($this->session, [
            'sale_id' => NEW_ENTRY,
            'sales_mode' => 'return',
            'sales_cart' => $cart,
        ]));

        $this->post('/sales/addPayment', [
            'payment_type' => lang('Sales.giftcard', [], 'en'),
            'amount_tendered' => (string) $giftcardNumber,
        ])->assertStatus(200);

        $payments = Services::session()->get('sales_payments');
        $giftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $giftcardNumber;
        $this->assertArrayHasKey($giftcardPaymentType, $payments);
        $this->assertEquals(-100, $payments[$giftcardPaymentType]['payment_amount']);
        $this->withSession();

        $salesCountBefore = Database::connect()->table('sales')->countAllResults();

        $response = $this->post('/sales/complete');

        $response->assertStatus(200);
        $salesCountAfter = Database::connect()->table('sales')->countAllResults();
        $this->assertSame($salesCountBefore + 1, $salesCountAfter);
        $this->assertEqualsWithDelta(200.00, $this->getGiftcardValue($giftcardNumber), 0.001);
    }

    public function testPostComplete_RejectsFractionalGiftcardCreditWithZeroCurrencyDecimals(): void
    {
        $config = config(OSPOS::class);
        $originalDecimals = $config->settings['currency_decimals'];
        $config->settings['currency_decimals'] = 0;

        try {
            $cashierId = $this->createCashierEmployee();
            $itemId = $this->createTestItem(HAS_NO_STOCK);
            $giftcardNumber = $this->createGiftcard(100.00);
            $this->loginAs($cashierId);
            $this->seedCartLine(1, '100.00', $itemId);
            $cart = $this->session['sales_cart'];
            $cart[1]['quantity'] = '-1';
            $cart[1]['total'] = '-100.00';
            $cart[1]['discounted_total'] = '-100.00';
            $this->withSession(array_merge($this->session, [
                'sale_id' => NEW_ENTRY,
                'sales_mode' => 'return',
                'sales_cart' => $cart,
            ]));

            $this->post('/sales/addPayment', [
                'payment_type' => lang('Sales.cash', [], 'en'),
                'amount_tendered' => '0.99',
            ])->assertStatus(200);
            $this->withSession();

            $this->post('/sales/addPayment', [
                'payment_type' => lang('Sales.giftcard', [], 'en'),
                'amount_tendered' => (string) $giftcardNumber,
            ])->assertStatus(200);

            $payments = Services::session()->get('sales_payments');
            $giftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $giftcardNumber;
            $this->assertArrayHasKey($giftcardPaymentType, $payments);
            $this->assertEqualsWithDelta(-100.99, $payments[$giftcardPaymentType]['payment_amount'], 0.001);
            $this->withSession();

            $salesCountBefore = Database::connect()->table('sales')->countAllResults();

            $response = $this->post('/sales/complete');

            $response->assertStatus(200);
            $salesCountAfter = Database::connect()->table('sales')->countAllResults();
            $this->assertSame($salesCountBefore, $salesCountAfter);
            $this->assertEqualsWithDelta(100.00, $this->getGiftcardValue($giftcardNumber), 0.001);
        } finally {
            $config->settings['currency_decimals'] = $originalDecimals;
        }
    }

    public function testPostComplete_RejectsSubunitGiftcardCreditWithZeroCurrencyDecimals(): void
    {
        $config = config(OSPOS::class);
        $originalDecimals = $config->settings['currency_decimals'];
        $config->settings['currency_decimals'] = 0;

        try {
            $cashierId = $this->createCashierEmployee();
            $itemId = $this->createTestItem(HAS_NO_STOCK);
            $firstGiftcardNumber = $this->createGiftcard(100.00);
            $secondGiftcardNumber = $this->createGiftcard(100.00);
            $this->loginAs($cashierId);
            $this->seedCartLine(1, '100.00', $itemId);
            $cart = $this->session['sales_cart'];
            $cart[1]['quantity'] = '-1';
            $cart[1]['total'] = '-100.00';
            $cart[1]['discounted_total'] = '-100.00';
            $this->withSession(array_merge($this->session, [
                'sale_id' => NEW_ENTRY,
                'sales_mode' => 'return',
                'sales_cart' => $cart,
            ]));

            $this->post('/sales/addPayment', [
                'payment_type' => lang('Sales.giftcard', [], 'en'),
                'amount_tendered' => (string) $firstGiftcardNumber,
            ])->assertStatus(200);
            $this->withSession();

            $this->post('/sales/addPayment', [
                'payment_type' => lang('Sales.cash', [], 'en'),
                'amount_tendered' => '0.50',
            ])->assertStatus(200);
            $this->withSession();

            $this->post('/sales/addPayment', [
                'payment_type' => lang('Sales.giftcard', [], 'en'),
                'amount_tendered' => (string) $secondGiftcardNumber,
            ])->assertStatus(200);

            $payments = Services::session()->get('sales_payments');
            $firstGiftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $firstGiftcardNumber;
            $secondGiftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $secondGiftcardNumber;
            $this->assertArrayHasKey($firstGiftcardPaymentType, $payments);
            $this->assertArrayHasKey($secondGiftcardPaymentType, $payments);
            $this->assertEquals(-100, $payments[$firstGiftcardPaymentType]['payment_amount']);
            $this->assertEqualsWithDelta(-0.50, $payments[$secondGiftcardPaymentType]['payment_amount'], 0.001);
            $this->withSession();

            $salesCountBefore = Database::connect()->table('sales')->countAllResults();

            $response = $this->post('/sales/complete');

            $response->assertStatus(200);
            $salesCountAfter = Database::connect()->table('sales')->countAllResults();
            $this->assertSame($salesCountBefore, $salesCountAfter);
            $this->assertEqualsWithDelta(100.00, $this->getGiftcardValue($firstGiftcardNumber), 0.001);
            $this->assertEqualsWithDelta(100.00, $this->getGiftcardValue($secondGiftcardNumber), 0.001);
        } finally {
            $config->settings['currency_decimals'] = $originalDecimals;
        }
    }

    public function testPostComplete_AcceptsExactGiftcardCreditWithZeroCurrencyDecimals(): void
    {
        $config = config(OSPOS::class);
        $originalDecimals = $config->settings['currency_decimals'];
        $config->settings['currency_decimals'] = 0;

        try {
            $cashierId = $this->createCashierEmployee();
            $itemId = $this->createTestItem(HAS_NO_STOCK);
            $giftcardNumber = $this->createGiftcard(100.00);
            $this->loginAs($cashierId);
            $this->seedCartLine(1, '100.00', $itemId);
            $cart = $this->session['sales_cart'];
            $cart[1]['quantity'] = '-1';
            $cart[1]['total'] = '-100.00';
            $cart[1]['discounted_total'] = '-100.00';
            $this->withSession(array_merge($this->session, [
                'sale_id' => NEW_ENTRY,
                'sales_mode' => 'return',
                'sales_cart' => $cart,
            ]));

            $this->post('/sales/addPayment', [
                'payment_type' => lang('Sales.giftcard', [], 'en'),
                'amount_tendered' => (string) $giftcardNumber,
            ])->assertStatus(200);

            $payments = Services::session()->get('sales_payments');
            $giftcardPaymentType = lang('Sales.giftcard', [], 'en') . ':' . $giftcardNumber;
            $this->assertArrayHasKey($giftcardPaymentType, $payments);
            $this->assertEquals(-100, $payments[$giftcardPaymentType]['payment_amount']);
            $this->withSession();

            $salesCountBefore = Database::connect()->table('sales')->countAllResults();

            $response = $this->post('/sales/complete');

            $response->assertStatus(200);
            $salesCountAfter = Database::connect()->table('sales')->countAllResults();
            $this->assertSame($salesCountBefore + 1, $salesCountAfter);
            $this->assertEqualsWithDelta(200.00, $this->getGiftcardValue($giftcardNumber), 0.001);
        } finally {
            $config->settings['currency_decimals'] = $originalDecimals;
        }
    }

    public function testPostCompleteAllowsZeroPaymentQuoteCompletion(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '100.00', $itemId);
        $this->withSession(array_merge($this->session, ['sale_id' => NEW_ENTRY, 'sales_mode' => 'sale_quote']));

        $salesCountBefore = Database::connect()->table('sales')->countAllResults();

        $response = $this->post('/sales/complete');

        $salesCountAfter = Database::connect()->table('sales')->countAllResults();
        $this->assertSame($salesCountBefore + 1, $salesCountAfter);
        $response->assertDontSee(lang('Sales.amount_due_not_covered'));
    }

    public function testPostCompleteAllowsZeroPaymentInvoiceCompletion(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '100.00', $itemId);
        $this->withSession(array_merge($this->session, ['sale_id' => NEW_ENTRY, 'sales_mode' => 'sale_invoice']));

        $salesCountBefore = Database::connect()->table('sales')->countAllResults();

        $response = $this->post('/sales/complete');

        $salesCountAfter = Database::connect()->table('sales')->countAllResults();
        $this->assertSame($salesCountBefore + 1, $salesCountAfter);
        $response->assertDontSee(lang('Sales.amount_due_not_covered'));
    }

    public function testRegisterEscapesMaliciousTaxName(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem();

        Database::connect()->table('items_taxes')->insert([
            'item_id' => $itemId,
            'name'    => '<svg onload=alert(1)>',
            'percent' => 5,
        ]);

        $this->loginAs($cashierId);
        $this->seedCartLine(1, '5.00', $itemId);

        $response = $this->get('/sales');

        $response->assertStatus(200);
        $body = $response->getBody();
        $this->assertStringNotContainsString('<svg onload', $body);
        $this->assertStringContainsString('&lt;svg', $body);
    }

    public function testPostUnsuspendRejectsNonSuspendedSaleWithoutClearingActiveCart(): void
    {
        $employeeId = $this->createReportsSalesEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $notSuspendedSaleId = $this->createSale($employeeId);
        $this->loginAs($employeeId);
        $this->seedCartLine(1, '1.00', $itemId);
        $this->withSession(array_merge($this->session, ['sale_id' => NEW_ENTRY]));

        $this->post('/sales/unsuspend', [
            'suspended_sale_id' => (string) $notSuspendedSaleId,
        ]);

        $cart = Services::session()->get('sales_cart');
        $this->assertNotEmpty($cart);
        $this->assertArrayHasKey(1, $cart);
        $this->assertSame($itemId, $cart[1]['item_id']);
        $this->assertSame(NEW_ENTRY, Services::session()->get('sale_id'));
    }

    public function testPostUnsuspendReplacesCartForValidSuspendedSale(): void
    {
        $employeeId = $this->createReportsSalesEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $suspendedSaleId = $this->createSuspendedSale($employeeId);
        $this->loginAs($employeeId);
        $this->seedCartLine(1, '1.00', $itemId);

        $this->post('/sales/unsuspend', [
            'suspended_sale_id' => (string) $suspendedSaleId,
        ]);

        $this->assertSame($suspendedSaleId, Services::session()->get('sale_id'));
        $cart = Services::session()->get('sales_cart');
        $this->assertNotEmpty($cart);
        $this->assertNotSame($itemId, array_values($cart)[0]['item_id']);
    }

    public function testPostChangeItemNameRejectsCashierWithoutItemsGrant(): void
    {
        $salesId = $this->createEmployee(
            first_name: 'SellerChc7', last_name: 'User',
            email: 'sellerchc7.' . uniqid() . '@test.com',
            username: 'sellerchc7_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
        $db = Database::connect();
        $db->table('items')->insert([
            'name' => 'TestItemChc7', 'category' => 'Test', 'description' => 'Orig',
            'cost_price' => 1, 'unit_price' => 1, 'item_number' => 'STAND-CHC7',
        ]);
        $itemId = (int) $db->insertID();

        $this->loginAs($salesId);
        $response = $this->post('/sales/changeItemName', [
            'item_id' => $itemId,
            'item_name' => 'RENAMED BY CASHIER',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);

        // Verify master name was not changed
        $itemAfter = $db->table('items')->where('item_id', $itemId)->get()->getRowArray();
        $this->assertSame('TestItemChc7', $itemAfter['name']);
    }

    public function testPostChangeItemNameAcceptsEmployeeWithItemsGrant(): void
    {
        $salesId = $this->createEmployee(
            first_name: 'SellerChc7b', last_name: 'User',
            email: 'sellerchc7b.' . uniqid() . '@test.com',
            username: 'sellerchc7b_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'items', 'menu_group' => 'home'],
            ],
        );
        $db = Database::connect();
        $db->table('items')->insert([
            'name' => 'TestItemChc7b', 'category' => 'Test', 'description' => 'Orig',
            'cost_price' => 1, 'unit_price' => 1, 'item_number' => 'STAND-CHC7B',
        ]);
        $itemId = (int) $db->insertID();

        $this->loginAs($salesId);
        $response = $this->post('/sales/changeItemName', [
            'item_id' => $itemId,
            'item_name' => 'RENAMED BY AUTHORIZED USER',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertTrue($result['success']);

        $itemAfter = $db->table('items')->where('item_id', $itemId)->get()->getRowArray();
        $this->assertSame('RENAMED BY AUTHORIZED USER', $itemAfter['name']);
    }

    public function testPostChangeItemNumberRejectsCashierWithoutItemsGrant(): void
    {
        $salesId = $this->createEmployee(
            first_name: 'SellerChc7c', last_name: 'User',
            email: 'sellerchc7c.' . uniqid() . '@test.com',
            username: 'sellerchc7c_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
        $db = Database::connect();
        $db->table('items')->insert([
            'name' => 'TestItemChc7c', 'category' => 'Test', 'description' => 'Orig',
            'cost_price' => 1, 'unit_price' => 1, 'item_number' => 'STAND-CHC7C',
        ]);
        $itemId = (int) $db->insertID();

        $this->loginAs($salesId);
        $response = $this->post('/sales/changeItemNumber', [
            'item_id' => $itemId,
            'item_number' => 'CHANGED-BARCODE',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);

        $itemAfter = $db->table('items')->where('item_id', $itemId)->get()->getRowArray();
        $this->assertSame('STAND-CHC7C', $itemAfter['item_number']);
    }

    public function testPostChangeItemDescriptionRejectsCashierWithoutItemsGrant(): void
    {
        $salesId = $this->createEmployee(
            first_name: 'SellerChc7d', last_name: 'User',
            email: 'sellerchc7d.' . uniqid() . '@test.com',
            username: 'sellerchc7d_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
        $db = Database::connect();
        $db->table('items')->insert([
            'name' => 'TestItemChc7d', 'category' => 'Test', 'description' => 'Orig desc',
            'cost_price' => 1, 'unit_price' => 1, 'item_number' => 'STAND-CHC7D',
        ]);
        $itemId = (int) $db->insertID();

        $this->loginAs($salesId);
        $response = $this->post('/sales/changeItemDescription', [
            'item_id' => $itemId,
            'item_description' => 'Tampered description',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertFalse($result['success']);

        $itemAfter = $db->table('items')->where('item_id', $itemId)->get()->getRowArray();
        $this->assertSame('Orig desc', $itemAfter['description']);
    }

    public function testPostSave_RejectsEmployeeIdChangeWithoutEmployeesGrant(): void
    {
        $cashierId = $this->createEmployee(
            first_name: 'CashierXjg7', last_name: 'User',
            email: 'cashierxjg7.' . uniqid() . '@test.com',
            username: 'cashierxjg7_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
        $saleId = $this->createSale($cashierId);
        $db = Database::connect();
        $db->table('sales_payments')->insert([
            'sale_id' => $saleId, 'payment_type' => lang('Sales.cash'),
            'payment_amount' => 10.00, 'cash_refund' => 0, 'cash_adjustment' => 0,
            'employee_id' => $cashierId,
        ]);
        $paymentId = (int) $db->insertID();

        $reportId = $this->createEmployee(
            first_name: 'Reporter', last_name: 'User',
            email: 'reporterxjg7.' . uniqid() . '@test.com',
            username: 'reporterxjg7_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        );
        $this->loginAs($reportId);

        $sale = $db->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
        $date = date('m/d/Y H:i:s', strtotime($sale['sale_time']));

        $response = $this->post("/sales/save/$saleId", [
            'date' => $date, 'employee_id' => (string) $reportId,
            'number_of_payments' => '1',
            'payment_id_0' => (string) $paymentId,
            'payment_type_0' => lang('Sales.cash'),
            'payment_amount_0' => '1.00',
            'refund_amount_0' => '0.00',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertTrue($result['success']);

        $saleAfter = $db->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
        $this->assertEquals((int) $cashierId, (int) $saleAfter['employee_id']);

        $paymentAfter = $db->table('sales_payments')->where('payment_id', $paymentId)->get()->getRowArray();
        $this->assertSame('10.00', $paymentAfter['payment_amount']);
    }

    public function testPostSave_AcceptsEmployeeIdChangeWithEmployeesGrant(): void
    {
        $cashierId = $this->createEmployee(
            first_name: 'CashierXjg7b', last_name: 'User',
            email: 'cashierxjg7b.' . uniqid() . '@test.com',
            username: 'cashierxjg7b_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
            ],
        );
        $saleId = $this->createSale($cashierId);
        $db = Database::connect();
        $db->table('sales_payments')->insert([
            'sale_id' => $saleId, 'payment_type' => lang('Sales.cash'),
            'payment_amount' => 10.00, 'cash_refund' => 0, 'cash_adjustment' => 0,
            'employee_id' => $cashierId,
        ]);
        $paymentId = (int) $db->insertID();

        $managerId = $this->createEmployee(
            first_name: 'Manager', last_name: 'User',
            email: 'managerxjg7.' . uniqid() . '@test.com',
            username: 'managerxjg7_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
                ['permission_id' => 'employees', 'menu_group' => 'home'],
            ],
        );
        $this->loginAs($managerId);

        $sale = $db->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
        $date = date('m/d/Y H:i:s', strtotime($sale['sale_time']));

        $response = $this->post("/sales/save/$saleId", [
            'date' => $date, 'employee_id' => (string) $managerId,
            'number_of_payments' => '1',
            'payment_id_0' => (string) $paymentId,
            'payment_type_0' => lang('Sales.cash'),
            'payment_amount_0' => '10.00',
            'refund_amount_0' => '0.00',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertTrue($result['success']);

        $saleAfter = $db->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
        $this->assertEquals((int) $managerId, (int) $saleAfter['employee_id']);
    }

    public function testPostSave_AcceptsNonCashRefundTypeAndKeepsStoredPaymentAndCashRefund(): void
    {
        $managerId = $this->createEmployee(
            first_name: 'ManagerRefund', last_name: 'User',
            email: 'managerrefund.' . uniqid() . '@test.com',
            username: 'managerrefund_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
                ['permission_id' => 'employees', 'menu_group' => 'home'],
            ],
        );
        $saleId = $this->createSale($managerId);
        $db = Database::connect();
        $db->table('sales_payments')->insert([
            'sale_id' => $saleId, 'payment_type' => lang('Sales.cash'),
            'payment_amount' => 100.00, 'cash_refund' => 20.00, 'cash_adjustment' => 0,
            'employee_id' => $managerId,
        ]);
        $paymentId = (int) $db->insertID();

        $this->loginAs($managerId);

        $sale = $db->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
        $date = date('m/d/Y H:i:s', strtotime($sale['sale_time']));

        $response = $this->post("/sales/save/$saleId", [
            'date' => $date, 'employee_id' => (string) $managerId,
            'number_of_payments' => '1',
            'payment_id_0' => (string) $paymentId,
            'payment_type_0' => lang('Sales.cash'),
            'payment_amount_0' => '100.00',
            'refund_type_0' => lang('Sales.check'),
            'refund_amount_0' => '20.00',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertTrue($result['success']);

        $paymentAfter = $db->table('sales_payments')->where('payment_id', $paymentId)->get()->getRowArray();
        $this->assertEqualsWithDelta(100.00, (float) $paymentAfter['payment_amount'], 0.001);
        $this->assertEqualsWithDelta(20.00, (float) $paymentAfter['cash_refund'], 0.001);
        $this->assertSame(lang('Sales.cash'), $paymentAfter['payment_type']);
    }

    public function testPostSave_AcceptsNewPaymentAndRecordsRefundForOverpaymentIncludingStoredPayment(): void
    {
        $managerId = $this->createEmployee(
            first_name: 'ManagerOverpay', last_name: 'User',
            email: 'manageroverpay.' . uniqid() . '@test.com',
            username: 'manageroverpay_' . uniqid(),
            grants: [
                ['permission_id' => 'sales', 'menu_group' => 'home'],
                ['permission_id' => 'sales_stock', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
                ['permission_id' => 'employees', 'menu_group' => 'home'],
            ],
        );
        $saleId = $this->createSale($managerId);
        $db = Database::connect();
        // createSale() yields one item at unit price 1; quantity 100 makes the sale total 100.00.
        $db->table('sales_items')->where('sale_id', $saleId)->update(['quantity_purchased' => 100]);
        $db->table('sales_payments')->insert([
            'sale_id' => $saleId, 'payment_type' => lang('Sales.cash'),
            'payment_amount' => 60.00, 'cash_refund' => 0, 'cash_adjustment' => 0,
            'employee_id' => $managerId,
        ]);
        $storedPaymentId = (int) $db->insertID();

        $this->loginAs($managerId);

        $sale = $db->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
        $date = date('m/d/Y H:i:s', strtotime($sale['sale_time']));

        $response = $this->post("/sales/save/$saleId", [
            'date' => $date, 'employee_id' => (string) $managerId,
            'number_of_payments' => '1',
            'payment_id_0' => (string) $storedPaymentId,
            'payment_type_0' => lang('Sales.cash'),
            'payment_amount_0' => '60.00',
            'refund_amount_0' => '0.00',
            'payment_type_new' => lang('Sales.cash'),
            'payment_amount_new' => '50.00',
        ]);

        $response->assertStatus(200);
        $result = json_decode($response->getJSON(), true);
        $this->assertTrue($result['success']);

        $payments = $db->table('sales_payments')->where('sale_id', $saleId)
            ->orderBy('payment_id', 'ASC')->get()->getResultArray();
        $this->assertCount(2, $payments);

        $this->assertEqualsWithDelta(60.00, (float) $payments[0]['payment_amount'], 0.001);
        $this->assertEqualsWithDelta(0.00, (float) $payments[0]['cash_refund'], 0.001);

        $this->assertEqualsWithDelta(50.00, (float) $payments[1]['payment_amount'], 0.001);
        $this->assertEqualsWithDelta(10.00, (float) $payments[1]['cash_refund'], 0.001);
    }

    /**
     * Test that POST endpoints work correctly after CSRF fix.
     */
    public function testPostDeletePayment_AcceptsPostRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        // Create a payment first
        $paymentId = base64url_encode('test_payment_123');
        
        $response = $this->post('/sales/deletePayment/' . $paymentId);

        $this->assertTrue(
            in_array($response->response()->getStatusCode(), [200, 302], true),
            'POST /sales/deletePayment should be accepted (200 or 302), got ' . $response->response()->getStatusCode()
        );
    }

    public function testPostDeleteItem_AcceptsPostRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        // Seed a complete cart line in the session (mirrors Sale_lib::add_item shape)
        $this->seedCartLine(1, '10.0', 1);

        $response = $this->post('/sales/deleteItem/1');

        $this->assertTrue(
            in_array($response->response()->getStatusCode(), [200, 302], true),
            'POST /sales/deleteItem should be accepted (200 or 302), got ' . $response->response()->getStatusCode()
        );
    }

    public function testPostRemoveCustomer_AcceptsPostRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $response = $this->post('/sales/removeCustomer');

        $this->assertTrue(
            in_array($response->response()->getStatusCode(), [200, 302], true),
            'POST /sales/removeCustomer should be accepted (200 or 302), got ' . $response->response()->getStatusCode()
        );
    }

    public function testPostDiscardSuspendedSale_AcceptsPostRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $suspendedSaleId = $this->createSuspendedSale($cashierId);
        $saleModel = model(\App\Models\Sale::class);
    
        $this->assertSame(SUSPENDED, $saleModel->getSaleStatus($suspendedSaleId));
    
        $this->loginAs($cashierId);
        $this->withSession(array_merge($this->session, [
            'suspended_id' => $suspendedSaleId,
        ]));
    
        $response = $this->post('/sales/discardSuspendedSale');
    
        $this->assertTrue(
            in_array($response->response()->getStatusCode(), [200, 302], true),
            'POST /sales/discardSuspendedSale should be accepted (200 or 302), got '
                . $response->response()->getStatusCode()
        );
        $this->assertSame(CANCELED, $saleModel->getSaleStatus($suspendedSaleId));
    }

    /**
     * Test that GET endpoints are no longer accessible (CSRF protection).
     */
    public function testGetDeletePayment_RejectsGetRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        $paymentId = base64url_encode('test_payment_123');
        
        try {
            $response = $this->get('/sales/deletePayment/' . $paymentId);
            $this->fail('GET request should be blocked but succeeded');
        } catch (PageNotFoundException $e) {
            $this->assertTrue(true);
        }
    }

    public function testGetDeleteItem_RejectsGetRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        try {
            $response = $this->get('/sales/deleteItem/1');
            $this->fail('GET request should be blocked but succeeded');
        } catch (PageNotFoundException $e) {
            $this->assertTrue(true);
        }
    }

    public function testGetRemoveCustomer_RejectsGetRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        try {
            $response = $this->get('/sales/removeCustomer');
            $this->fail('GET request should be blocked but succeeded');
        } catch (PageNotFoundException $e) {
            $this->assertTrue(true);
        }
    }

    public function testGetDiscardSuspendedSale_RejectsGetRequest(): void
    {
        $cashierId = $this->createCashierEmployee();
        $saleId = $this->createSale($cashierId);
        $this->loginAs($cashierId);

        try {
            $response = $this->get('/sales/discardSuspendedSale');
            $this->fail('GET request should be blocked but succeeded');
        } catch (PageNotFoundException $e) {
            $this->assertTrue(true);
        }
    }

    public function testPostComplete_KeepsOriginalInvoiceNumberWhenReturningSale(): void
    {
        $cashierId = $this->createCashierEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $invoiceNumber = '88001';
        $this->loginAs($cashierId);
        $this->seedCartLine(1, '5.00', $itemId);
        $this->withSession(array_merge($this->session, [
            'sale_id' => NEW_ENTRY,
            'sales_mode' => 'sale_invoice',
            'sales_invoice_number' => $invoiceNumber,
        ]));

        $this->post('/sales/complete')->assertStatus(200);
        $this->withSession();

        $original = Database::connect()->table('sales')->where('invoice_number', $invoiceNumber)->get()->getRowArray();
        $this->assertNotNull($original);
        $originalSaleId = (int) $original['sale_id'];

        $this->post('/sales/changeMode', ['mode' => 'return'])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/add', ['item' => 'POS ' . $originalSaleId])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/addPayment', [
            'payment_type' => lang('Sales.cash', [], 'en'),
            'amount_tendered' => '-5',
        ])->assertStatus(200);
        $this->withSession();
        $db = Database::connect();
        $salesCountBeforeReturn = $db->table('sales')->countAll();
        $this->post('/sales/complete')->assertStatus(200);

        $this->assertSame($salesCountBeforeReturn + 1, $db->table('sales')->countAll());
        $originalAfter = $db->table('sales')->where('sale_id', $originalSaleId)->get()->getRowArray();
        $this->assertSame($invoiceNumber, (string) $originalAfter['invoice_number']);
        $this->assertSame(1, $db->table('sales')->where('invoice_number', $invoiceNumber)->countAllResults());
    }

    public function testPostChangeMode_EmptiesCartWhenReturnModeStartsOrEnds(): void
    {
        $this->loginAs($this->createCashierEmployee());

        foreach ([['sale', 'return'], ['return', 'sale']] as [$from, $to]) {
            $this->seedCartLine(1, '5.00', $this->createTestItem(HAS_NO_STOCK));
            $this->withSession(array_merge($this->session, ['sale_id' => 77, 'sales_mode' => $from, 'sales_customer' => 1]));

            $this->post('/sales/changeMode', ['mode' => $to])->assertStatus(200);

            $this->assertEmpty(session('sales_cart'));
            $this->assertSame(NEW_ENTRY, (int) session('sale_id'));
            $this->assertSame($to, session('sales_mode'));
        }
    }

    public function testPostChangeMode_LeavesOccupiedTableToDroppedOrder(): void
    {
        $config = config(OSPOS::class);
        $original = $config->settings['dinner_table_enable'] ?? '0';
        $config->settings['dinner_table_enable'] = '1';
        $db = Database::connect();
        $db->table('dinner_tables')->insert(['name' => 'T' . bin2hex(random_bytes(4)), 'status' => 1, 'deleted' => 0]);
        $tableId = (int) $db->insertID();

        try {
            $this->loginAs($this->createCashierEmployee());
            $this->withSession(array_merge($this->session, ['sales_mode' => 'sale', 'dinner_table' => $tableId]));

            $this->post('/sales/changeMode', ['mode' => 'return', 'dinner_table' => (string) $tableId])->assertStatus(200);

            $this->assertNotSame($tableId, (int) session('dinner_table'));
            $this->assertSame('1', (string) $db->table('dinner_tables')->where('dinner_table_id', $tableId)->get()->getRow()->status);
        } finally {
            $config->settings['dinner_table_enable'] = $original;
        }
    }

    public function testPostChangeMode_KeepsCartWhenQuoteBecomesSale(): void
    {
        $this->loginAs($this->createCashierEmployee());
        $this->seedCartLine(1, '5.00', $this->createTestItem(HAS_NO_STOCK));
        $this->withSession(array_merge($this->session, ['sale_id' => 77, 'sales_mode' => 'sale_quote']));

        $this->post('/sales/changeMode', ['mode' => 'sale'])->assertStatus(200);

        $this->assertCount(1, session('sales_cart'));
        $this->assertSame(77, (int) session('sale_id'));
    }

    /**
     * Completed sale of 2 stocked items at 5.00 with stock 8 left, paid 6.00 in cash and 4.00 due.
     */
    private function createPaidSale(int $employeeId, string $saleTime = '2026-01-10 09:15:30', int $locationId = 1): array
    {
        $db = Database::connect();
        $itemId = $this->createTestItem();
        $db->table('item_quantities')->where(['item_id' => $itemId, 'location_id' => $locationId])->delete();
        $db->table('item_quantities')->insert(['item_id' => $itemId, 'location_id' => $locationId, 'quantity' => 8]);
        $db->table('sales')->insert(['sale_time' => $saleTime, 'employee_id' => $employeeId, 'comment' => 'first', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();
        $db->table('sales_items')->insert(['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 3, 'quantity_purchased' => 2, 'item_cost_price' => '0.75', 'item_unit_price' => '5.00', 'item_location' => $locationId]);

        return [
            'saleId' => $saleId,
            'itemId' => $itemId,
            'cashId' => $this->createSalePayment($saleId, $employeeId, lang('Sales.cash'), 6.00),
            'dueId'  => $this->createSalePayment($saleId, $employeeId, lang('Sales.due'), 4.00),
        ];
    }

    private function startSaleEdit(int $saleId): void
    {
        $this->post("/sales/edit/$saleId")->assertStatus(200);
        $this->withSession();
        $this->assertTrue(Services::session()->get('sales_edit_completed'));
    }

    private function changeQuantity(int $line, string $quantity, int $keptPayments = 2, string $price = '5.00'): void
    {
        $this->post("/sales/editItem/$line", ['price' => $price, 'quantity' => $quantity, 'discount' => '0', 'discount_type' => (string) FIXED, 'description' => '', 'serialnumber' => '', 'location' => '1'])->assertStatus(200);
        $this->withSession();
        $this->assertCount($keptPayments, Services::session()->get('sales_payments'));
    }

    private function sale(int $saleId): array
    {
        return Database::connect()->table('sales')->where('sale_id', $saleId)->get()->getRowArray();
    }

    /**
     * Turns a paid sale into two returned units of 5.00 with one refund.
     */
    private function createCompletedReturn(int $employeeId, string $refundType, int $saleType = SALE_TYPE_RETURN): array
    {
        $db = Database::connect();
        $sale = $this->createPaidSale($employeeId);
        $db->table('sales')->where('sale_id', $sale['saleId'])->update(['sale_type' => $saleType]);
        $db->table('sales_items')->where('sale_id', $sale['saleId'])->update(['quantity_purchased' => -2]);
        $db->table('sales_payments')->where('payment_id', $sale['dueId'])->delete();
        $db->table('sales_payments')->where('payment_id', $sale['cashId'])->update(['payment_type' => $refundType, 'payment_amount' => -10]);

        return $sale;
    }

    private function salePayments(int $saleId): array
    {
        return Database::connect()->table('sales_payments')->where('sale_id', $saleId)->orderBy('payment_id')->get()->getResultArray();
    }

    public function testPostComplete_EditKeepsExistingPayments(): void
    {
        $cashierId = $this->createReportsSalesEmployee();
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($cashierId);
        $paymentsBefore = $this->salePayments($sale['saleId']);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/complete')->assertStatus(200);

        $db = Database::connect();
        $saved = $db->table('sales')->where('sale_id', $sale['saleId'])->get()->getRowArray();
        $line = $db->table('sales_items')->where('sale_id', $sale['saleId'])->get()->getResultArray();
        $this->assertSame($paymentsBefore, $this->salePayments($sale['saleId']));
        $this->assertSame('2026-01-10 09:15:30', $saved['sale_time']);
        $this->assertSame($cashierId, (int) $saved['employee_id']);
        $this->assertSame(COMPLETED, (int) $saved['sale_status']);
        $this->assertCount(1, $line);
        $this->assertSame(3, (int) $line[0]['line']);
        $this->assertEqualsWithDelta(0.75, (float) $line[0]['item_cost_price'], 0.001);
        $this->assertEqualsWithDelta(8.0, $this->getItemQuantity($sale['itemId'], 1), 0.001);
        $this->assertSame(0, $db->table('inventory')->where('trans_comment', 'POS ' . $sale['saleId'])->countAllResults());
        $this->assertNull(Services::session()->get('sales_edit_completed'));
    }

    public function testPostComplete_EditKeepsPaymentsOfSaleWithFixedLineDiscount(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_items')->where('sale_id', $sale['saleId'])->update(['item_unit_price' => '7.00', 'discount' => '4.00', 'discount_type' => FIXED]);
        $paymentsBefore = $this->salePayments($sale['saleId']);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/complete')->assertStatus(200);

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $this->assertSame($paymentsBefore, $this->salePayments($sale['saleId']));
    }

    public function testPostAdd_ReturnGivesBackPriceAfterFixedLineDiscount(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_items')->where('sale_id', $sale['saleId'])->update(['item_unit_price' => '7.00', 'discount' => '4.00', 'discount_type' => FIXED]);
        $this->loginAs($supervisorId);
        $this->withSession(array_merge($this->session, ['sales_mode' => 'return']));

        $this->post('/sales/add', ['item' => 'POS ' . $sale['saleId']])->assertStatus(200);

        $this->assertSame([-10.0], array_values(array_map('floatval', array_column(Services::session()->get('sales_cart'), 'discounted_total'))));
    }

    public function testPostAdd_SpreadsFixedKitDiscountOverLineTotals(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $db = Database::connect();
        $firstId = $this->createTestItem();
        $secondId = $this->createTestItem();
        $db->table('items')->whereIn('item_id', [$firstId, $secondId])->update(['unit_price' => '10.00']);
        $db->table('item_kits')->insert(['name' => 'Kit ' . uniqid(), 'description' => '', 'kit_discount' => '35.00', 'kit_discount_type' => FIXED, 'price_option' => PRICE_OPTION_ALL, 'print_option' => PRINT_ALL]);
        $kitId = (int) $db->insertID();
        $db->table('item_kit_items')->insertBatch([
            ['item_kit_id' => $kitId, 'item_id' => $firstId, 'quantity' => 3, 'kit_sequence' => 1],
            ['item_kit_id' => $kitId, 'item_id' => $secondId, 'quantity' => 2, 'kit_sequence' => 2],
        ]);
        $this->loginAs($supervisorId);

        $this->post('/sales/add', ['item' => 'KIT ' . $kitId])->assertStatus(200);

        $this->assertSame([0.0, 15.0], array_values(array_map('floatval', array_column(Services::session()->get('sales_cart'), 'discounted_total'))));
    }

    public function testPostComplete_EditAddsPaymentAndMovesOnlyStockDifference(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->changeQuantity(3, '3');
        $this->post('/sales/addPayment', ['payment_type' => lang('Sales.cash'), 'amount_tendered' => '5'])->assertStatus(200);
        $this->withSession();

        $this->post('/sales/complete')->assertStatus(200);

        $payments = $this->salePayments($sale['saleId']);
        $this->assertSame([$sale['cashId'], $sale['dueId']], array_map('intval', array_slice(array_column($payments, 'payment_id'), 0, 2)));
        $this->assertSame([6.0, 4.0, 5.0], array_map('floatval', array_column($payments, 'payment_amount')));
        $this->assertEqualsWithDelta(7.0, $this->getItemQuantity($sale['itemId'], 1), 0.001);
        $movements = Database::connect()->table('inventory')->where('trans_comment', 'POS ' . $sale['saleId'])->get()->getResultArray();
        $this->assertSame([-1.0], array_map('floatval', array_column($movements, 'trans_inventory')));
    }

    public function testPostComplete_EditLowersDueBeforeGivingMoneyBack(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->changeQuantity(3, '1');

        $this->post('/sales/complete')->assertStatus(200);

        $payments = $this->salePayments($sale['saleId']);
        $net = array_sum(array_column($payments, 'payment_amount')) - array_sum(array_column($payments, 'cash_refund'));
        $this->assertNotContains(lang('Sales.due'), array_column($payments, 'payment_type'));
        $this->assertEqualsWithDelta(6.0, (float) $payments[0]['payment_amount'], 0.001);
        $this->assertEqualsWithDelta(5.0, $net, 0.001);
        $this->assertEqualsWithDelta(9.0, $this->getItemQuantity($sale['itemId'], 1), 0.001);
    }

    public function testPostComplete_EditRemovesOnlyThePaymentTakenOff(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/deletePayment/' . base64url_encode(lang('Sales.due') . '~' . $sale['dueId']))->assertStatus(200);
        $this->withSession();
        $this->assertCount(2, $this->salePayments($sale['saleId']));

        $this->post('/sales/complete')->assertSee(lang('Sales.amount_due_not_covered'));
        $this->withSession();
        $this->assertCount(2, $this->salePayments($sale['saleId']));

        $this->post('/sales/addPayment', ['payment_type' => lang('Sales.cash'), 'amount_tendered' => '4'])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/complete')->assertStatus(200);

        $payments = $this->salePayments($sale['saleId']);
        $this->assertSame($sale['cashId'], (int) $payments[0]['payment_id']);
        $this->assertSame([lang('Sales.cash'), lang('Sales.cash')], array_column($payments, 'payment_type'));
    }

    public function testPostComplete_EditReturnsRemovedGiftcardPaymentOnce(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $giftcardNumber = $this->createGiftcard(20.00);
        $type = lang('Sales.giftcard') . ':' . $giftcardNumber;
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => $type]);
        $this->loginAs($supervisorId);

        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/complete')->assertStatus(200);
        $this->withSession();
        $this->assertEqualsWithDelta(20.0, $this->getGiftcardValue($giftcardNumber), 0.001);

        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/deletePayment/' . base64url_encode($type . '~' . $sale['dueId']))->assertStatus(200);
        $this->withSession();
        $this->post('/sales/addPayment', ['payment_type' => lang('Sales.cash'), 'amount_tendered' => '4'])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/complete')->assertStatus(200);

        $this->assertEqualsWithDelta(24.0, $this->getGiftcardValue($giftcardNumber), 0.001);
    }

    public function testPostComplete_EditRollsBackWhenGiftcardIsTooLow(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $giftcardNumber = $this->createGiftcard(1.00);
        $type = lang('Sales.giftcard') . ':' . $giftcardNumber;
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->changeQuantity(3, '3');
        $this->withSession(array_merge($this->session, [
            'sales_payments' => Services::session()->get('sales_payments') + [$type => ['payment_type' => $type, 'payment_amount' => '5.00', 'cash_refund' => 0, 'cash_adjustment' => 0, 'reference_code' => null]],
        ]));

        $this->post('/sales/complete')->assertSee(lang('Sales.insufficient_giftcard_balance'));

        $line = Database::connect()->table('sales_items')->where('sale_id', $sale['saleId'])->get()->getRowArray();
        $this->assertEqualsWithDelta(2.0, (float) $line['quantity_purchased'], 0.001);
        $this->assertCount(2, $this->salePayments($sale['saleId']));
        $this->assertEqualsWithDelta(8.0, $this->getItemQuantity($sale['itemId'], 1), 0.001);
        $this->assertTrue(Services::session()->get('sales_edit_completed'));
    }

    public function testPostComplete_EditRejectsSaleChangedMeanwhile(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_amount' => 1.00]);
        $this->createSalePayment($sale['saleId'], $supervisorId, lang('Sales.cash'), 3.00);

        $this->post('/sales/complete')->assertSee(lang('Sales.sale_changed'));

        $this->assertSame([6.0, 1.0, 3.0], array_map('floatval', array_column($this->salePayments($sale['saleId']), 'payment_amount')));
    }

    public function testPostComplete_EditRejectsSameTotalChangeMadeMeanwhile(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->update(['comment' => 'corrected by someone else']);

        $this->post('/sales/complete')->assertSee(lang('Sales.sale_changed'));

        $this->assertSame('corrected by someone else', $this->sale($sale['saleId'])['comment']);
    }

    public function testPostComplete_EditOfReturnLowersDueCredit(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createCompletedReturn($supervisorId, lang('Sales.due'));
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->changeQuantity(3, '-1', 1);

        $this->post('/sales/complete')->assertStatus(200);

        $payments = $this->salePayments($sale['saleId']);
        $this->assertCount(1, $payments);
        $this->assertEqualsWithDelta(-5.0, (float) $payments[0]['payment_amount'], 0.001);
        $this->assertSame(SALE_TYPE_RETURN, (int) $this->sale($sale['saleId'])['sale_type']);
        $this->assertEqualsWithDelta(7.0, $this->getItemQuantity($sale['itemId'], 1), 0.001);
    }

    public function testPostComplete_EditOfReturnRejectsRefundAboveReturnTotal(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createCompletedReturn($supervisorId, lang('Sales.cash'));
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->changeQuantity(3, '-1', 1);

        $this->post('/sales/complete')->assertSee(lang('Sales.refund_exceeds_return'));

        $line = Database::connect()->table('sales_items')->where('sale_id', $sale['saleId'])->get()->getRowArray();
        $this->assertEqualsWithDelta(-2.0, (float) $line['quantity_purchased'], 0.001);
        $this->assertEqualsWithDelta(-10.0, (float) $this->salePayments($sale['saleId'])[0]['payment_amount'], 0.001);
    }

    public function testPostComplete_EditAcceptsPosSaleWithNegativeTotal(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createCompletedReturn($supervisorId, lang('Sales.cash'), SALE_TYPE_POS);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/setComment', ['comment' => 'corrected'])->assertStatus(200);
        $this->withSession();

        $this->post('/sales/complete')->assertStatus(200);

        $saved = $this->sale($sale['saleId']);
        $this->assertSame('corrected', $saved['comment']);
        $this->assertSame(SALE_TYPE_POS, (int) $saved['sale_type']);
    }

    public function testPostComplete_EditOfNegativePosSaleAcceptsGiftcardCredit(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createCompletedReturn($supervisorId, lang('Sales.cash'), SALE_TYPE_POS);
        $giftcardNumber = $this->createGiftcard(20.00);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/deletePayment/' . base64url_encode(lang('Sales.cash') . '~' . $sale['cashId']))->assertStatus(200);
        $this->withSession();
        $this->post('/sales/addPayment', ['payment_type' => lang('Sales.giftcard'), 'amount_tendered' => (string) $giftcardNumber])->assertStatus(200);
        $this->withSession();

        $this->post('/sales/complete')->assertStatus(200);

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $this->assertEqualsWithDelta(30.0, $this->getGiftcardValue($giftcardNumber), 0.001);
    }

    public function testPostRemoveCustomer_KeepsNumbersOfEditedInvoice(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales')->where('invoice_number', '0')->update(['invoice_number' => null]);
        Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->update(['sale_type' => SALE_TYPE_INVOICE, 'invoice_number' => '0', 'quote_number' => 'Q7']);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/removeCustomer')->assertStatus(200);
        $this->withSession();

        $this->post('/sales/complete')->assertStatus(200);

        $saved = $this->sale($sale['saleId']);
        $this->assertSame('0', $saved['invoice_number']);
        $this->assertSame('Q7', $saved['quote_number']);
        $this->assertNull(Services::session()->get('sales_edit_completed'));
    }

    public function testPostRemoveCustomer_RemovesStoredRewardPaymentOfEditedSale(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => lang('Sales.rewards')]);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/removeCustomer')->assertStatus(200);

        $this->withSession();
        $this->assertSame([lang('Sales.cash')], array_values(array_column(Services::session()->get('sales_payments'), 'payment_type')));
    }

    public function testPostComplete_EditKeepsTaxRateOfSale(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $db = Database::connect();
        $db->table('sales_items_taxes')->insert(['sale_id' => $sale['saleId'], 'item_id' => $sale['itemId'], 'line' => 3, 'name' => 'VAT', 'percent' => '10.0000', 'item_tax_amount' => '1.00']);
        $db->table('items_taxes')->insert(['item_id' => $sale['itemId'], 'name' => 'VAT', 'percent' => '25.000']);
        $this->createSalePayment($sale['saleId'], $supervisorId, lang('Sales.cash'), 1.00);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/complete')->assertStatus(200);

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $taxes = $db->table('sales_items_taxes')->where('sale_id', $sale['saleId'])->get()->getResultArray();
        $this->assertSame([10.0], array_map('floatval', array_column($taxes, 'percent')));
        $this->assertSame([0.0, 0.0, 0.0], array_map('floatval', array_column($this->salePayments($sale['saleId']), 'cash_refund')));
    }

    public function testPostComplete_EditRecalculatesCashRounding(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $db = Database::connect();
        $db->table('sales_items')->where('sale_id', $sale['saleId'])->update(['item_unit_price' => '5.01']);
        $db->table('sales_payments')->where('payment_id', $sale['cashId'])->update(['payment_amount' => '10.00']);
        $db->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => lang('Sales.cash_adjustment'), 'payment_amount' => '-0.02', 'cash_adjustment' => CASH_ADJUSTMENT_TRUE]);
        $this->loginAs($supervisorId);
        $settings = config(OSPOS::class)->settings;
        config(OSPOS::class)->settings = ['cash_decimals' => '1', 'cash_rounding_code' => '1'] + $settings;

        try {
            $this->startSaleEdit($sale['saleId']);
            $this->changeQuantity(3, '4', 2, '5.01');
            $this->post('/sales/addPayment', ['payment_type' => lang('Sales.cash'), 'amount_tendered' => '10'])->assertStatus(200);
            $this->withSession();
            $this->post('/sales/complete')->assertStatus(200);
        } finally {
            config(OSPOS::class)->settings = $settings;
        }

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $adjustments = array_filter($this->salePayments($sale['saleId']), static fn (array $payment): bool => (int) $payment['cash_adjustment'] === CASH_ADJUSTMENT_TRUE);
        $this->assertSame([-0.04], array_values(array_map('floatval', array_column($adjustments, 'payment_amount'))));
    }

    public function testPostSave_KeepsRefundWithoutPaymentAmount(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => lang('Sales.cash'), 'payment_amount' => 0, 'cash_refund' => '1.00']);

        $this->assertTrue((bool) model(Sale::class)->update($sale['saleId'], [
            'comment'  => 'second',
            'payments' => [[
                'payment_id'      => $sale['dueId'],
                'payment_type'    => lang('Sales.cash'),
                'payment_amount'  => '0.00',
                'cash_refund'     => '1.00',
                'cash_adjustment' => 0,
                'employee_id'     => $supervisorId,
            ]],
        ]));

        $this->assertSame([0.0, 1.0], array_map('floatval', array_column($this->salePayments($sale['saleId']), 'cash_refund')));
    }

    public function testPostAddPayment_OrderDiscountLowersDueAndIsStored(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/addPayment', ['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'amount_tendered' => '15', 'order_discount_type' => (string) PERCENT])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/complete')->assertStatus(200);

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $payments = $this->salePayments($sale['saleId']);
        $this->assertSame([6.0, 2.5, 1.5], array_map('floatval', array_column($payments, 'payment_amount')));
        $this->assertSame('Discount', $payments[2]['payment_type']);
        $this->assertSame([0.0, 0.0, 0.0], array_map('floatval', array_column($payments, 'cash_refund')));

        $this->withSession();
        $this->startSaleEdit($sale['saleId']);
        $this->assertCount(3, Services::session()->get('sales_payments'));
    }

    public function testPostAddPayment_RejectsOrderDiscountAboveAmountDue(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/addPayment', ['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'amount_tendered' => '4.01'])->assertSee(lang('Sales.bill_discount_exceeds_due'));
        $this->withSession();
        $this->post('/sales/addPayment', ['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'amount_tendered' => '101', 'order_discount_type' => (string) PERCENT])->assertSee(lang('Sales.discount_percent_exceeds_100'));

        $this->assertCount(2, Services::session()->get('sales_payments'));
    }

    public function testPostAddPayment_OrderDiscountClearsDueOfUnroundedTotal(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $db = Database::connect();
        $db->table('sales_items')->where('sale_id', $sale['saleId'])->update(['quantity_purchased' => '1.252', 'item_unit_price' => '2.00']);
        $db->table('sales_payments')->where('payment_id', $sale['cashId'])->delete();
        $db->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_amount' => '2.50']);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/addPayment', ['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'amount_tendered' => '100', 'order_discount_type' => (string) PERCENT])->assertStatus(200);

        $this->assertSame([PAYMENT_TYPE_ORDER_DISCOUNT], array_values(array_column(Services::session()->get('sales_payments'), 'payment_type')));
    }

    public function testPostComplete_AcceptsOrderDiscountWithRefundUpToTotal(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $db = Database::connect();
        $db->table('sales_payments')->where('payment_id', $sale['dueId'])->delete();
        $db->table('sales_payments')->where('payment_id', $sale['cashId'])->update(['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'payment_amount' => '12.00', 'cash_refund' => '2.00']);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/complete')->assertDontSee(lang('Sales.bill_discount_exceeds_total'));

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $this->assertSame(10.0, model(Sale::class)->getOrderDiscountTotal($sale['saleId']));
    }

    public function testPostAddPayment_ShowsPaymentTypeWithApostropheOnce(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $body = $this->post('/sales/addPayment', ['payment_type' => "Dépôt d'Espèce", 'amount_tendered' => '1'])->getBody();

        $this->assertStringContainsString('Espèce', html_entity_decode($body));
        $this->assertStringNotContainsString('&amp;#', $body);
    }

    public function testPostComplete_RejectsOrderDiscountAboveTotal(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['cashId'])->update(['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT]);
        $before = $this->salePayments($sale['saleId']);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->changeQuantity(3, '1');

        $this->post('/sales/complete')->assertSee(lang('Sales.bill_discount_exceeds_total'));

        $this->assertSame($before, $this->salePayments($sale['saleId']));
    }

    public function testPostAdd_WarnsWhenReturnedSaleHadOrderDiscount(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT]);
        $this->loginAs($supervisorId);
        $this->withSession(array_merge($this->session, ['sales_mode' => 'return']));

        $this->post('/sales/add', ['item' => 'POS ' . $sale['saleId']])->assertSee('Add a bill discount to this return');
        $this->withSession();
        $this->post('/sales/addPayment', ['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'amount_tendered' => '4'])->assertStatus(200);

        $this->assertSame([-4.0], array_values(array_map('floatval', array_column(Services::session()->get('sales_payments'), 'payment_amount'))));
    }

    public function testGetReceipt_ShowsOrderDiscount(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $db = Database::connect();
        $db->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT, 'payment_amount' => '3.00']);
        $db->table('sales_items')->where('sale_id', $sale['saleId'])->update(['discount' => '1.00', 'discount_type' => FIXED]);
        $this->loginAs($supervisorId);

        $cells = $this->receiptCells($this->get("/sales/receipt/{$sale['saleId']}")->getBody());

        $this->assertContains(['2', to_currency('10.00'), to_currency('1.00'), to_currency('9.00')], array_map(static fn (array $row): array => array_slice($row, 2), $cells));
        $this->assertContains([lang('Sales.product_discount') . ':', to_currency('-1.00')], $cells);
        $this->assertContains([lang('Sales.bill_discount'), to_currency('-3.00')], $cells);
        $this->assertContains([lang('Sales.change_due'), to_currency('0.00')], $cells);
    }

    public function testGetReceipt_RendersWithoutCustomer(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);

        $receipt = $this->get("/sales/receipt/{$sale['saleId']}");
        $receipt->assertStatus(200);
        $receipt->assertSee('receipt_items');
        $receipt->assertDontSee(lang('Sales.closing_balance'));
        $invoice = $this->get("/sales/invoice/{$sale['saleId']}");
        $invoice->assertStatus(200);
        $invoice->assertSee('page-wrap');
    }

    public function testGetReceipt_ShowsCustomerBalancesWhenEnabled(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $customerId = $this->createSaleCustomer('50.00');
        Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->update(['customer_id' => $customerId]);
        $this->loginAs($supervisorId);

        $cells = $this->receiptCells($this->get("/sales/receipt/{$sale['saleId']}")->getBody());
        $this->assertContains([lang('Sales.previous_balance'), to_currency('50.00')], $cells);
        $this->assertContains([lang('Sales.closing_balance'), to_currency('54.00')], $cells);

        config(OSPOS::class)->settings['receipt_show_closing_balance'] = '0';
        $this->resetRequestLeftovers();
        $this->get("/sales/receipt/{$sale['saleId']}")->assertDontSee(lang('Sales.closing_balance'));
    }

    public function testPostComplete_ShowsCustomerBalancesOnReceipt(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $itemId = $this->createTestItem();
        Database::connect()->table('items')->where('item_id', $itemId)->update(['unit_price' => '10.00']);
        $this->loginAs($supervisorId);
        $this->withSession(array_merge($this->session, ['sales_customer' => $this->createSaleCustomer('50.00'), 'sales_mode' => 'sale']));
        $this->post('/sales/add', ['item' => (string) $itemId])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/addPayment', ['payment_type' => lang('Sales.due'), 'amount_tendered' => '10'])->assertStatus(200);
        $this->withSession();

        $cells = $this->receiptCells($this->post('/sales/complete')->getBody());

        $this->assertContains([lang('Sales.previous_balance'), to_currency('50.00')], $cells);
        $this->assertContains([lang('Sales.closing_balance'), to_currency('60.00')], $cells);
    }

    public function testGetIndex_ShowsCustomerBalance(): void
    {
        $customerId = $this->createSaleCustomer('50.00');
        $this->loginAs($this->createReportsSalesEmployee());
        $this->withSession(array_merge($this->session, ['sales_customer' => $customerId]));

        $body = $this->get('/sales')->getBody();

        $this->assertMatchesRegularExpression('/id="customer_balance">.*?' . preg_quote(to_currency('50.00'), '/') . '/s', $body);
    }

    /**
     * @return list<list<string>> Cell texts of each receipt row
     */
    private function receiptCells(string $html): array
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR);
        $rows = [];

        foreach ((new DOMXPath($document))->query('//table[@id="receipt_items"]//tr') as $row) {
            $cells = [];

            foreach ($row->getElementsByTagName('td') as $cell) {
                $cells[] = trim($cell->textContent);
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    private function createSaleCustomer(string $initBalance): int
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'Receipt', 'last_name' => 'Customer', 'phone_number' => '', 'email' => '', 'address_1' => '', 'address_2' => '', 'city' => '', 'state' => '', 'zip' => '', 'country' => '', 'comments' => '']);
        $customerId = (int) $db->insertID();
        $db->table('customers')->insert(['person_id' => $customerId, 'employee_id' => 1, 'init_balance' => $initBalance]);

        return $customerId;
    }

    public function testGetPayments_ShowsPaymentsAndBalance(): void
    {
        [$sale] = $this->createCustomerSale();

        $body = $this->get("/sales/payments/{$sale['saleId']}")->getBody();

        $this->assertStringContainsString('name="amount_tendered" value="4.00"', $body);
        $this->assertSame(1, substr_count($body, 'data-payment-id='));
        $this->assertStringContainsString("data-payment-id=\"{$sale['cashId']}\"", $body);
    }

    public function testGetPayments_ShowsSaleTotalWhenPaymentsDiffer(): void
    {
        [$sale, $supervisorId] = $this->createCustomerSale();
        $this->createSalePayment($sale['saleId'], $supervisorId, lang('Sales.due'), 1.50);

        $body = $this->get("/sales/payments/{$sale['saleId']}")->getBody();

        $this->assertStringContainsString('>' . to_currency('10.00') . '<', $body);
        $this->assertStringContainsString('>' . to_currency('5.50') . '<', $body);
        $this->assertStringNotContainsString(to_currency('11.50'), $body);
    }

    public function testGetPayments_RequiresReportsSalesGrant(): void
    {
        [$sale] = $this->createCustomerSale();
        $this->loginAs($this->createCashierEmployee());

        $this->get("/sales/payments/{$sale['saleId']}")->assertRedirect();
        $this->withSession();
        $this->savePayment($sale['saleId'], '1')['response']->assertStatus(403);
        $this->withSession();
        $this->post("/sales/removePayment/{$sale['saleId']}/{$sale['cashId']}")->assertStatus(403);
        $this->assertSame([6.0, 4.0], $this->paidAmounts($sale['saleId']));
    }

    public function testPostSavePayment_LowersDue(): void
    {
        [$sale, $supervisorId] = $this->createCustomerSale();
        $secondDueId = $this->createSalePayment($sale['saleId'], $supervisorId, lang('Sales.due'), 3.00);

        $this->assertTrue($this->savePayment($sale['saleId'], '5')['json']['success']);
        $this->assertSame([6.0, 2.0, 5.0], $this->paidAmounts($sale['saleId']));
        $this->assertSame([$sale['cashId'], $secondDueId], array_slice(array_map('intval', array_column($this->salePayments($sale['saleId']), 'payment_id')), 0, 2));

        $this->assertTrue($this->savePayment($sale['saleId'], '2', PAYMENT_TYPE_ORDER_DISCOUNT)['json']['success']);
        $payments = $this->salePayments($sale['saleId']);
        $this->assertSame([6.0, 5.0, 2.0], array_map('floatval', array_column($payments, 'payment_amount')));
        $this->assertSame('Discount', $payments[2]['payment_type']);
        $this->assertSame('2026-01-20 08:30:00', $payments[2]['payment_time']);
        $this->assertSame((string) $supervisorId, (string) $payments[2]['employee_id']);
    }

    public function testPostSavePayment_RejectsInvalidPayments(): void
    {
        [$sale] = $this->createCustomerSale();
        $saleId = $sale['saleId'];

        $this->assertSame(lang('Sales.payment_exceeds_balance', ['balance' => to_currency('4.00')]), $this->savePayment($saleId, '4.01')['json']['message']);

        foreach ([['0'], ['-1'], ['abc'], ['1', lang('Sales.due')], ['1', lang('Sales.cash'), 'tomorrow'], ['1', lang('Sales.cash'), null, str_repeat('x', 41)]] as $fields) {
            $this->assertFalse($this->savePayment($saleId, ...$fields)['json']['success']);
        }

        Database::connect()->table('sales')->where('sale_id', $saleId)->update(['sale_status' => SUSPENDED]);
        $this->assertSame(lang('Sales.payment_not_due'), $this->savePayment($saleId, '1')['json']['message']);
        $this->assertSame([6.0, 4.0], $this->paidAmounts($saleId));
        $this->savePayment(999999, '1')['response']->assertStatus(404);
    }

    public function testPostRemovePayment_AddsAmountBackToDue(): void
    {
        [$sale, $supervisorId] = $this->createCustomerSale();
        $saleId = $sale['saleId'];
        Database::connect()->table('sales_payments')->where('payment_id', $sale['cashId'])->update(['payment_amount' => '8.00', 'cash_refund' => '2.00']);

        $this->assertTrue($this->removePayment($saleId, $sale['cashId'])['success']);
        $this->assertSame([10.0], $this->paidAmounts($saleId));

        $this->savePayment($saleId, '10');
        $this->assertTrue($this->removePayment($saleId, (int) $this->salePayments($saleId)[0]['payment_id'])['success']);
        $due = $this->salePayments($saleId)[0];
        $this->assertSame([lang('Sales.due'), 10.0, '2026-01-10 09:15:30'], [$due['payment_type'], (float) $due['payment_amount'], $due['payment_time']]);
    }

    public function testPostRemovePayment_RejectsPaymentsThatMustStay(): void
    {
        [$sale, $supervisorId] = $this->createCustomerSale();
        $saleId = $sale['saleId'];
        $other = $this->createPaidSale($supervisorId);
        $giftcardId = $this->createSalePayment($saleId, $supervisorId, lang('Sales.giftcard') . ':123', 1.00);

        foreach ([$sale['dueId'], $giftcardId, $other['cashId'], 999999] as $paymentId) {
            $this->assertFalse($this->removePayment($saleId, $paymentId)['success']);
        }

        $this->assertSame(lang('Sales.payment_needs_customer'), $this->removePayment($other['saleId'], $other['cashId'])['message']);
        $this->assertSame([6.0, 4.0, 1.0], $this->paidAmounts($saleId));
        $this->assertSame([6.0, 4.0], $this->paidAmounts($other['saleId']));
    }

    /**
     * @return array{array{saleId: int, itemId: int, cashId: int, dueId: int}, int}
     */
    private function createCustomerSale(): array
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->update(['customer_id' => $this->createSaleCustomer('0.00')]);
        $this->loginAs($supervisorId);

        return [$sale, $supervisorId];
    }

    private function savePayment(int $saleId, string $amount, ?string $type = null, ?string $date = null, string $reference = ''): array
    {
        $settings = config(OSPOS::class)->settings;
        $response = $this->post("/sales/savePayment/{$saleId}", [
            'amount_tendered' => $amount,
            'payment_type'    => $type ?? lang('Sales.cash'),
            'payment_date'    => $date ?? date($settings['dateformat'] . ' ' . $settings['timeformat'], strtotime('2026-01-20 08:30:00')),
            'reference'       => $reference,
        ]);
        $this->withSession();

        return ['response' => $response, 'json' => json_decode((string) $response->getJSON(), true)];
    }

    private function removePayment(int $saleId, int $paymentId): array
    {
        $response = $this->post("/sales/removePayment/{$saleId}/{$paymentId}");
        $this->withSession();

        return json_decode((string) $response->getJSON(), true);
    }

    private function paidAmounts(int $saleId): array
    {
        return array_map('floatval', array_column($this->salePayments($saleId), 'payment_amount'));
    }

    public function testGetItemSearch_OffersWholesaleOnlyWhenPriced(): void
    {
        [$wholesaleId, $retailId] = [$this->createPricedItem('10.00', '8.00'), $this->createPricedItem('10.00', '0.00')];
        $db = Database::connect();
        $name = 'Search' . uniqid();
        $db->table('items')->whereIn('item_id', [$wholesaleId, $retailId])->update(['name' => $name]);
        $this->loginAs($this->createReportsSalesEmployee());

        $suggestions = json_decode((string) $this->get('/sales/itemSearch', ['term' => $name])->getJSON(), true);

        $this->assertEqualsCanonicalizing([(string) $wholesaleId, $wholesaleId . 'w', (string) $retailId], array_map('strval', array_column($suggestions, 'value')));
        $this->assertContains($name . ' Wholesale', array_column($suggestions, 'label'));
    }

    public function testPostAdd_KeepsRetailAndWholesaleLinesSeparate(): void
    {
        $itemId = $this->createPricedItem('10.00', '8.00');
        $this->loginAs($this->createReportsSalesEmployee());
        $this->withSession(array_merge($this->session, ['sales_mode' => 'sale']));

        foreach (['w', '', 'w', ''] as $suffix) {
            $this->post('/sales/add', ['item' => $itemId . $suffix])->assertStatus(200);
            $this->withSession();
        }

        $lines = array_values(Services::session()->get('sales_cart'));
        $this->assertSame([[8.0, 2.0], [10.0, 2.0]], array_map(static fn (array $line): array => [(float) $line['price'], (float) $line['quantity']], $lines));
    }

    public function testPostAdd_RejectsMissingWholesalePrice(): void
    {
        $itemId = $this->createPricedItem('10.00', '0.00');
        $this->loginAs($this->createReportsSalesEmployee());

        $this->post('/sales/add', ['item' => $itemId . 'w'])->assertSee(lang('Sales.no_wholesale_price'));
        $this->withSession();
        $this->post('/sales/add', ['item' => '99999999w'])->assertSee(lang('Sales.unable_to_add_item'));

        $this->assertEmpty(Services::session()->get('sales_cart'));
    }

    public function testPostAdd_ReturnsItemAtWholesalePrice(): void
    {
        $itemId = $this->createPricedItem('10.00', '8.00');
        $this->loginAs($this->createReportsSalesEmployee());
        $this->withSession(array_merge($this->session, ['sales_mode' => 'return']));

        $this->post('/sales/add', ['item' => $itemId . 'w'])->assertStatus(200);

        $line = array_values(Services::session()->get('sales_cart'))[0];
        $this->assertSame([$itemId, 8.0, -1.0], [(int) $line['item_id'], (float) $line['price'], (float) $line['quantity']]);
    }

    public function testPostAdd_ReturnsPickedItemWhenSaleHasSameNumber(): void
    {
        $employeeId = $this->createReportsSalesEmployee();
        $itemId = $this->createPricedItem('10.00', '8.00');
        $db = Database::connect();
        $db->table('sales')->where('sale_id', $itemId)->countAllResults() > 0
            || $db->table('sales')->insert(['sale_id' => $itemId, 'sale_time' => '2026-01-10 09:15:30', 'employee_id' => $employeeId, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $this->loginAs($employeeId);
        $this->withSession(array_merge($this->session, ['sales_mode' => 'return']));

        $this->post('/sales/add', ['item' => (string) $itemId])->assertStatus(200);

        $cart = array_values(Services::session()->get('sales_cart'));
        $this->assertCount(1, $cart);
        $this->assertSame([$itemId, 10.0, -1.0], [(int) $cart[0]['item_id'], (float) $cart[0]['price'], (float) $cart[0]['quantity']]);
    }

    public function testPostAdd_ReturnsSaleByPlainNumberWithoutMatchingItem(): void
    {
        $employeeId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($employeeId);
        $db = Database::connect();
        $saleId = $sale['itemId'] + 100000;
        $db->table('sales')->insert(['sale_id' => $saleId, 'sale_time' => '2026-01-10 09:15:30', 'employee_id' => $employeeId, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $db->table('sales_items')->insert(['sale_id' => $saleId, 'item_id' => $sale['itemId'], 'line' => 1, 'quantity_purchased' => 2, 'item_cost_price' => '0.75', 'item_unit_price' => '5.00', 'item_location' => 1]);
        $this->loginAs($employeeId);
        $this->withSession(array_merge($this->session, ['sales_mode' => 'return']));

        $this->post('/sales/add', ['item' => (string) $saleId])->assertStatus(200);

        $this->assertSame([-2.0], array_map(floatval(...), array_column(array_values(Services::session()->get('sales_cart')), 'quantity')));
    }

    public function testPostAdd_SellsItemWhoseNumberEndsWithSuffix(): void
    {
        $itemId = $this->createPricedItem('10.00', '8.00');
        $number = 'N' . uniqid() . 'w';
        Database::connect()->table('items')->where('item_id', $itemId)->update(['item_number' => $number]);
        $this->loginAs($this->createReportsSalesEmployee());

        $this->post('/sales/add', ['item' => $number])->assertStatus(200);

        $this->assertSame(10.0, (float) array_values(Services::session()->get('sales_cart'))[0]['price']);
    }

    public function testGetReceipt_KeepsLinesOfOneItemWithDifferentTerms(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $db = Database::connect();
        $line = ['sale_id' => $sale['saleId'], 'item_id' => $sale['itemId'], 'quantity_purchased' => 1, 'item_cost_price' => '0.75', 'item_location' => 1];
        $db->table('sales_items')->insertBatch([
            $line + ['line' => 4, 'item_unit_price' => '4.00', 'discount' => '0.00', 'discount_type' => FIXED],
            $line + ['line' => 5, 'item_unit_price' => '5.00', 'discount' => '1.00', 'discount_type' => FIXED],
            $line + ['line' => 6, 'item_unit_price' => '5.00', 'discount' => '1.00', 'discount_type' => FIXED],
        ]);
        $this->loginAs($supervisorId);

        $cells = $this->receiptCells($this->get("/sales/receipt/{$sale['saleId']}")->getBody());

        $this->assertContains([lang('Sales.total'), to_currency('22.00')], $cells);
    }

    private function createPricedItem(string $unitPrice, string $wholesalePrice): int
    {
        $itemId = $this->createTestItem();
        Database::connect()->table('items')->where('item_id', $itemId)->update(['unit_price' => $unitPrice, 'wsale_price' => $wholesalePrice]);

        return $itemId;
    }

    public function testGetEdit_KeepsOrderDiscountPaymentType(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->update(['payment_type' => PAYMENT_TYPE_ORDER_DISCOUNT]);
        $this->loginAs($supervisorId);

        $body = $this->get("/sales/edit/{$sale['saleId']}")->getBody();

        $this->assertMatchesRegularExpression('/name="payment_type_1".*?<option value="Discount" selected/s', $body);
    }

    public function testPostSave_RejectsOrderDiscountAboveBalance(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        Database::connect()->table('sales_payments')->where('payment_id', $sale['dueId'])->delete();
        $this->loginAs($supervisorId);
        $fields = [
            'number_of_payments' => '1', 'payment_id_0' => (string) $sale['cashId'], 'payment_type_0' => lang('Sales.cash'), 'payment_amount_0' => '6', 'refund_type_0' => lang('Sales.cash'), 'refund_amount_0' => '0',
            'payment_type_new' => PAYMENT_TYPE_ORDER_DISCOUNT, 'date' => date(config(OSPOS::class)->settings['dateformat'] . ' ' . config(OSPOS::class)->settings['timeformat']), 'employee_id' => (string) $supervisorId,
        ];

        $rejected = json_decode((string) $this->post("/sales/save/{$sale['saleId']}", $fields + ['payment_amount_new' => '4.01'])->getJSON(), true);
        $this->assertSame(lang('Sales.bill_discount_exceeds_due'), $rejected['message']);
        $this->assertCount(1, $this->salePayments($sale['saleId']));

        $unposted = json_decode((string) $this->post("/sales/save/{$sale['saleId']}", array_merge($fields, ['number_of_payments' => '0', 'payment_amount_new' => '10']))->getJSON(), true);
        $this->assertFalse($unposted['success']);

        $accepted = json_decode((string) $this->post("/sales/save/{$sale['saleId']}", $fields + ['payment_amount_new' => '4'])->getJSON(), true);
        $this->assertTrue($accepted['success']);
        $this->assertSame([6.0, 4.0], array_map('floatval', array_column($this->salePayments($sale['saleId']), 'payment_amount')));
    }

    public function testPostComplete_UsesChosenSaleDate(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $itemId = $this->createTestItem(HAS_NO_STOCK);
        $this->loginAs($supervisorId);
        $this->seedCartLine(1, '5.00', $itemId);
        $this->post('/sales/addPayment', ['payment_type' => lang('Sales.cash'), 'amount_tendered' => '5'])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/setSaleDate', ['sale_date' => '2026-02-03'])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/complete')->assertStatus(200);
        $this->withSession();

        $db = Database::connect();
        $saleId = (int) $db->table('sales_items')->where('item_id', $itemId)->get()->getRow()->sale_id;
        $this->assertStringStartsWith('2026-02-03 ', $db->table('sales')->where('sale_id', $saleId)->get()->getRow()->sale_time);
        $this->assertStringStartsWith('2026-02-03 ', $this->salePayments($saleId)[0]['payment_time']);
        $this->assertNull(Services::session()->get('sales_date'));

        $sale = $this->createPaidSale($supervisorId);
        $this->startSaleEdit($sale['saleId']);
        $this->post('/sales/setSaleDate', ['sale_date' => '2026-01-12'])->assertStatus(200);
        $this->withSession();
        $this->post('/sales/complete')->assertStatus(200);

        $this->assertSame('2026-01-12 09:15:30', $db->table('sales')->where('sale_id', $sale['saleId'])->get()->getRow()->sale_time);
    }

    public function testPostSetSaleDate_RejectsInvalidDate(): void
    {
        $this->loginAs($this->createCashierEmployee());

        foreach (['', '2026-02-30', '03/02/2026'] as $date) {
            $result = json_decode($this->post('/sales/setSaleDate', ['sale_date' => $date])->getJSON(), true);
            $this->assertFalse($result['success']);
        }

        $this->assertNull(Services::session()->get('sales_date'));
    }

    public function testPostEdit_RejectsEmployeeWithoutReportsSalesGrant(): void
    {
        $sale = $this->createPaidSale($this->createReportsSalesEmployee());
        $this->loginAs($this->createCashierEmployee());

        $this->post('/sales/edit/' . $sale['saleId'])->assertRedirectTo('no_access/sales/reports_sales');

        $this->assertNull(Services::session()->get('sales_edit_completed'));
    }

    public function testPostEdit_RejectsSaleThatIsNotCompleted(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $this->loginAs($supervisorId);

        foreach ([$this->createSuspendedSale($supervisorId), 999999999] as $saleId) {
            $this->post("/sales/edit/$saleId")->assertRedirectTo('sales/manage');
            $this->assertNull(Services::session()->get('sales_edit_completed'));
        }
    }

    public function testPostEdit_RejectsSaleFromLocationNotAllowed(): void
    {
        $location = ['location_name' => 'SaleOther_' . bin2hex(random_bytes(8)), 'deleted' => 0];
        $this->assertTrue(model(Stock_location::class)->saveValue($location, NEW_ENTRY));
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId, locationId: (int) $location['location_id']);
        $this->loginAs($supervisorId);

        $this->post('/sales/edit/' . $sale['saleId'])->assertSee(lang('Sales.not_authorized'));

        $this->assertNull(Services::session()->get('sales_edit_completed'));
        $this->get('/sales/payments/' . $sale['saleId'])->assertRedirect();
        $this->post('/sales/savePayment/' . $sale['saleId'])->assertStatus(403);
        $this->post('/sales/removePayment/' . $sale['saleId'] . '/1')->assertStatus(403);
        $this->post('/sales/save/' . $sale['saleId'])->assertStatus(403);
        $this->get('/sales/edit/' . $sale['saleId'])->assertRedirect();

        $this->assertTrue(model(Stock_location::class)->delete((int) $location['location_id']));
        $this->get('/sales/payments/' . $sale['saleId'])->assertStatus(200);
    }

    public function testPostDelete_RejectsSaleFromLocationNotAllowed(): void
    {
        $location = ['location_name' => 'SaleOther_' . bin2hex(random_bytes(8)), 'deleted' => 0];
        $this->assertTrue(model(Stock_location::class)->saveValue($location, NEW_ENTRY));
        $supervisorId = $this->createReportsSalesEmployee();
        Database::connect()->table('grants')->ignore(true)->insert(['permission_id' => 'sales_delete', 'person_id' => $supervisorId, 'menu_group' => '--']);
        $sale = $this->createPaidSale($supervisorId, locationId: (int) $location['location_id']);
        $this->loginAs($supervisorId);

        $this->post('/sales/delete', ['ids' => [(string) $sale['saleId']]])->assertStatus(403);

        $this->assertSame(COMPLETED, (int) model(Sale::class)->getSaleStatus($sale['saleId']));
    }

    public function testPostCancel_LeavesEditedSaleUnchanged(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/cancel')->assertStatus(200);

        $saved = Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->get()->getRowArray();
        $this->assertSame(COMPLETED, (int) $saved['sale_status']);
        $this->assertCount(2, $this->salePayments($sale['saleId']));
        $this->assertNull(Services::session()->get('sales_edit_completed'));
    }

    public function testPostSuspend_RejectsSaleBeingEdited(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        $this->startSaleEdit($sale['saleId']);

        $this->post('/sales/suspend')->assertSee(lang('Sales.edit_mode_locked'));

        $this->assertSame(COMPLETED, (int) model(Sale::class)->getSaleStatus($sale['saleId']));
        $this->assertTrue(Services::session()->get('sales_edit_completed'));
    }

    #[DataProvider('provideDateFormats')]
    public function testPostSave_ReadsDateInTheShopFormat(string $dateFormat, string $timeFormat, string $date): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);
        config(OSPOS::class)->settings = array_merge(config(OSPOS::class)->settings, ['dateformat' => $dateFormat, 'timeformat' => $timeFormat]);

        $this->post('/sales/save/' . $sale['saleId'], ['date' => $date, 'number_of_payments' => '0', 'payment_type_new' => PAYMENT_TYPE_UNASSIGNED, 'payment_amount_new' => '']);

        $this->assertSame('2026-02-04 14:05:30', Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->get()->getRow()->sale_time);
    }

    public static function provideDateFormats(): iterable
    {
        yield 'en, 12 hours' => ['d/m/Y', 'h:i:s A', '04/02/2026 02:05:30 PM'];
        yield 'de-DE, 24 hours' => ['d.m.Y', 'H:i:s', '04.02.2026 14:05:30'];
    }

    public function testPostSave_RejectsMalformedDate(): void
    {
        $supervisorId = $this->createReportsSalesEmployee();
        $sale = $this->createPaidSale($supervisorId);
        $this->loginAs($supervisorId);

        $result = json_decode($this->post('/sales/save/' . $sale['saleId'], ['date' => 'nonsense'])->getJSON(), true);

        $this->assertFalse($result['success']);
        $this->assertSame('2026-01-10 09:15:30', Database::connect()->table('sales')->where('sale_id', $sale['saleId'])->get()->getRow()->sale_time);
    }
}
