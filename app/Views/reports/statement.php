<?php
/**
 * @var array  $ledger
 * @var string $documentTotalKey language key of the total line of a sale or receiving
 */

$quantity = '0';
$total    = '0';
$paid     = '0';
?>

<?= view('partial/header') ?>

<div class="account-report">
    <?= view('partial/account_filter') ?>
    <?= view('partial/account_header') ?>

    <div class="account-table">
    <table class="table table-bordered table-condensed">
        <thead>
            <tr>
                <th><?= lang('Common.id') ?></th>
                <th><?= lang('Reports.date') ?></th>
                <th><?= lang('Reports.item') ?></th>
                <th><?= lang('Reports.category') ?></th>
                <th class="text-right"><?= lang('Common.price') ?></th>
                <th class="text-right"><?= lang('Reports.quantity') ?></th>
                <th class="text-right"><?= lang('Reports.total') ?></th>
                <th class="text-right"><?= lang('Reports.discount') ?></th>
                <th class="text-right"><?= lang('Reports.payment') ?></th>
                <th class="text-right"><?= lang('Common.balance') ?></th>
                <th><?= lang('Reports.comments') ?></th>
            </tr>
        </thead>
        <tbody>
            <tr class="account-total">
                <td colspan="9"></td>
                <td class="text-right"><?= esc(to_currency($ledger['opening'])) ?></td>
                <td><?= lang('Reports.previous') ?></td>
            </tr>
            <?php foreach ($ledger['entries'] as $entry) {
                $date = esc(to_date(strtotime($entry['time'])));

                if (!$entry['isDocument']) {
                    $amount  = bcsub($entry['credit'], $entry['debit'], 2);
                    $paid    = bcadd($paid, $amount, 2);
                    $against = isset($entry['against']) ? ' ' . lang('Reports.against_document', ['document' => $entry['against']]) : '';
            ?>
                    <tr class="account-total">
                        <td><?= esc($entry['voucher']) ?></td>
                        <td><?= $date ?></td>
                        <td colspan="6" class="text-right"><?= esc(lang('Reports.payment_number', ['id' => (string) $entry['id']])) ?></td>
                        <td class="text-right"><?= esc(to_currency($amount)) ?></td>
                        <td class="text-right"><?= esc(to_currency($entry['balance'])) ?></td>
                        <td><?= nl2br(esc(trim($entry['comment'] . $against))) ?></td>
                    </tr>
                <?php
                    continue;
                }

                $amount           = bcsub($entry['debit'], $entry['credit'], 2);
                $total            = bcadd($total, $amount, 2);
                $documentQuantity = array_reduce($entry['items'], static fn (string $sum, array $item): string => bcadd($sum, $item['quantity'], 3), '0');
                $quantity         = bcadd($quantity, $documentQuantity, 3);

                foreach ($entry['items'] as $item) {
                ?>
                    <tr>
                        <td><?= $entry['id'] ?></td>
                        <td><?= $date ?></td>
                        <td><?= esc($item['name']) ?></td>
                        <td><?= esc($item['category']) ?></td>
                        <td class="text-right"><?= esc(to_currency($item['price'])) ?></td>
                        <td class="text-right"><?= esc(to_quantity_decimals($item['quantity'])) ?></td>
                        <td class="text-right"><?= esc(to_currency($item['total'])) ?></td>
                        <td class="text-right"><?php
                            if ((float) $item['discount'] !== 0.0) {
                                echo esc((int) $item['discount_type'] === PERCENT ? to_decimals($item['discount']) . '%' : to_currency($item['discount']));
                            }
                        ?></td>
                        <td colspan="3"></td>
                    </tr>
                <?php } ?>
                <tr class="account-total">
                    <td colspan="2"><?= esc($entry['voucher']) ?></td>
                    <td colspan="3" class="text-right"><?= esc(lang($documentTotalKey, ['id' => (string) $entry['id']])) ?></td>
                    <td class="text-right"><?= esc(to_quantity_decimals($documentQuantity)) ?></td>
                    <td class="text-right"><?= esc(to_currency($amount)) ?></td>
                    <td colspan="2"></td>
                    <td class="text-right"><?= esc(to_currency($entry['balance'])) ?></td>
                    <td><?= nl2br(esc($entry['comment'])) ?></td>
                </tr>
            <?php } ?>
            <tr class="account-total account-grand-total">
                <td colspan="5" class="text-right"><?= lang('Reports.closing_balance') ?></td>
                <td class="text-right"><?= esc(to_quantity_decimals($quantity)) ?></td>
                <td class="text-right"><?= esc(to_currency($total)) ?></td>
                <td></td>
                <td class="text-right"><?= esc(to_currency($paid)) ?></td>
                <td class="text-right"><?= esc(to_currency($ledger['closing'])) ?></td>
                <td></td>
            </tr>
        </tbody>
    </table>
    </div>
</div>

<?= view('partial/footer') ?>
