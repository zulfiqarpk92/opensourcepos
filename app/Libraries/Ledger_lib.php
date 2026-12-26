<?php

namespace App\Libraries;

use DateTimeImmutable;

/**
 * Running balance and age of the open amount of one customer or supplier account.
 *
 * Documents are sales or receivings: ['id' => int, 'time' => string, 'amount' => string, ...].
 * Payments have the same three keys. Every other key is passed through to the entries.
 * The forms store voucher, against and comment HTML-encoded, so the entries hold them decoded.
 */
class Ledger_lib
{
    private const DAYS_UNTIL_DUE = 30;

    /**
     * @param string $initBalance balance before the first document
     *
     * @return array{opening: string, closing: string, entries: list<array>, aging: array<string, string>}
     */
    public function build(string $initBalance, array $documents, array $payments, string $startDate, string $endDate): array
    {
        $entries = [
            ...array_map(fn (array $document): array => $this->toEntry($document, true), $documents),
            ...array_map(fn (array $payment): array => $this->toEntry($payment, false), $payments),
        ];
        $entries = array_filter($entries, static fn (array $entry): bool => $entry['date'] <= $endDate);

        // Within a day the payments follow the documents, because a payment is often recorded moments before its sale
        usort($entries, static fn (array $a, array $b): int => [$a['date'], !$a['isDocument'], $a['time'], $a['id']] <=> [$b['date'], !$b['isDocument'], $b['time'], $b['id']]);

        $opening = $initBalance;
        $balance = $initBalance;
        $inRange = [];

        foreach ($entries as $entry) {
            $balance = bcsub(bcadd($balance, $entry['debit'], 2), $entry['credit'], 2);

            if ($entry['date'] < $startDate) {
                $opening = $balance;
            } else {
                $inRange[] = ['balance' => $balance] + $entry;
            }
        }

        return [
            'opening' => $opening,
            'closing' => $balance,
            'entries' => $inRange,
            'aging'   => $this->age($initBalance, $entries, $endDate),
        ];
    }

    private function toEntry(array $row, bool $isDocument): array
    {
        $isDebit = (bccomp($row['amount'], '0', 2) >= 0) === $isDocument;
        $amount  = ltrim($row['amount'], '-');

        foreach (array_intersect_key($row, ['voucher' => true, 'against' => true, 'comment' => true]) as $key => $text) {
            $row[$key] = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return $row + [
            'date'       => substr($row['time'], 0, 10),
            'isDocument' => $isDocument,
            'debit'      => $isDebit ? $amount : '0.00',
            'credit'     => $isDebit ? '0.00' : $amount,
        ];
    }

    /**
     * Credits settle the oldest debits first. What remains of a debit is due after DAYS_UNTIL_DUE days; unused credit lowers the current amount.
     */
    private function age(string $initBalance, array $entries, string $endDate): array
    {
        $buckets = ['current' => '0.00', 'days_1_30' => '0.00', 'days_31_60' => '0.00', 'days_61_90' => '0.00', 'over_90' => '0.00'];
        $debits  = [];
        $credit  = '0.00';

        if (bccomp($initBalance, '0', 2) >= 0) {
            $debits[] = ['date' => '1970-01-01', 'debit' => $initBalance];
        } else {
            $credit = ltrim($initBalance, '-');
        }

        foreach ($entries as $entry) {
            $debits[] = $entry;
            $credit   = bcadd($credit, $entry['credit'], 2);
        }

        $end = new DateTimeImmutable($endDate);

        foreach ($debits as $debit) {
            $settled = bccomp($credit, $debit['debit'], 2) >= 0 ? $debit['debit'] : $credit;
            $credit  = bcsub($credit, $settled, 2);
            $pastDue = (int) (new DateTimeImmutable($debit['date']))->diff($end)->days - self::DAYS_UNTIL_DUE;
            $bucket  = match (true) {
                $pastDue <= 0  => 'current',
                $pastDue <= 30 => 'days_1_30',
                $pastDue <= 60 => 'days_31_60',
                $pastDue <= 90 => 'days_61_90',
                default        => 'over_90',
            };
            $buckets[$bucket] = bcadd($buckets[$bucket], bcsub($debit['debit'], $settled, 2), 2);
        }

        $buckets['current'] = bcsub($buckets['current'], $credit, 2);

        return $buckets;
    }
}
