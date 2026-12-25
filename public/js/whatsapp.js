(function($) {
	'use strict';

	if(window.OSPOS_WHATSAPP_READY) {
		return;
	}
	window.OSPOS_WHATSAPP_READY = true;

	var installersLoaded = false;
	var installers = [];
	var currentCustomerPhone = '';
	var currentCustomerName = '';

	function cfg() {
		return window.OSPOS_WHATSAPP || {};
	}

	function t(key, fallback) {
		var i18n = cfg().i18n || {};
		return i18n[key] ? i18n[key] : fallback;
	}

	function digitsOnly(value) {
		return String(value || '').replace(/\D+/g, '');
	}

	function normalizePhone(phone) {
		var digits = digitsOnly(phone);
		var country = digitsOnly(cfg().countryCode || '92');

		if(!digits) {
			return '';
		}

		if(digits.indexOf('00') === 0) {
			digits = digits.substring(2);
		}

		if(digits.charAt(0) === '0' && digits.length >= 10) {
			digits = country + digits.substring(1);
		} else if(digits.length === 10 && digits.charAt(0) === '3') {
			digits = country + digits;
		}

		return digits;
	}

	function collapseText(text) {
		return String(text || '')
			.replace(/\u00a0/g, ' ')
			.replace(/[ \t]+\n/g, '\n')
			.replace(/\n{3,}/g, '\n\n')
			.replace(/[ \t]{2,}/g, ' ')
			.trim();
	}

	function collectPageText() {
		var $src = $('#receipt_wrapper, #page-wrap, #ledger-report, table.detailed-report, #table_holder, #chart1').first();
		var $clone;

		if(!$src.length) {
			$src = $('.container .row .col-xs-12').first();
		}

		$clone = $src.clone();
		$clone.find('.print_hide, script, style, noscript, .modal, #control_buttons, .btn, button, .fixed-table-toolbar, .fixed-table-pagination, .pagination, input, select, textarea').remove();

		var heading = collapseText(($('#page_title').text() || '') + '\n' + ($('#page_subtitle').text() || ''));
		var summary = collapseText($('#report_summary').text() || '');
		var body = collapseText($clone.text());
		var parts = [];

		if(heading) {
			parts.push(heading);
		}
		if(body) {
			parts.push(body);
		}
		if(summary) {
			parts.push(summary);
		}

		return parts.join('\n\n');
	}

	function buildMessage(docType, customMessage, contactName) {
		var company = cfg().company || '';
		var titleMap = {
			receipt: 'Sale Receipt',
			invoice: 'Invoice',
			quote: 'Quotation',
			task: 'Task',
			report: 'Report',
			contact: 'Message'
		};
		var heading = titleMap[docType] || 'Document';
		var body = customMessage ? customMessage : '';
		var parts = [];

		if(!body) {
			if(docType === 'contact') {
				body = contactName ? ('Assalam o Alaikum ' + contactName) : '';
			} else {
				body = collectPageText();
			}
		}

		if(company) {
			parts.push('*' + company + '*');
		}
		parts.push(heading);
		if(body) {
			parts.push('');
			parts.push(body);
		}

		var message = parts.join('\n');
		if(message.length > 3500) {
			message = message.substring(0, 3490) + '\n...';
		}

		return message;
	}

	function selectedRecipient() {
		return $('input[name="whatsapp_recipient"]:checked').val() || 'customer';
	}

	function fillInstallerSelect() {
		var $select = $('#whatsapp_installer');
		$select.empty();
		$select.append($('<option></option>').val('').text(t('chooseInstaller', 'Select installer')));

		$.each(installers, function(_, installer) {
			var label = installer.name + (installer.phone ? ' [' + installer.phone + ']' : '');
			$select.append(
				$('<option></option>')
					.val(installer.id)
					.attr('data-phone', installer.phone || '')
					.attr('data-name', installer.name || '')
					.text(label)
			);
		});
	}

	function loadInstallers(done) {
		if(installersLoaded) {
			done();
			return;
		}

		$.getJSON(cfg().installersUrl, function(response) {
			installers = $.isArray(response) ? response : [];
			installersLoaded = true;
			fillInstallerSelect();
			done();
		}).fail(function() {
			installers = [];
			installersLoaded = true;
			fillInstallerSelect();
			done();
		});
	}

	function applyRecipient() {
		var type = selectedRecipient();
		$('#whatsapp_modal_error').text('');

		if(type === 'installer') {
			$('#whatsapp_installer_group').show();
			var $opt = $('#whatsapp_installer option:selected');
			$('#whatsapp_phone').val($opt.attr('data-phone') || '');
		} else {
			$('#whatsapp_installer_group').hide();
			if(type === 'customer') {
				$('#whatsapp_phone').val(currentCustomerPhone);
			}
		}
	}

	function openModal(options) {
		currentCustomerPhone = options.phone || '';
		currentCustomerName = options.name || '';

		loadInstallers(function() {
			$('input[name="whatsapp_recipient"][value="customer"]').prop('checked', true);
			$('#whatsapp_phone').val(currentCustomerPhone);
			$('#whatsapp_message').val(buildMessage(options.doc || 'document', options.message || '', options.name || ''));
			$('#whatsapp_modal_error').text('');
			$('#whatsapp_installer_group').hide();
			$('#whatsapp_modal').modal('show');
		});
	}

	function openWhatsApp(phone, text) {
		var digits = normalizePhone(phone);
		var url = digits
			? 'https://wa.me/' + digits + '?text=' + encodeURIComponent(text)
			: 'https://wa.me/?text=' + encodeURIComponent(text);

		window.open(url, '_blank');
	}

	$(document).on('click', '.whatsapp-send-btn', function(event) {
		event.preventDefault();
		var $btn = $(this);
		openModal({
			phone: $btn.attr('data-phone') || '',
			name: $btn.attr('data-name') || '',
			doc: $btn.attr('data-doc') || 'document',
			message: $btn.attr('data-message') || ''
		});
	});

	$(document).on('change', 'input[name="whatsapp_recipient"]', applyRecipient);
	$(document).on('change', '#whatsapp_installer', applyRecipient);

	$(document).on('click', '#whatsapp_modal_open', function() {
		var phone = $.trim($('#whatsapp_phone').val());
		var message = $('#whatsapp_message').val();
		var type = selectedRecipient();

		if(type === 'installer' && !$('#whatsapp_installer').val()) {
			$('#whatsapp_modal_error').text(t('chooseInstaller', 'Select installer'));
			return;
		}

		if(!normalizePhone(phone)) {
			if(!window.confirm(t('openAnyway', 'Open WhatsApp without a number?'))) {
				$('#whatsapp_modal_error').text(t('noPhone', 'Enter a mobile number, or open WhatsApp and choose a chat.'));
				return;
			}
		}

		openWhatsApp(phone, message);
		$('#whatsapp_modal').modal('hide');
	});
})(jQuery);
