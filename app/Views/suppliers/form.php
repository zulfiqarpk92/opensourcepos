<?php
/**
 * @var string $controller_name
 * @var object $person_info
 * @var array $categories
 * @var array $payments
 * @var array $payment_headers
 * @var array $purchases
 * @var array $purchase_headers
 * @var string $outstanding_balance
 */
?>

<div id="required_fields_message"><?= lang('Common.fields_required_message') ?></div>
<ul id="error_message_box" class="error_message_box"></ul>

<?= form_open("$controller_name/save/$person_info->person_id", ['id' => 'supplier_form', 'class' => 'form-horizontal']) ?>
    <?php if ((int) $person_info->person_id > 0) { ?>
    <ul class="nav nav-tabs nav-justified" data-tabs="tabs">
        <li class="active" role="presentation">
            <a data-toggle="tab" href="#supplier_basic_info"><?= lang('Suppliers.basic_information') ?></a>
        </li>
        <li role="presentation">
            <a data-toggle="tab" href="#supplier_purchases"><?= lang('Suppliers.purchases') ?></a>
        </li>
        <li role="presentation">
            <a data-toggle="tab" href="#supplier_payments"><?= lang('Suppliers.payments') ?></a>
        </li>
    </ul>
    <div class="tab-content">
        <div class="tab-pane fade in active" id="supplier_basic_info">
    <?php } ?>
    <fieldset id="supplier_basic_info_fields">

        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.company_name'), 'company_name', ['class' => 'control-label col-xs-3 text-danger required']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'company_name',
                    'id'    => 'company_name_input',
                    'class' => 'form-control input-sm',
                    'value' => html_entity_decode($person_info->company_name)
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.category'), 'category', ['class' => 'control-label col-xs-3 text-danger required']) ?>
            <div class="col-xs-6">
                <?= form_dropdown('category', $categories, $person_info->category, ['class' => 'form-control', 'id' => 'category']) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.agency_name'), 'agency_name', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'agency_name',
                    'id'    => 'agency_name_input',
                    'class' => 'form-control input-sm',
                    'value' => $person_info->agency_name
                ]) ?>
            </div>
        </div>

        <?= view('people/form_basic_info') ?>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.account_number'), 'account_number', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'account_number',
                    'id'    => 'account_number',
                    'class' => 'form-control input-sm',
                    'value' => $person_info->account_number
                ]) ?>
            </div>
        </div>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Common.init_balance'), 'init_balance', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-4">
                <?= form_input([
                    'name'  => 'init_balance',
                    'id'    => 'init_balance',
                    'class' => 'form-control input-sm',
                    'value' => $person_info->init_balance,
                ]) ?>
            </div>
        </div>

        <?php if ((int) $person_info->person_id > 0) { ?>
        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.outstanding_balance'), 'outstanding_balance', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-4">
                <p class="form-control-static" id="outstanding_balance"><?= esc($outstanding_balance) ?></p>
            </div>
        </div>
        <?php } ?>

        <div class="form-group form-group-sm">
            <?= form_label(lang('Suppliers.tax_id'), 'tax_id', ['class' => 'control-label col-xs-3']) ?>
            <div class="col-xs-8">
                <?= form_input([
                    'name'  => 'tax_id',
                    'id'    => 'tax_id',
                    'class' => 'form-control input-sm',
                    'value' => $person_info->tax_id
                ]) ?>
            </div>
        </div>

    </fieldset>
    <?php if ((int) $person_info->person_id > 0) { ?>
        </div>
        <div class="tab-pane" id="supplier_purchases">
            <table class="table table-bordered table-striped table-condensed">
                <thead>
                    <tr>
                        <?php foreach ($purchase_headers as $header) { ?>
                            <th><?= esc($header) ?></th>
                        <?php } ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($purchases as $purchase) { ?>
                        <tr>
                            <?php foreach (array_keys($purchase_headers) as $prop) { ?>
                                <td><?= esc((string) ($purchase[$prop] ?? '')) ?></td>
                            <?php } ?>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <div class="tab-pane" id="supplier_payments">
            <table class="table table-bordered table-striped table-condensed">
                <thead>
                    <tr>
                        <?php foreach ($payment_headers as $header) { ?>
                            <th><?= esc($header) ?></th>
                        <?php } ?>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $payment) { ?>
                        <tr>
                            <?php foreach (array_keys($payment_headers) as $prop) { ?>
                                <td><?= esc((string) ($payment[$prop] ?? '')) ?></td>
                            <?php } ?>
                            <td>
                                <?php if ($payment['id'] !== '') { ?>
                                    <a href="javascript:void(0)" onclick="removePayment(<?= (int) $payment['id'] ?>)">
                                        <i class="glyphicon glyphicon-trash text-danger"></i>
                                    </a>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php } ?>
<?= form_close() ?>

<script type="text/javascript">
    function removePayment(paymentId) {
        if (confirm(<?= json_encode(lang('Suppliers.confirm_delete_payment'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)) {
            $.post("<?= esc($controller_name) ?>/deletePayment/" + paymentId, {}, function(response) {
                if (!response.success) {
                    $.notify(response.message, { type: 'danger' });
                    return;
                }

                let paymentRows = '';
                $.each(response.payments, function(index, payment) {
                    paymentRows += '<tr>';
                    <?php foreach (array_keys($payment_headers) as $prop) { ?>
                    paymentRows += '<td>' + $('<div>').text(payment[<?= json_encode($prop) ?>] ? payment[<?= json_encode($prop) ?>] : '').html() + '</td>';
                    <?php } ?>
                    if (payment.id) {
                        paymentRows += '<td><a href="javascript:void(0)" onclick="removePayment(' + payment.id + ')"><i class="glyphicon glyphicon-trash text-danger"></i></a></td>';
                    } else {
                        paymentRows += '<td></td>';
                    }
                    paymentRows += '</tr>';
                });
                $('#supplier_payments tbody').html(paymentRows);
                $.notify(response.message, { type: 'success' });
            }, 'json');
        }
    }

    // Validation and submit handling
    $(document).ready(function() {
        $('#supplier_form').validate($.extend({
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
                company_name: 'required',
                first_name: 'required',
                last_name: 'required',
                email: 'email'
            },

            messages: {
                company_name: "<?= lang('Suppliers.company_name_required') ?>",
                first_name: "<?= lang('Common.first_name_required') ?>",
                last_name: "<?= lang('Common.last_name_required') ?>",
                email: "<?= lang('Common.email_invalid_format') ?>"
            }
        }, form_support.error));
    });
</script>
