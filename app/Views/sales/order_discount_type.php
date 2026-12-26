<?php
/**
 * Fixed or percent choice for a discount on the whole sale.
 *
 * @var array $config
 */
?>
<tr class="order-discount-input" style="display: none;">
    <td><?= lang('Sales.discount') ?></td>
    <td>
        <?= form_dropdown('order_discount_type', [FIXED => esc($config['currency_symbol']), PERCENT => '%'], (string) FIXED, ['id' => 'order_discount_type', 'class' => 'form-control input-sm', 'disabled' => 'disabled']) ?>
    </td>
</tr>
