<?php

declare(strict_types=1);

namespace Tests\Controllers;

use App\Models\Employee;
use App\Models\Reports\Detailed_installation;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Database;
use Config\OSPOS;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseBootstrapTrait;
use Tests\Support\ItemFixtureTrait;

/**
 * Regression tests for the reports permission bypass
 *
 * Reports::__construct() previously derived the report method name from
 * $request->getUri()->getSegment(2), which CodeIgniter decodes once, while
 * the router decodes the same path a second time before dispatch. Encoding
 * the report name's underscore as %255F meant the constructor saw no
 * underscore, skipped the has_grant() check entirely, and the router still
 * dispatched to the real (double-decoded) method — letting any authenticated
 * employee read reports they had no grant for.
 */
class ReportsControllerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use DatabaseBootstrapTrait;
    use FeatureTestTrait;
    use ItemFixtureTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    /**
     * Set up test environment
     */
    protected function setUp(): void
    {
        $this->resetDatabaseOnce();

        parent::setUp();

        config(OSPOS::class)->update_settings();
    }

    /**
     * Create a non-admin employee for testing
     */
    protected function createNonAdminEmployee(array $overrides = []): int
    {
        $uniqueSuffix = uniqid();

        $personData = [
            'first_name'   => $overrides['first_name'] ?? 'NonAdmin',
            'last_name'    => $overrides['last_name'] ?? 'User',
            'email'        => $overrides['email'] ?? "nonadmin{$uniqueSuffix}@test.com",
            'phone_number' => $overrides['phone_number'] ?? '555-1234',
        ];

        $employeeData = [
            'username'      => $overrides['username'] ?? "nonadmin{$uniqueSuffix}",
            'password'      => password_hash($overrides['password'] ?? 'password123', PASSWORD_DEFAULT),
            'hash_version'  => 2,
            'language_code' => 'en',
            'language'      => 'english',
        ];

        $grantsData = $overrides['grants'] ?? [
            ['permission_id' => 'customers', 'menu_group' => 'home'],
            ['permission_id' => 'sales', 'menu_group' => 'home'],
        ];

        $employeeModel = model(Employee::class);
        $saved = $employeeModel->save_employee($personData, $employeeData, $grantsData, NEW_ENTRY);

        $this->assertTrue($saved, 'Failed to save non-admin employee fixture.');
        $this->assertArrayHasKey('person_id', $personData, 'Saved employee fixture missing person_id.');

        return (int) $personData['person_id'];
    }

    /**
     * Log in as the given employee
     */
    protected function loginAs(int $personId): void
    {
        $this->withSession([
            'person_id'  => $personId,
            'menu_group' => 'home',
        ]);
    }

    /**
     * A non-admin employee with no reports_customers grant must be denied
     * access to the summary_customers report.
     */
    public function testNonAdminWithoutReportGrantIsDeniedSummaryCustomers(): void
    {
        $nonAdminId = $this->createNonAdminEmployee([
            'username' => 'summarycustomersdenied',
            'email'    => 'summarycustomersdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($nonAdminId);

        $response = $this->get('/reports/summary_customers');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_customers', $response->getRedirectUrl());
    }

    /**
     * Regression test for the double-URL-encoding bypass itself: replacing
     * the underscore with %255F must not change the outcome versus the
     * plain request in testNonAdminWithoutReportGrantIsDeniedSummaryCustomers().
     */
    public function testDoubleEncodedUnderscoreCannotBypassSummaryCustomersGrantCheck(): void
    {
        $nonAdminId = $this->createNonAdminEmployee([
            'username' => 'summarybypassdenied',
            'email'    => 'summarybypassdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($nonAdminId);

        $response = $this->get('/reports/summary%255Fcustomers');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports', $response->getRedirectUrl());
    }

    /**
     * Same bypass attempt against a different report prefix, to confirm the
     * fix isn't narrowly specific to the summary_ prefix's regex path.
     */
    public function testDoubleEncodedUnderscoreCannotBypassDetailedSalesGrantCheck(): void
    {
        $nonAdminId = $this->createNonAdminEmployee([
            'username' => 'detailedbypassdenied',
            'email'    => 'detailedbypassdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($nonAdminId);

        $response = $this->get('/reports/detailed%255Fsales');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports', $response->getRedirectUrl());
    }

    /**
     * An employee with the reports_customers grant must be able to access
     * the summary_customers report.
     */
    public function testEmployeeWithReportGrantCanAccessSummaryCustomers(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'reportviewer',
            'email'    => 'reportviewer@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/summary_customers');

        $response->assertStatus(200);
    }

    /**
     * An employee with the base reports grant plus a submodule grant must be
     * able to access the base /reports listing route (no submodule id derivable).
     */
    public function testEmployeeWithReportsGrantCanAccessBaseReportsIndex(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'reportsindexviewer',
            'email'    => 'reportsindexviewer@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports');

        $response->assertStatus(200);
    }

    /**
     * Seed a customer whose company_name holds an attacker-controlled XSS payload.
     * company_name is stored raw on save (not nameize()'d), mirroring what an
     * attacker with customer-management permission can persist.
     */
    protected function createCustomerWithCompanyName(string $companyName): int
    {
        $db = \Config\Database::connect();

        $db->table('people')->insert([
            'first_name'   => 'Mallory',
            'last_name'    => 'Attacker',
            'phone_number' => '555-0100',
            'email'        => 'mallory-' . uniqid() . '@test.com',
            'address_1'    => '',
            'address_2'    => '',
            'city'         => '',
            'state'        => '',
            'zip'          => '',
            'country'        => '',
            'comments'     => '',
        ]);
        $personId = (int) $db->insertID();

        $db->table('customers')->insert([
            'person_id'    => $personId,
            'employee_id'  => 1,
            'company_name' => $companyName,
            'points'       => 0,
        ]);

        return $personId;
    }

    /**
     * The detailed sales row refresh endpoint must require reports_sales.
     */
    public function testGetGet_detailed_sales_row_RequiresReportsSalesGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'salesrowdenied',
            'email'    => 'salesrowdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/get_detailed_sales_row/1');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_sales', $response->getRedirectUrl());
    }

    /**
     * The detailed receivings row refresh endpoint must require reports_receivings.
     */
    public function testGetGet_detailed_receivings_row_RequiresReportsReceivingsGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'receivingsrowdenied',
            'email'    => 'receivingsrowdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/get_detailed_receivings_row/1');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_receivings', $response->getRedirectUrl());
    }

    /**
     * The detailed item sales input form must require reports_sales.
     */
    public function testDateInputItemSales_RequiresReportsSalesGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'itemsalesinputdenied',
            'email'    => 'itemsalesinputdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/detailed_item_sales');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_sales', $response->getRedirectUrl());
    }

    /**
     * The detailed item sales input form must accept the reports_sales grant.
     */
    public function testDateInputItemSales_AcceptsReportsSalesGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'itemsalesinputallowed',
            'email'    => 'itemsalesinputallowed@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/detailed_item_sales');

        $response->assertStatus(200);
    }

    /**
     * A customer's company_name may hold an attacker-controlled XSS payload.
     * The Specific Customer report input page must render it as escaped text in
     * the dropdown label, never as live HTML (form_dropdown() does not escape).
     */
    public function testSpecificCustomerReportEscapesCustomerCompanyName(): void
    {
        $payload = '<img src=x onerror=alert(1)>';
        $this->createCustomerWithCompanyName($payload);

        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificreportviewer',
            'email'    => 'specificreportviewer@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_customers');

        $response->assertStatus(200);
        $body = (string) $response->getBody();

        $this->assertStringContainsString('Mallory', $body, 'Seeded customer missing from the Specific Customer report dropdown.');
        $this->assertStringNotContainsString($payload, $body, 'Raw XSS payload leaked into the Specific Customer report dropdown.');
    }

    /**
     * The specific customer input helper (explicit route /specific_customers) lists all customers and
     * must require the reports_customers grant, not just the parent reports grant.
     */
    public function testSpecificCustomersInput_RequiresReportsCustomersGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificcustinputdenied',
            'email'    => 'specificcustinputdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_customers');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_customers', $response->getRedirectUrl());
    }

    /**
     * An employee with the reports_customers grant must be able to access
     * the specific customer input helper.
     */
    public function testSpecificCustomersInput_AcceptsReportsCustomersGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificcustinputallowed',
            'email'    => 'specificcustinputallowed@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_customers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_customers');

        $response->assertStatus(200);
    }

    /**
     * The specific employee input helper (explicit route /specific_employees) lists all employees and
     * must require the reports_employees grant.
     */
    public function testSpecificEmployeesInput_RequiresReportsEmployeesGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificempinputdenied',
            'email'    => 'specificempinputdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_employees');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_employees', $response->getRedirectUrl());
    }

    /**
     * An employee with the reports_employees grant must be able to access
     * the specific employee input helper.
     */
    public function testSpecificEmployeesInput_AcceptsReportsEmployeesGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificempinputallowed',
            'email'    => 'specificempinputallowed@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_employees', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_employees');

        $response->assertStatus(200);
    }

    /**
     * The specific supplier input helper (explicit route /specific_suppliers) lists all suppliers and
     * must require the reports_suppliers grant.
     */
    public function testSpecificSuppliersInput_RequiresReportsSuppliersGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificsupinputdenied',
            'email'    => 'specificsupinputdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_suppliers');

        $response->assertRedirect();
        $this->assertStringContainsString('no_access/index/reports/reports_suppliers', $response->getRedirectUrl());
    }

    /**
     * An employee with the reports_suppliers grant must be able to access
     * the specific supplier input helper.
     */
    public function testSpecificSuppliersInput_AcceptsReportsSuppliersGrant(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'specificsupinputallowed',
            'email'    => 'specificsupinputallowed@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_suppliers', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/specific_suppliers');

        $response->assertStatus(200);
    }

    // ---- Report sub-permission bypass by case variation ----

    public function testSummarySalesRejectsUpperCaseMethodBypass(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'capsbypassdenied',
            'email'    => 'capsbypassdenied@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_inventory', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/summary_SALES/2000-01-01/2099-12-31/all/all');

        $response->assertRedirect();
    }

    public function testSummarySalesAcceptsLowerCaseMethod(): void
    {
        $employeeId = $this->createNonAdminEmployee([
            'username' => 'capsbypassallowed',
            'email'    => 'capsbypassallowed@test.com',
            'grants'   => [
                ['permission_id' => 'reports', 'menu_group' => 'home'],
                ['permission_id' => 'reports_sales', 'menu_group' => 'home'],
            ],
        ]);
        $this->loginAs($employeeId);

        $response = $this->get('/reports/summary_sales/2000-01-01/2099-12-31/all/all');

        $response->assertStatus(200);
    }

    public function testDateInput_DefaultsToCurrentMonth(): void
    {
        $this->loginWithGrants(['reports_sales', 'reports_payments']);
        $settings = config(OSPOS::class)->settings;

        foreach (['summary_sales', 'summary_payments', 'detailed_sales'] as $report) {
            $body = $this->get("/reports/{$report}")->getBody();
            $this->assertStringContainsString('let start_date = "' . date('Y-m-01') . '"', $body);
            $this->assertStringContainsString('let end_date = "' . date('Y-m-d') . '"', $body);
            $this->assertStringContainsString('"startDate": "' . date($settings['dateformat'], strtotime(date('Y-m-01'))) . '"', $body);
        }

        config(OSPOS::class)->settings['date_or_time_format'] = '1';
        $body = $this->get('/reports/summary_sales')->getBody();
        config(OSPOS::class)->update_settings();

        $this->assertStringContainsString('let start_date = "' . date('Y-m-01 00:00:00') . '"', $body);
        $this->assertStringContainsString('"startDate": "' . date($settings['dateformat'] . ' ' . $settings['timeformat'], strtotime(date('Y-m-01'))) . '"', $body);
    }

    public function testSummaryItems_FiltersByStockType(): void
    {
        $this->loginWithGrants(['reports_items', 'reports_categories', 'reports_sales']);
        $category = 'Stock' . uniqid();
        $this->createSoldItem(['name' => 'Kept in stock', 'category' => $category, 'stock_type' => HAS_STOCK], '2031-01-05 10:00:00', '40');
        $this->createSoldItem(['name' => 'Only a service', 'category' => $category . 'N', 'stock_type' => HAS_NO_STOCK], '2031-01-05 11:00:00', '25');

        foreach (['summary_items' => ['Kept in stock', 'Only a service'], 'summary_categories' => [$category . '"', $category . 'N"']] as $report => [$stock, $nonStock]) {
            $url = "/reports/{$report}/2031-01-01/2031-01-31/complete/all/0";

            $this->assertReportShows($url, [$stock, $nonStock, to_currency('65')], []);
            $this->assertReportShows("{$url}/stock", [$stock, to_currency('40')], [$nonStock]);
            $this->assertReportShows("{$url}/non_stock", [$nonStock, to_currency('25')], [$stock]);
            $this->assertStringContainsString('stock_type_id', $this->get("/reports/{$report}")->getBody());
        }

        $this->assertReportShows('/reports/summary_sales', [], ['stock_type_id']);
    }

    public function testSummaryDaily_ShowsTotalsForReportsSalesGrant(): void
    {
        $this->loginWithGrants(['reports_sales']);
        $this->createSoldItem(['category' => 'Goods'], '2032-01-05 10:00:00', '40');
        $url = '/reports/summary_daily_store/2032-01-01/2032-01-31/complete/all';

        $this->assertReportShows("{$url}/0", [lang('Reports.summary_daily_store'), lang('Reports.revenue') . ': ' . to_currency('40'), lang('Reports.profit') . ': ' . to_currency('40')], ['toggleCostProfitButton', 'applyColumnVisibility']);
        $this->assertStringContainsString('no_access', $this->get('/reports/summary_daily_store/2032-01-01/2032-01-31/complete/999')->getRedirectUrl());
        $this->assertReportShows('/reports/summary_daily_store', ['generate_report'], []);

        $this->loginWithGrants(['reports_items']);
        $this->assertStringContainsString('no_access', $this->get($url)->getRedirectUrl());
    }

    public function testBalanceSheet_RequiresReportsInventoryGrant(): void
    {
        $this->loginWithGrants(['reports_inventory']);
        $this->assertReportShows('/reports/balance_sheet', [lang('Reports.cash_in_hand'), lang('Reports.net_worth'), lang('Reports.balance_payable')], []);
        $this->assertReportShows('/reports', ['reports/balance_sheet'], ['reports/summary_daily_store']);

        $this->loginWithGrants(['reports_sales']);
        $this->assertStringContainsString('no_access', $this->get('/reports/balance_sheet')->getRedirectUrl());
    }

    public function testCustomerLedger_ShowsAccountEscaped(): void
    {
        $this->loginWithGrants(['reports_customers']);
        $customerId = $this->createAccount('customers');
        $url = "/reports/customer_ledger/2033-01-01/2033-01-31/{$customerId}";

        $this->assertReportShows($url, [lang('Reports.customer_ledger'), 'O\'Neil &lt;b&gt; &amp; Co', to_currency('75.50'), lang('Reports.aging_over_90')], ['O\'Neil <b>', '&amp;amp;', '&amp;#039;']);
        $this->assertReportShows("/reports/customer_ledger/2033-01-01%2000:00:00/2033-01-31%2023:59:59/{$customerId}", [to_currency('75.50')], []);

        $this->loginWithGrants(['reports_suppliers']);
        $this->assertStringContainsString('no_access', $this->get($url)->getRedirectUrl());
    }

    public function testSupplierLedger_RequiresReportsSuppliersGrant(): void
    {
        $this->loginWithGrants(['reports_suppliers']);
        $supplierId = $this->createAccount('suppliers');
        Database::connect()->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'amount_tendered' => '25.50', 'payment_date' => '2033-01-31 23:59:59']);
        $url = "/reports/supplier_ledger/2033-01-01/2033-01-31/{$supplierId}";

        $this->assertReportShows($url, [lang('Reports.supplier_ledger'), 'O\'Neil &lt;b&gt; &amp; Co', 'SPAY-', lang('Reports.closing_balance') . ': ' . to_currency('50')], []);

        $this->loginWithGrants(['reports_customers']);
        $this->assertStringContainsString('no_access', $this->get($url)->getRedirectUrl());
    }

    public function testGetGet_detailed_receivings_row_RejectsUnknownId(): void
    {
        $this->loginWithGrants(['reports_receivings']);

        $response = $this->get('/reports/get_detailed_receivings_row/99999999');

        $response->assertStatus(404);
        $this->assertSame('[]', $response->getJSON());
    }

    public function testSummaryInstallation_SumsDiscountedAmounts(): void
    {
        $this->loginWithGrants(['reports_sales']);
        $keyword = Detailed_installation::ITEM_KEYWORD;
        $customerId = $this->createAccount('customers');
        $fixed = $this->createSoldItem(['name' => "CCTV {$keyword}"], '2033-05-10 10:00:00', '100', ['customer_id' => $customerId], ['quantity_purchased' => 2, 'discount' => 50, 'discount_type' => FIXED]);
        Database::connect()->table('sales_items')->insert(['sale_id' => $fixed, 'item_id' => $this->createTestItem(), 'line' => 2, 'quantity_purchased' => 1, 'item_cost_price' => 0, 'item_unit_price' => 5000, 'item_location' => 1]);
        $percent = $this->createSoldItem(['name' => 'Service'], '2033-05-11 10:00:00', '200', [], ['description' => 'Yearly Installation &amp; Maintenance', 'discount' => 10, 'discount_type' => PERCENT]);
        $canceled = $this->createSoldItem(['name' => $keyword], '2033-05-12 10:00:00', '999', ['sale_status' => CANCELED]);
        $url = '/reports/summary_installation';

        $this->assertReportShows("{$url}/2033-05-01/2033-05-31/0/all/0", [
            "POS {$fixed}",
            "POS {$percent}",
            lang('Reports.walk_in_first_name') . ' ' . lang('Reports.walk_in_last_name'),
            lang('Reports.total') . ': ' . to_currency('330'),
        ], ["POS {$canceled}", 'toggleCostProfitButton', '&amp;amp;']);
        $this->assertReportShows("{$url}/2033-05-11/2033-05-11", [lang('Reports.total') . ': ' . to_currency('180')], ["POS {$fixed}"]);
        $this->assertReportShows($url, ['generate_report'], ['name="sale_type"']);

        $this->loginWithGrants(['reports_items']);
        $this->assertStringContainsString('no_access', $this->get("{$url}/2033-05-01/2033-05-31")->getRedirectUrl());
    }

    public function testCustomerStatement_ShowsRunningBalance(): void
    {
        $this->loginWithGrants(['reports_customers']);
        $customerId = $this->createAccount('customers');
        $saleId = $this->createSoldItem(['name' => 'Statement item'], '2033-01-10 10:00:00', '40', ['customer_id' => $customerId], ['discount' => 4, 'discount_type' => FIXED]);
        Database::connect()->table('sales_payments')->insert(['sale_id' => $saleId, 'payment_type' => 'Cash', 'payment_amount' => '11.25', 'payment_time' => '2033-01-12 10:00:00', 'employee_id' => 1, 'reference_code' => 'R-77']);
        $url = '/reports/specific_customer_statement';

        $this->assertReportShows("{$url}/2033-01-01/2033-01-31/{$customerId}", [
            to_currency('75.50'),
            'Statement item',
            lang('Reports.sale_total', ['id' => (string) $saleId]),
            to_currency('111.50'),
            'Cash R-77',
            to_currency('100.25'),
        ], []);
        $this->assertReportShows("{$url}/2034-01-01/2034-01-31/{$customerId}", [to_currency('100.25')], ['Statement item']);
        $this->assertReportShows($url, ['selectpicker', 'O\'Neil &lt;b&gt; &amp; Co'], []);

        $this->loginWithGrants(['reports_suppliers']);
        $this->assertStringContainsString('no_access', $this->get($url)->getRedirectUrl());
        $this->assertStringContainsString('no_access', $this->get("{$url}/2033-01-01/2033-01-31/{$customerId}")->getRedirectUrl());
    }

    public function testSpecificCustomers_KeepsExistingReport(): void
    {
        $this->dropReportTables();
        $this->loginWithGrants(['reports_customers']);
        $customerId = $this->createAccount('customers');
        $this->createSoldItem(['name' => 'Report item'], '2033-03-10 10:00:00', '40', ['customer_id' => $customerId]);

        $this->assertReportShows("/reports/specific_customers/2033-03-01/2033-03-31/{$customerId}/complete/all", ['details_data', 'Report item', lang('Reports.subtotal') . ': ' . to_currency('40')], ['account-report']);
    }

    public function testSupplierStatement_ListsPaymentsOnTheirOwnDate(): void
    {
        $this->loginWithGrants(['reports_suppliers']);
        $db = Database::connect();
        $supplierId = $this->createAccount('suppliers');
        $db->table('receivings')->insert(['receiving_time' => '2033-01-10 10:00:00', 'supplier_id' => $supplierId, 'employee_id' => 1, 'comment' => 'Second delivery', 'reference' => 'INV-9']);
        $receivingId = (int) $db->insertID();
        $db->table('receivings_items')->insert(['receiving_id' => $receivingId, 'item_id' => $this->createTestItem(), 'line' => 1, 'quantity_purchased' => 2, 'receiving_quantity' => 1, 'item_unit_price' => 50, 'item_cost_price' => 0, 'item_location' => 1]);

        foreach (['2033-01-12 10:00:00' => '30', '2033-02-03 10:00:00' => '45'] as $time => $amount) {
            $db->table('suppliers_payments')->insert(['supplier_id' => $supplierId, 'receiving_id' => $receivingId, 'amount_tendered' => $amount, 'payment_date' => $time]);
        }

        $url = '/reports/specific_supplier_statement';

        $this->assertReportShows("{$url}/2033-01-01/2033-01-31/{$supplierId}", [
            lang('Reports.receiving_total', ['id' => (string) $receivingId]),
            "RECV {$receivingId} / INV-9",
            'Second delivery',
            to_currency('175.50'),
            to_currency('145.50'),
        ], [to_currency('100.50')]);
        $this->assertReportShows("{$url}/2033-02-01/2033-02-28/{$supplierId}", [to_currency('145.50'), to_currency('100.50')], ['Second delivery']);
        $this->assertReportShows($url, ['selectpicker'], []);

        $this->loginWithGrants(['reports_customers']);
        $this->assertStringContainsString('no_access', $this->get($url)->getRedirectUrl());
    }

    public function testSpecificSuppliers_KeepsExistingReport(): void
    {
        $this->dropReportTables();
        $this->loginWithGrants(['reports_suppliers']);
        $supplierId = $this->createAccount('suppliers');
        $this->createSoldItem(['name' => 'Supplied item', 'supplier_id' => $supplierId], '2033-03-10 10:00:00', '40');

        $this->assertReportShows("/reports/specific_suppliers/2033-03-01/2033-03-31/{$supplierId}/complete", ['Supplied item', lang('Reports.subtotal') . ': ' . to_currency('40')], ['account-report']);
    }

    #[DataProvider('provideInvalidAccountRequests')]
    public function testCustomerLedger_RejectsInvalidRequest(string $start, string $end, bool $exists): void
    {
        $this->loginWithGrants(['reports_customers']);
        $customerId = $exists ? $this->createAccount('customers') : 999999;

        $this->expectException(PageNotFoundException::class);
        $this->get("/reports/customer_ledger/{$start}/{$end}/{$customerId}");
    }

    public static function provideInvalidAccountRequests(): iterable
    {
        yield 'unknown person' => ['2033-01-01', '2033-01-31', false];
        yield 'impossible date' => ['2033-02-30', '2033-03-31', true];
        yield 'no date' => ['all', '2033-03-31', true];
        yield 'end before start' => ['2033-02-01', '2033-01-31', true];
    }

    /**
     * The older reports fill temporary tables that stay on the connection shared by all test requests.
     */
    private function dropReportTables(): void
    {
        foreach (['sales_items_taxes_temp', 'sales_payments_temp', 'sales_items_temp'] as $table) {
            Database::connect()->query('DROP TEMPORARY TABLE IF EXISTS ' . Database::connect()->prefixTable($table));
        }
    }

    private function createAccount(string $table): int
    {
        $db = Database::connect();
        $db->table('people')->insert(['first_name' => 'O&#039;Neil <b>', 'last_name' => '&amp; Co']);
        $personId = (int) $db->insertID();
        $db->table($table)->insert(['person_id' => $personId, 'company_name' => 'Account', 'init_balance' => '75.50']);

        return $personId;
    }

    public function testGetIndex_ShowsBusinessReportsByGrantAndSettings(): void
    {
        $this->loginWithGrants(['reports_sales']);
        $this->assertReportShows('/reports', [lang('Reports.business_reports'), 'reports/summary_daily_store'], ['reports/summary_daily_lab', 'reports/summary_daily_xray']);

        config(OSPOS::class)->settings['lab_category'] = 'Lab';
        $this->assertReportShows('/reports', ['reports/summary_daily_lab'], ['reports/summary_daily_xray']);
        config(OSPOS::class)->update_settings();

        $this->loginWithGrants(['reports_items']);
        $this->assertReportShows('/reports', [], [lang('Reports.business_reports')]);
    }

    private function assertReportShows(string $url, array $shown, array $hidden): void
    {
        // View data stays in the shared renderer between two test requests
        Services::resetSingle('renderer');
        $response = $this->get($url);
        $response->assertStatus(200);

        foreach ($shown as $text) {
            $this->assertStringContainsString($text, $response->getBody());
        }

        foreach ($hidden as $text) {
            $this->assertStringNotContainsString($text, $response->getBody());
        }
    }

    private function createSoldItem(array $itemData, string $saleTime, string $price, array $sale = [], array $line = []): int
    {
        $db = Database::connect();
        $itemId = $this->createTestItem();
        $db->table('items')->where('item_id', $itemId)->update($itemData);
        $db->table('sales')->insert($sale + ['sale_time' => $saleTime, 'employee_id' => 1, 'comment' => '', 'sale_status' => COMPLETED, 'sale_type' => SALE_TYPE_POS]);
        $saleId = (int) $db->insertID();
        $db->table('sales_items')->insert($line + ['sale_id' => $saleId, 'item_id' => $itemId, 'line' => 1, 'quantity_purchased' => 1, 'item_cost_price' => 0, 'item_unit_price' => $price, 'item_location' => 1]);

        return $saleId;
    }

    private function loginWithGrants(array $reportGrants): void
    {
        $grants = array_map(static fn (string $grant): array => ['permission_id' => $grant, 'menu_group' => '--'], $reportGrants);
        $this->loginAs($this->createNonAdminEmployee(['grants' => [['permission_id' => 'reports', 'menu_group' => 'home'], ...$grants]]));
    }
}
