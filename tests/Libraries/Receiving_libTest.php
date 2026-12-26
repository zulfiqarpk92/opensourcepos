<?php

declare(strict_types=1);

namespace Tests\Libraries;

use App\Libraries\Receiving_lib;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseBootstrapTrait;

final class Receiving_libTest extends CIUnitTestCase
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

        bcscale(2);
    }

    #[DataProvider('provideItemTotals')]
    public function testGetItemTotal_GivesDiscountTheSignOfTheQuantity(float $quantity, float $discount, int $discountType, float $packSize, float $expected): void
    {
        $this->assertSame($expected, (float) (new Receiving_lib())->get_item_total($quantity, 100, $discount, $discountType, $packSize));
    }

    public static function provideItemTotals(): iterable
    {
        yield 'fixed' => [10, 50, FIXED, 1, 950];
        yield 'fixed, returned' => [-10, 50, FIXED, 1, -950];
        yield 'fixed, pack' => [2, 50, FIXED, 12, 2350];
        yield 'percent' => [10, 5, PERCENT, 1, 950];
        yield 'percent, returned' => [-10, 5, PERCENT, 1, -950];
        yield 'no quantity' => [0, 50, FIXED, 1, 0];
    }
}
