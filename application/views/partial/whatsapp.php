<?php
$whatsapp_i18n = array(
	'title' => whatsapp_lang_line('common_whatsapp_send', 'Send on WhatsApp'),
	'customer' => whatsapp_lang_line('common_whatsapp_customer', 'Customer'),
	'installer' => whatsapp_lang_line('common_whatsapp_installer', 'Installer'),
	'other' => whatsapp_lang_line('common_whatsapp_other', 'Other number'),
	'phone' => whatsapp_lang_line('common_whatsapp_phone', 'Mobile number'),
	'message' => whatsapp_lang_line('common_whatsapp_message', 'Message'),
	'open' => whatsapp_lang_line('common_whatsapp_open', 'Open WhatsApp'),
	'close' => whatsapp_lang_line('common_close', 'Close'),
	'chooseInstaller' => whatsapp_lang_line('common_whatsapp_choose_installer', 'Select installer'),
	'noPhone' => whatsapp_lang_line('common_whatsapp_no_phone', 'Enter a mobile number, or open WhatsApp and choose a chat.'),
	'openAnyway' => whatsapp_lang_line('common_whatsapp_open_anyway', 'Open WhatsApp without a number?'),
	'fileNote' => whatsapp_lang_line('common_whatsapp_file_note', '1 page will be sent as JPG. More than 1 page will be sent as PDF.'),
	'preparingFile' => whatsapp_lang_line('common_whatsapp_preparing_file', 'Preparing JPG/PDF file...'),
	'fileError' => whatsapp_lang_line('common_whatsapp_file_error', 'Could not create the receipt file.')
);
?>
<script type="text/javascript">
	window.OSPOS_WHATSAPP = {
		installersUrl: '<?php echo site_url('home/whatsapp_installers'); ?>',
		company: <?php echo json_encode($this->config->item('company')); ?>,
		countryCode: '92',
		i18n: <?php echo json_encode($whatsapp_i18n); ?>
	};
</script>

<div class="modal fade print_hide" id="whatsapp_modal" tabindex="-1" role="dialog" aria-labelledby="whatsapp_modal_title">
	<div class="modal-dialog" role="document">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="whatsapp_modal_title"><?php echo htmlspecialchars($whatsapp_i18n['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
			</div>
			<div class="modal-body">
				<div class="form-group">
					<label><?php echo htmlspecialchars($whatsapp_i18n['title'], ENT_QUOTES, 'UTF-8'); ?></label>
					<div class="whatsapp-recipient-types">
						<label class="radio-inline"><input type="radio" name="whatsapp_recipient" value="customer" checked> <?php echo htmlspecialchars($whatsapp_i18n['customer'], ENT_QUOTES, 'UTF-8'); ?></label>
						<label class="radio-inline"><input type="radio" name="whatsapp_recipient" value="installer"> <?php echo htmlspecialchars($whatsapp_i18n['installer'], ENT_QUOTES, 'UTF-8'); ?></label>
						<label class="radio-inline"><input type="radio" name="whatsapp_recipient" value="other"> <?php echo htmlspecialchars($whatsapp_i18n['other'], ENT_QUOTES, 'UTF-8'); ?></label>
					</div>
				</div>
				<div class="form-group" id="whatsapp_installer_group" style="display:none;">
					<label for="whatsapp_installer"><?php echo htmlspecialchars($whatsapp_i18n['installer'], ENT_QUOTES, 'UTF-8'); ?></label>
					<select id="whatsapp_installer" class="form-control"></select>
				</div>
				<div class="form-group">
					<label for="whatsapp_phone"><?php echo htmlspecialchars($whatsapp_i18n['phone'], ENT_QUOTES, 'UTF-8'); ?></label>
					<input type="text" class="form-control" id="whatsapp_phone" />
				</div>
				<div class="form-group" id="whatsapp_message_group">
					<label for="whatsapp_message"><?php echo htmlspecialchars($whatsapp_i18n['message'], ENT_QUOTES, 'UTF-8'); ?></label>
					<textarea class="form-control" id="whatsapp_message" rows="10"></textarea>
				</div>
				<div class="form-group" id="whatsapp_file_group" style="display:none;">
					<label><?php echo htmlspecialchars(whatsapp_lang_line('common_whatsapp_file', 'File'), ENT_QUOTES, 'UTF-8'); ?></label>
					<p class="help-block" id="whatsapp_file_note"><?php echo htmlspecialchars($whatsapp_i18n['fileNote'], ENT_QUOTES, 'UTF-8'); ?></p>
				</div>
				<div class="text-danger" id="whatsapp_modal_error"></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal"><?php echo htmlspecialchars($whatsapp_i18n['close'] ? $whatsapp_i18n['close'] : 'Close', ENT_QUOTES, 'UTF-8'); ?></button>
				<button type="button" class="btn btn-success" id="whatsapp_modal_open"><?php echo htmlspecialchars($whatsapp_i18n['open'], ENT_QUOTES, 'UTF-8'); ?></button>
			</div>
		</div>
	</div>
</div>
