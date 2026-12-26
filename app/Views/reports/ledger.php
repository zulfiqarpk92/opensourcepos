<?php
/**
 * @var string $startDate
 * @var array  $ledger
 */

$amount = static fn (string $value): string => bccomp($value, '0', 2) === 0 ? '' : esc(to_currency($value));
?>

<?= view('partial/header') ?>

<div class="account-report">
    <?= view('partial/account_filter') ?>
    <?= view('partial/account_header') ?>
    <div><strong><?= lang('Reports.opening_balance') ?>:</strong> <?= esc(to_currency($ledger['opening'])) ?></div>

    <div class="account-table">
    <table class="table table-bordered table-condensed">
        <thead>
            <tr>
                <th><?= lang('Reports.date') ?></th>
                <th><?= lang('Reports.voucher') ?></th>
                <th><?= lang('Reports.product') ?></th>
                <th class="text-right"><?= lang('Reports.quantity') ?></th>
                <th class="text-right"><?= lang('Common.price') ?></th>
                <th class="text-right"><?= lang('Reports.total_price') ?></th>
                <th class="text-right"><?= lang('Reports.debit') ?></th>
                <th class="text-right"><?= lang('Reports.credit') ?></th>
                <th class="text-right"><?= lang('Common.balance') ?></th>
            </tr>
        </thead>
        <tbody>
            <tr class="account-total">
                <td><?= esc(to_date(strtotime($startDate))) ?></td>
                <td></td>
                <td><?= lang('Reports.opening_balance') ?></td>
                <td colspan="5"></td>
                <td class="text-right"><?= esc(to_currency($ledger['opening'])) ?></td>
            </tr>
            <?php foreach ($ledger['entries'] as $entry) {
                $rowClass = bccomp($entry['credit'], '0', 2) > 0 ? ' class="account-credit"' : '';
                $comment  = $entry['isDocument'] ? $entry['comment'] : lang('Reports.payment') . ($entry['comment'] === '' ? '' : ': ' . $entry['comment']) . (isset($entry['against']) ? ' ' . lang('Reports.against_document', ['document' => $entry['against']]) : '');
                $lines    = $entry['items'] ?: [null];
                $span     = count($lines) > 1 ? ' rowspan="' . count($lines) . '"' : '';

                foreach ($lines as $index => $item) {
            ?>
                    <tr<?= $rowClass ?>>
                        <?php if ($index === 0) { ?>
                            <td<?= $span ?>><?= esc(to_date(strtotime($entry['time']))) ?></td>
                            <td<?= $span ?>>
                                <?= esc($entry['voucher']) ?>
                                <?php if ($item !== null && trim((string) $comment) !== '') { ?>
                                    <div class="small"><?= nl2br(esc($comment)) ?></div>
                                <?php } ?>
                            </td>
                        <?php } ?>
                        <td><?= $item === null ? nl2br(esc($comment)) : esc($item['name']) ?></td>
                        <td class="text-right"><?= $item === null ? '' : esc(to_quantity_decimals($item['quantity'])) ?></td>
                        <td class="text-right"><?= $item === null ? '' : esc(to_currency($item['price'])) ?></td>
                        <td class="text-right"><?= $item === null ? '' : esc(to_currency($item['total'])) ?></td>
                        <?php if ($index === 0) { ?>
                            <td class="text-right"<?= $span ?>><?= $amount($entry['debit']) ?></td>
                            <td class="text-right"<?= $span ?>><?= $amount($entry['credit']) ?></td>
                            <td class="text-right"<?= $span ?>><?= esc(to_currency($entry['balance'])) ?></td>
                        <?php } ?>
                    </tr>
            <?php
                }
            }
            ?>
        </tbody>
    </table>
    </div>

    <h4 class="text-right text-danger"><?= lang('Reports.closing_balance') ?>: <?= esc(to_currency($ledger['closing'])) ?></h4>
    <p class="text-center small"><em><?= lang('Reports.opening_balance_note') ?></em></p>

    <div class="account-table">
    <table class="table table-bordered table-condensed">
        <thead>
            <tr>
                <th class="text-right"><?= lang('Reports.aging_current') ?></th>
                <th class="text-right"><?= lang('Reports.aging_1_30') ?></th>
                <th class="text-right"><?= lang('Reports.aging_31_60') ?></th>
                <th class="text-right"><?= lang('Reports.aging_61_90') ?></th>
                <th class="text-right"><?= lang('Reports.aging_over_90') ?></th>
                <th class="text-right"><?= lang('Reports.amount_due') ?></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <?php foreach ([...array_values($ledger['aging']), $ledger['closing']] as $value) { ?>
                    <td class="text-right"><?= esc(to_currency($value)) ?></td>
                <?php } ?>
            </tr>
        </tbody>
    </table>
    </div>
</div>

<?= view('partial/footer') ?>
