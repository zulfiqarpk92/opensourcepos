<?php
/**
 * @var int $sale_id
 * @var string $balance
 * @var float $total
 * @var bool $has_customer
 * @var array $payments
 * @var array $payment_options
 */
$is_due = (float) $balance > 0.0;
?>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?= form_open("sales/savePayment/{$sale_id}", ['id' => 'payment_form', 'class' => 'form-horizontal']) ?>
    <fieldset>
        <?php foreach (['Sales.id' => "POS {$sale_id}", 'Sales.total' => to_currency($total), 'Common.balance' => to_currency($balance)] as $label => $value) { ?>
            <div class="form-group form-group-sm">
                <?= form_label(lang($label), '', ['class' => 'control-label col-xs-3']) ?>
                <div class="col-xs-8 form-control-static"><?= esc($value) ?></div>
            </div>
        <?php } ?>

        <?php if (!$is_due) { ?>
            <div class="alert alert-info"><?= lang('Sales.payment_not_due') ?></div>
        <?php } else { ?>
            <div class="form-group form-group-sm">
                <?= form_label(lang('Common.date'), 'payment_date', ['class' => 'required control-label col-xs-3']) ?>
                <div class="col-xs-8">
                    <?= form_input(['name' => 'payment_date', 'id' => 'payment_date', 'class' => 'datetime form-control input-sm', 'value' => to_datetime(time())]) ?>
                </div>
            </div>

            <div class="form-group form-group-sm">
                <?= form_label(lang('Sales.payment'), 'payment_type', ['class' => 'control-label col-xs-3']) ?>
                <div class="col-xs-8">
                    <?= form_dropdown('payment_type', $payment_options, lang('Sales.cash'), ['id' => 'payment_type', 'class' => 'form-control input-sm']) ?>
                </div>
            </div>

            <div class="form-group form-group-sm">
                <?= form_label(lang('Sales.payment_amount'), 'amount_tendered', ['class' => 'required control-label col-xs-3']) ?>
                <div class="col-xs-8">
                    <?= form_input(['name' => 'amount_tendered', 'id' => 'amount_tendered', 'class' => 'form-control input-sm', 'value' => to_currency_no_money($balance)]) ?>
                </div>
            </div>

            <div class="form-group form-group-sm">
                <?= form_label(lang('Receivings.reference'), 'reference', ['class' => 'control-label col-xs-3']) ?>
                <div class="col-xs-8">
                    <?= form_input(['name' => 'reference', 'id' => 'reference', 'class' => 'form-control input-sm', 'maxlength' => '40', 'value' => '']) ?>
                </div>
            </div>
        <?php } ?>
    </fieldset>
<?= form_close() ?>

<?php if ($payments !== []) { ?>
    <?php if (!$has_customer) { ?>
        <p class="help-block"><?= lang('Sales.payment_needs_customer') ?></p>
    <?php } ?>

    <table id="sale_payments" class="table table-bordered table-condensed">
        <thead>
            <tr>
                <th><?= lang('Common.date') ?></th>
                <th><?= lang('Sales.payment_type') ?></th>
                <th><?= lang('Sales.payment_amount') ?></th>
                <th><?= lang('Receivings.reference') ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments as $payment) { ?>
                <tr>
                    <td><?= esc(to_datetime(strtotime($payment['payment_time']))) ?></td>
                    <td><?= esc(html_entity_decode(get_payment_type_label($payment['payment_type']), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></td>
                    <td><?= to_currency($payment['amount']) ?></td>
                    <td><?= esc(html_entity_decode((string) $payment['reference_code'], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></td>
                    <td>
                        <?php if ($payment['is_removable']) { ?>
                            <button type="button" class="btn btn-link btn-xs remove-payment" data-payment-id="<?= (int) $payment['payment_id'] ?>" title="<?= esc(lang('Common.delete'), 'attr') ?>">
                                <span class="glyphicon glyphicon-trash text-danger"></span>
                            </button>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
<?php } ?>

<script type="text/javascript">
    $(document).ready(function() {
        <?= view('partial/datepicker_locale') ?>

        const finish = function(response) {
            $('#payment_form').closest('.modal').modal('hide');
            table_support.handle_submit('sales', response);

            const search = $('.fixed-table-toolbar .search input').val();
            const params = $.param($.extend({search: search}, table_support.query_params()));
            $.get('sales/search?' + params, function(result) {
                $('#payment_summary').html(result.payment_summary);
            }, 'json');
        };

        $('.remove-payment').click(function() {
            if (confirm(<?= json_encode(lang('Sales.confirm_remove_payment'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)) {
                $.post('sales/removePayment/<?= $sale_id ?>/' + $(this).data('payment-id'), {}, finish, 'json');
            }
        });

        $('#payment_form').validate($.extend({
            submitHandler: function(form) {
                <?php if ($is_due) { ?>
                    $(form).ajaxSubmit({
                        success: finish,
                        dataType: 'json'
                    });
                <?php } else { ?>
                    dialog_support.hide();
                <?php } ?>
            },

            errorLabelContainer: '#error_message_box',

            rules: {
                amount_tendered: 'required'
            },

            messages: {
                amount_tendered: <?= json_encode(lang('Suppliers.amount_required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
            }
        }, form_support.error));
    });
</script>
