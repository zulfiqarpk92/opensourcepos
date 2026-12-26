<?php
/**
 * @var string $controller_name
 * @var object $person_info
 * @var array $sales
 */
$outstandingSales = 0.0;
?>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?= form_open("{$controller_name}/addPayment/{$person_info->person_id}", ['id' => 'payment_form', 'class' => 'form-horizontal']) ?>
    <fieldset id="customer_payment_info">
        <div class="form-group form-group-sm">
            <?= form_label(lang('Common.date'), 'payment_date', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'payment_date',
                    'id'    => 'payment_date',
                    'class' => 'datetime form-control input-sm',
                    'value' => to_datetime(time()),
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Customers.sale_id'), 'sale_id', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?php
                $saleOptions = ['0' => lang('Customers.all_unpaid_sales')];
                foreach ($sales as $sale) {
                    $saleOptions[(string) $sale['sale_id']] = $sale['sale_id'] . ' — ' . to_currency($sale['balance']);
                    $outstandingSales += (float) $sale['balance'];
                }
                echo form_dropdown('sale_id', $saleOptions, '0', ['class' => 'form-control input-sm', 'id' => 'sale_id']);
                ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Customers.amount'), 'amount_tendered', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'amount_tendered',
                    'id'    => 'amount_tendered',
                    'class' => 'form-control input-sm',
                    'value' => '0',
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Customers.reference'), 'reference', ['class' => 'required control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'      => 'reference',
                    'id'        => 'reference',
                    'class'     => 'form-control input-sm',
                    'maxlength' => '40',
                    'value' => '',
                ]) ?>
            </div>
        </div>

        <table class="table table-bordered">
            <thead>
                <tr>
                    <th><?= esc(lang('Customers.sale_id')) ?></th>
                    <th><?= esc(lang('Common.date')) ?></th>
                    <th><?= esc(lang('Customers.total')) ?></th>
                    <th><?= esc(lang('Customers.amount')) ?></th>
                    <th><?= esc(lang('Common.balance')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sales as $sale) { ?>
                    <tr>
                        <td><?= esc((string) $sale['sale_id']) ?></td>
                        <td><?= esc(to_date(strtotime((string) $sale['sale_time']))) ?></td>
                        <td><?= esc(to_currency($sale['sale_total'])) ?></td>
                        <td><?= esc(to_currency($sale['payment_total'])) ?></td>
                        <td><?= esc(to_currency($sale['balance'])) ?></td>
                    </tr>
                <?php } ?>
                <tr>
                    <td colspan="4" class="text-right"><strong><?= esc(lang('Customers.total_outstanding')) ?></strong></td>
                    <td><strong><?= esc(to_currency(number_format($outstandingSales, 2, '.', ''))) ?></strong></td>
                </tr>
            </tbody>
        </table>
    </fieldset>
<?= form_close() ?>

<script type="text/javascript">
    $(document).ready(function() {
        <?= view('partial/datepicker_locale') ?>

        $('#payment_form').validate($.extend({
            submitHandler: function(form) {
                $(form).ajaxSubmit({
                    success: function(response) {
                        dialog_support.hide();
                        table_support.handle_submit("<?= esc($controller_name) ?>", response);
                    },
                    dataType: 'json'
                });
            },

            errorLabelContainer: '#error_message_box',

            rules: {
                sale_id: 'required',
                amount_tendered: 'required',
                reference: 'required'
            },

            messages: {
                amount_tendered: "<?= lang('Customers.amount_required') ?>"
            }
        }, form_support.error));
    });
</script>
