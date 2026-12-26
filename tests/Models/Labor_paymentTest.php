<?php

declare(strict_types=1);

namespace Tests\Models;

use App\Models\Labor_payment;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\OSPOS;
use Tests\Support\DatabaseBootstrapTrait;

final class Labor_paymentTest extends CIUnitTestCase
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
    }

    public function testTotalsByLabors_SeparatesCreditAndDebit(): void
    {
        $model = model(Labor_payment::class);
        $this->addPayment(901, 1, '100.25');
        $this->addPayment(901, 1, '50.50');
        $this->addPayment(901, 0, '30.10');
        $this->addPayment(902, 0, '5.00');

        $this->assertEquals([
            901 => ['credit' => '150.75', 'debit' => '30.10'],
            902 => ['credit' => '0.00', 'debit' => '5.00'],
        ], $model->totalsByLabors([901, '902', 903]));
        $this->assertSame([], $model->totalsByLabors([]));
        $this->assertSame([], $model->totalsByLabors([0, -1]));
    }

    public function testGetByLabor_OrdersByDate(): void
    {
        $lateId = $this->addPayment(911, 1, '1.00', '2026-02-02 00:00:00');
        $earlyId = $this->addPayment(911, 1, '2.00', '2026-02-01 00:00:00');

        $this->assertSame([$earlyId, $lateId], array_map('intval', array_column(model(Labor_payment::class)->getByLabor(911), 'payment_id')));
    }

    public function testDeletePayment_RemovesOnlyThatPayment(): void
    {
        [$deletedId, $keptId] = [$this->addPayment(921, 1, '1.00'), $this->addPayment(921, 1, '2.00')];

        $this->assertTrue(model(Labor_payment::class)->deletePayment($deletedId));

        $this->assertNull(model(Labor_payment::class)->getPayment($deletedId));
        $this->assertSame('2.00', model(Labor_payment::class)->getPayment($keptId)['amount']);
    }

    private function addPayment(int $laborId, int $credit, string $amount, string $date = '2026-01-01 00:00:00'): int
    {
        $paymentId = model(Labor_payment::class)->insertPayment(['labor_id' => $laborId, 'credit' => $credit, 'amount' => $amount, 'payment_date' => $date]);
        $this->assertNotFalse($paymentId);

        return $paymentId;
    }
}
