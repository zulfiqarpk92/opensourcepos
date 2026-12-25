<?php

declare(strict_types=1);

namespace Tests\Controllers;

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

class SuppliersControllerTest extends CIUnitTestCase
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

    protected function createSupplier(): int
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
        ];

        $this->assertTrue(model(Supplier::class)->save_supplier($personData, $supplierData));

        return (int) $personData['person_id'];
    }
}
