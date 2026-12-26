<?php

declare(strict_types=1);

namespace Tests\Libraries;

use App\Libraries\Ledger_lib;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class Ledger_libTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        bcscale(2);
    }

    public function testBuild_SplitsOpeningAndRange(): void
    {
        $ledger = (new Ledger_lib())->build(
            '10.00',
            [$this->row(1, '2031-01-31 23:59:59', '100.00'), $this->row(2, '2031-02-01 00:00:00', '50.00'), $this->row(3, '2031-02-28 23:59:59', '-20.00'), $this->row(4, '2031-03-01 00:00:00', '999.00')],
            [$this->row(1, '2031-01-15 08:00:00', '40.00'), $this->row(2, '2031-02-10 08:00:00', '30.00'), $this->row(3, '2031-02-11 08:00:00', '-5.00')],
            '2031-02-01',
            '2031-02-28'
        );

        $this->assertSame('70.00', $ledger['opening']);
        $this->assertSame('75.00', $ledger['closing']);
        $this->assertSame(
            [['50.00', '0.00', '120.00'], ['0.00', '30.00', '90.00'], ['5.00', '0.00', '95.00'], ['0.00', '20.00', '75.00']],
            array_map(static fn (array $entry): array => [$entry['debit'], $entry['credit'], $entry['balance']], $ledger['entries'])
        );
    }

    public function testBuild_DecodesStoredTexts(): void
    {
        $documents = [['id' => 1, 'time' => '2026-01-05 10:00:00', 'amount' => '10.00', 'voucher' => 'A&amp;B-12', 'comment' => 'Don&#039;t &lt;call&gt;']];
        $payments  = [['id' => 2, 'time' => '2026-01-06 10:00:00', 'amount' => '10.00', 'against' => 'A&amp;B-12', 'comment' => null]];

        [$document, $payment] = (new Ledger_lib())->build('0.00', $documents, $payments, '2026-01-01', '2026-01-31')['entries'];

        $this->assertSame(['A&B-12', "Don't <call>"], [$document['voucher'], $document['comment']]);
        $this->assertSame(['A&B-12', ''], [$payment['against'], $payment['comment']]);
    }

    public function testBuild_PutsPaymentsAfterDocumentsOfTheSameDay(): void
    {
        $ledger = (new Ledger_lib())->build('0.00', [$this->row(10, '2031-02-01 12:00:00', '5.00'), $this->row(9, '2031-02-01 12:00:00', '5.00')], [$this->row(1, '2031-02-01 07:00:00', '10.00')], '2031-02-01', '2031-02-01');

        $this->assertSame([9, 10, 1], array_column($ledger['entries'], 'id'));
        $this->assertSame([], (new Ledger_lib())->build('3.00', [], [], '2031-02-01', '2031-02-01')['entries']);
        $this->assertSame('3.00', (new Ledger_lib())->build('3.00', [], [], '2031-02-01', '2031-02-01')['closing']);
    }

    #[DataProvider('provideAges')]
    public function testBuild_AgesOpenAmount(int $days, string $bucket): void
    {
        $date  = date('Y-m-d', strtotime("2031-12-31 -{$days} days"));
        $aging = (new Ledger_lib())->build('0.00', [$this->row(1, "{$date} 23:00:00", '10.00')], [], '2031-12-01', '2031-12-31')['aging'];

        $this->assertSame([$bucket => '10.00'], array_filter($aging, static fn (string $amount): bool => $amount !== '0.00'));
    }

    public static function provideAges(): iterable
    {
        yield [0, 'current'];
        yield [30, 'current'];
        yield [31, 'days_1_30'];
        yield [60, 'days_1_30'];
        yield [61, 'days_31_60'];
        yield [90, 'days_31_60'];
        yield [91, 'days_61_90'];
        yield [120, 'days_61_90'];
        yield [121, 'over_90'];
    }

    public function testBuild_SettlesOldestDebitsFirst(): void
    {
        $documents = [$this->row(1, '2031-01-01 10:00:00', '100.00'), $this->row(2, '2031-12-01 10:00:00', '60.00')];
        $aging     = fn (string $initBalance, string $paid): array => (new Ledger_lib())->build($initBalance, $documents, [$this->row(1, '2031-12-02 10:00:00', $paid)], '2031-12-01', '2031-12-31')['aging'];

        $this->assertSame(['current' => '40.00', 'days_1_30' => '0.00', 'days_31_60' => '0.00', 'days_61_90' => '0.00', 'over_90' => '0.00'], $aging('0.00', '120.00'));
        $this->assertSame('30.00', $aging('50.00', '120.00')['over_90']);
        $this->assertSame('-15.00', $aging('-25.00', '150.00')['current']);
    }

    private function row(int $id, string $time, string $amount): array
    {
        return ['id' => $id, 'time' => $time, 'amount' => $amount];
    }
}
