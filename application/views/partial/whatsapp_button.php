<?php
$phone = isset($whatsapp_phone) ? $whatsapp_phone : '';
$name = isset($whatsapp_name) ? $whatsapp_name : '';
$doc = isset($whatsapp_doc) ? $whatsapp_doc : 'document';
$message = isset($whatsapp_message) ? $whatsapp_message : '';
$label = whatsapp_lang_line('common_whatsapp', 'WhatsApp');
$btn_class = isset($whatsapp_btn_class) ? $whatsapp_btn_class : 'btn btn-success btn-sm';
?>
<button type="button" class="<?php echo $btn_class; ?> whatsapp-send-btn print_hide"
	data-phone="<?php echo htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'); ?>"
	data-name="<?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>"
	data-doc="<?php echo htmlspecialchars($doc, ENT_QUOTES, 'UTF-8'); ?>"
	<?php if($message !== ''): ?>data-message="<?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>
	title="<?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>">
	<span class="glyphicon glyphicon-comment">&nbsp;</span><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
</button>
