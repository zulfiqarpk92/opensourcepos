<?php
/**
 * @var string $title
 * @var string $subtitle
 * @var array  $balance
 */

$sections = [
    'balance_inflow' => [
        'balance_investments'     => 'investment',
        'balance_cash_equivalent' => 'payment',
        'balance_receivable'      => 'receivable',
    ],
    'balance_outflow' => [
        'spayments'       => 'supplier_payment',
        'balance_payable' => 'payable',
        'expenses'        => 'expense',
    ],
    'net_worth' => [
        'cash_in_hand' => 'cash_in_hand',
        'inventory'    => 'inventory',
        'net_worth'    => 'net_worth',
    ],
];
?>

<?= view('partial/header') ?>

<div id="page_title"><?= esc($title) ?></div>
<div id="page_subtitle"><?= esc($subtitle) ?></div>

<div id="balance_sheet" class="row">
    <div class="col-md-8 col-md-offset-2">
        <?php foreach ($sections as $heading => $lines) { ?>
            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th class="text-center" colspan="2"><?= esc(lang("Reports.{$heading}")) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lines as $label => $key) { ?>
                        <tr<?= $key === 'net_worth' ? ' class="' . (bccomp($balance[$key], '0', 2) > 0 ? 'text-success' : 'text-danger') . '"' : '' ?>>
                            <td class="col-xs-6"><?= esc(lang("Reports.{$label}")) ?></td>
                            <td class="col-xs-6 text-right"><?= esc(to_currency($balance[$key])) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </div>
</div>

<?= view('partial/footer') ?>
