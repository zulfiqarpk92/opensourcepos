<?php
/**
 * @var string $personLabel
 * @var array  $people
 */
?>

<?= view('partial/header') ?>

<div id="page_title"><?= lang('Reports.report_input') ?></div>

<?= form_open('#', ['id' => 'statement_form', 'class' => 'form-horizontal']) ?>

    <div class="form-group form-group-sm">
        <?= form_label(lang('Reports.date_range'), 'daterangepicker', ['class' => 'control-label col-xs-2 text-danger required']) ?>
        <div class="col-xs-3">
            <?= form_input(['name' => 'daterangepicker', 'class' => 'form-control input-sm', 'id' => 'daterangepicker']) ?>
        </div>
    </div>

    <div class="form-group form-group-sm">
        <?= form_label(esc($personLabel), 'person_id', ['class' => 'control-label col-xs-2 text-danger required']) ?>
        <div class="col-xs-3">
            <?= form_dropdown('person_id', esc($people), '', ['id' => 'person_id', 'class' => 'form-control selectpicker', 'data-live-search' => 'true']) ?>
        </div>
    </div>

    <?= form_button(['name' => 'generate_report', 'id' => 'generate_report', 'content' => lang('Common.submit'), 'class' => 'btn btn-primary btn-sm']) ?>

<?= form_close() ?>

<?= view('partial/footer') ?>

<script type="text/javascript">
    $(document).ready(function() {
        <?= view('partial/daterangepicker') ?>

        $('#generate_report').click(function() {
            if ($('#person_id').val()) {
                window.location = [window.location, start_date.substring(0, 10), end_date.substring(0, 10), $('#person_id').val()].join('/');
            }
        });
    });
</script>
