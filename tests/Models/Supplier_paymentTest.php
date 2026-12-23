<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Supplier_payment;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Tests\Support\DatabaseBootstrapTrait;

final class Supplier_paymentTest extends CIUnitTestCase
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
    }

    public function testInsert_PersistsPaymentAndReturnsId(): void
    {
        $model = model(Supplier_payment::class);

        $paymentId = $model->insertPayment([
            'supplier_id'     => 11,
            'receiving_id'    => 22,
            'amount_tendered' => '15.50',
            'reference'       => 'INV-1',
            'comments'        => 'first',
        ]);

        $this->assertIsInt($paymentId);
        $this->assertGreaterThan(0, $paymentId);

        $row = $this->db->table('suppliers_payments')->where('supplier_payment_id', $paymentId)->get()->getRowArray();
        $this->assertSame('11', (string) $row['supplier_id']);
        $this->assertSame('22', (string) $row['receiving_id']);
        $this->assertSame('15.50', $row['amount_tendered']);
        $this->assertSame('INV-1', $row['reference']);
    }

    public function testDelete_RemovesPayment(): void
    {
        $model     = model(Supplier_payment::class);
        $paymentId = $model->insertPayment([
            'supplier_id'     => 11,
            'receiving_id'    => 0,
            'amount_tendered' => '9.00',
        ]);

        $this->assertTrue($model->deletePayment((int) $paymentId));
        $this->assertNull(
            $this->db->table('suppliers_payments')->where('supplier_payment_id', $paymentId)->get()->getRowArray(),
        );
    }

    public function testSumBySupplier_AddsAmountTendered(): void
    {
        $model = model(Supplier_payment::class);
        $model->insertPayment([
            'supplier_id'     => 31,
            'receiving_id'    => 0,
            'amount_tendered' => '10.25',
        ]);
        $model->insertPayment([
            'supplier_id'     => 31,
            'receiving_id'    => 5,
            'amount_tendered' => '4.75',
        ]);
        $model->insertPayment([
            'supplier_id'     => 99,
            'receiving_id'    => 0,
            'amount_tendered' => '100.00',
        ]);

        $this->assertSame('15.00', $model->sumBySupplier(31));
        $this->assertCount(2, $model->getBySupplier(31));
        $this->assertCount(1, $model->getByReceiving(5));
    }
}
