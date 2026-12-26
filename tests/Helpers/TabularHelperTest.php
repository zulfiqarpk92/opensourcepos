<?php

declare(strict_types=1);

namespace Tests\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseBootstrapTrait;

final class TabularHelperTest extends CIUnitTestCase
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

        helper('tabular');
        session()->set('person_id', 1);
    }

    #[DataProvider('providePaymentColumns')]
    public function testManageTableHeaders_RenderPaymentLinkAsHtml(string $function, string $column): void
    {
        $escape = array_column(json_decode($function(), true), 'escape', 'field');

        $this->assertFalse($escape[$column]);
    }

    public static function providePaymentColumns(): iterable
    {
        yield 'customers' => ['get_customer_manage_table_headers', 'add_payment'];
        yield 'customer ledger' => ['get_customer_manage_table_headers', 'ledger'];
        yield 'supplier ledger' => ['get_suppliers_manage_table_headers', 'ledger'];
        yield 'suppliers' => ['get_suppliers_manage_table_headers', 'add_payment'];
        yield 'labors' => ['get_labor_manage_table_headers', 'add_payment'];
        yield 'receivings' => ['getReceivingsManageTableHeaders', 'addpay'];
        yield 'sales' => ['get_sales_manage_table_headers', 'addpay'];
    }
}
