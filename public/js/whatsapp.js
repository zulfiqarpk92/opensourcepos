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
	var currentDocType = 'document';
	var sending = false;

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

	function isFileDocument(docType) {
		return docType === 'receipt' || docType === 'invoice' || docType === 'quote' || docType === 'report';
	}

	function docTitle(docType) {
		var titleMap = {
			receipt: 'Sale Receipt',
			invoice: 'Invoice',
			quote: 'Quotation',
			task: 'Task',
			report: 'Report',
			contact: 'Message'
		};
		return titleMap[docType] || 'Document';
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
		var heading = docTitle(docType);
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

		updateModalMode();
	}

	function updateModalMode() {
		var fileMode = isFileDocument(currentDocType);
		$('#whatsapp_message_group').toggle(!fileMode);
		$('#whatsapp_file_group').toggle(fileMode);
	}

	function openModal(options) {
		currentCustomerPhone = options.phone || '';
		currentCustomerName = options.name || '';
		currentDocType = options.doc || 'document';

		loadInstallers(function() {
			$('input[name="whatsapp_recipient"][value="customer"]').prop('checked', true);
			$('#whatsapp_phone').val(currentCustomerPhone);
			$('#whatsapp_message').val(buildMessage(currentDocType, options.message || '', options.name || ''));
			$('#whatsapp_file_note').text(t('fileNote', '1 page will be sent as JPG. More than 1 page will be sent as PDF.'));
			$('#whatsapp_modal_error').text('');
			$('#whatsapp_installer_group').hide();
			updateModalMode();
			$('#whatsapp_modal').modal('show');
		});
	}

	function openWhatsApp(phone, text) {
		var digits = normalizePhone(phone);
		var url = digits
			? 'https://wa.me/' + digits + '?text=' + encodeURIComponent(text || '')
			: 'https://wa.me/?text=' + encodeURIComponent(text || '');

		window.open(url, '_blank');
	}

	function getJsPdf() {
		if(window.jsPDF) {
			return window.jsPDF;
		}
		if(window.jspdf && window.jspdf.jsPDF) {
			return window.jspdf.jsPDF;
		}
		return null;
	}

	function getCaptureSource() {
		var selectors = ['#receipt_wrapper', '#page-wrap', '#ledger-report', 'table.detailed-report', '#table_holder', '#chart1'];
		var i;
		for(i = 0; i < selectors.length; i++) {
			var el = document.querySelector(selectors[i]);
			if(el) {
				return el;
			}
		}
		return document.querySelector('.container .row .col-xs-12');
	}

	function expandReportTables() {
		var $table = $('#table');
		var state = null;

		if($table.length && typeof $table.bootstrapTable === 'function' && $table.data('bootstrap.table')) {
			var opts = $table.bootstrapTable('getOptions') || {};
			state = {
				pagination: opts.pagination,
				pageSize: opts.pageSize
			};
			$table.bootstrapTable('refreshOptions', {
				pagination: false,
				pageSize: opts.totalRows || 10000
			});
		}

		return state;
	}

	function restoreReportTables(state) {
		var $table = $('#table');
		if(state && $table.length && typeof $table.bootstrapTable === 'function') {
			$table.bootstrapTable('refreshOptions', {
				pagination: state.pagination,
				pageSize: state.pageSize
			});
		}
	}

	function prepareCaptureNode() {
		var source = getCaptureSource();
		var holder;
		var clone;
		var heading;

		if(!source) {
			return null;
		}

		holder = document.createElement('div');
		holder.id = 'whatsapp_capture_holder';
		clone = source.cloneNode(true);
		$(clone).find('.print_hide, script, noscript, .modal, #control_buttons, .btn, button, .fixed-table-toolbar, .fixed-table-pagination, .pagination, input, select, textarea').remove();

		heading = collapseText(($('#page_title').text() || '') + '\n' + ($('#page_subtitle').text() || ''));
		if(heading && !$(clone).find('#receipt_wrapper, #page-wrap').length && source.id !== 'receipt_wrapper' && source.id !== 'page-wrap') {
			var title = document.createElement('div');
			title.className = 'whatsapp-capture-title';
			title.textContent = heading;
			holder.appendChild(title);
		}

		holder.appendChild(clone);

		var summary = document.getElementById('report_summary');
		if(summary) {
			holder.appendChild(summary.cloneNode(true));
		}

		document.body.appendChild(holder);
		return holder;
	}

	function renderCanvas(element) {
		return new Promise(function(resolve, reject) {
			if(typeof window.html2canvas !== 'function') {
				reject(new Error(t('fileError', 'Could not create the receipt file.')));
				return;
			}

			var options = {
				backgroundColor: '#ffffff',
				scale: 2,
				useCORS: true,
				logging: false,
				onrendered: function(canvas) {
					resolve(canvas);
				}
			};

			try {
				var settled = false;
				options.onrendered = function(canvas) {
					if(!settled) {
						settled = true;
						resolve(canvas);
					}
				};
				var result = window.html2canvas(element, options);
				if(result && typeof result.then === 'function') {
					result.then(function(canvas) {
						if(!settled) {
							settled = true;
							resolve(canvas);
						}
					}, function(err) {
						if(!settled) {
							settled = true;
							reject(err);
						}
					});
				}
			} catch(err) {
				reject(err);
			}
		});
	}

	function canvasToBlob(canvas, type, quality) {
		return new Promise(function(resolve, reject) {
			if(canvas.toBlob) {
				canvas.toBlob(function(blob) {
					if(blob) {
						resolve(blob);
					} else {
						reject(new Error(t('fileError', 'Could not create the receipt file.')));
					}
				}, type, quality);
				return;
			}

			try {
				var dataUrl = canvas.toDataURL(type, quality);
				var parts = dataUrl.split(',');
				var binary = atob(parts[1]);
				var array = new Uint8Array(binary.length);
				var i;
				for(i = 0; i < binary.length; i++) {
					array[i] = binary.charCodeAt(i);
				}
				resolve(new Blob([array], { type: type }));
			} catch(err) {
				reject(err);
			}
		});
	}

	function sliceCanvas(source, startY, height) {
		var page = document.createElement('canvas');
		page.width = source.width;
		page.height = height;
		var ctx = page.getContext('2d');
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, page.width, page.height);
		ctx.drawImage(source, 0, startY, source.width, height, 0, 0, source.width, height);
		return page;
	}

	function buildPdfFromCanvas(canvas) {
		var JsPDF = getJsPdf();
		if(!JsPDF) {
			throw new Error(t('fileError', 'Could not create the receipt file.'));
		}

		var pdf = new JsPDF('p', 'mm', 'a4');
		var pageWidth = 210;
		var pageHeight = 297;
		var imgWidth = pageWidth;
		var pageCanvasHeight = Math.floor(canvas.width * pageHeight / pageWidth);
		var rendered = 0;
		var pageIndex = 0;

		while(rendered < canvas.height) {
			var sliceHeight = Math.min(pageCanvasHeight, canvas.height - rendered);
			var pageCanvas = sliceCanvas(canvas, rendered, sliceHeight);
			var imgData = pageCanvas.toDataURL('image/jpeg', 0.92);
			var imgHeight = sliceHeight * imgWidth / canvas.width;

			if(pageIndex > 0) {
				pdf.addPage();
			}
			pdf.addImage(imgData, 'JPEG', 0, 0, imgWidth, imgHeight);
			rendered += sliceHeight;
			pageIndex += 1;
		}

		return {
			blob: pdf.output('blob'),
			pages: pageIndex
		};
	}

	function makeFile(blob, name, type) {
		try {
			return new File([blob], name, { type: type });
		} catch(err) {
			blob.name = name;
			return blob;
		}
	}

	function safeFileName(docType, extension) {
		var stamp = ($('#sale_id').text() || $('#page_title').text() || docTitle(docType)).replace(/[^\w\-]+/g, '_');
		return docTitle(docType).replace(/\s+/g, '_') + '_' + stamp + '.' + extension;
	}

	function createDocumentFile() {
		var tableState = expandReportTables();

		return new Promise(function(resolve, reject) {
			setTimeout(function() {
				var holder = prepareCaptureNode();
				if(!holder) {
					restoreReportTables(tableState);
					reject(new Error(t('fileError', 'Could not create the receipt file.')));
					return;
				}

				renderCanvas(holder).then(function(canvas) {
					var pageHeightPx = Math.max(1, Math.round(canvas.width * 297 / 210));
					var pages = Math.ceil(canvas.height / pageHeightPx);
					var filePromise;

					if(pages <= 1) {
						filePromise = canvasToBlob(canvas, 'image/jpeg', 0.92).then(function(blob) {
							return makeFile(blob, safeFileName(currentDocType, 'jpg'), 'image/jpeg');
						});
					} else {
						filePromise = Promise.resolve().then(function() {
							var pdf = buildPdfFromCanvas(canvas);
							return makeFile(pdf.blob, safeFileName(currentDocType, 'pdf'), 'application/pdf');
						});
					}

					return filePromise;
				}).then(function(file) {
					if(holder && holder.parentNode) {
						holder.parentNode.removeChild(holder);
					}
					restoreReportTables(tableState);
					resolve(file);
				}).catch(function(err) {
					if(holder && holder.parentNode) {
						holder.parentNode.removeChild(holder);
					}
					restoreReportTables(tableState);
					reject(err);
				});
			}, 250);
		});
	}

	function downloadFile(file) {
		if(window.saveAs) {
			window.saveAs(file, file.name);
			return;
		}

		var url = URL.createObjectURL(file);
		var link = document.createElement('a');
		link.href = url;
		link.download = file.name;
		document.body.appendChild(link);
		link.click();
		document.body.removeChild(link);
		setTimeout(function() {
			URL.revokeObjectURL(url);
		}, 1000);
	}

	function sendDocumentFile(phone) {
		var caption = docTitle(currentDocType);
		if(cfg().company) {
			caption = cfg().company + ' - ' + caption;
		}

		$('#whatsapp_modal_error').text(t('preparingFile', 'Preparing JPG/PDF file...'));
		$('#whatsapp_modal_open').prop('disabled', true);

		return createDocumentFile().then(function(file) {
			var shareData = { files: [file], title: caption, text: caption };

			if(navigator.canShare && navigator.canShare(shareData) && navigator.share) {
				return navigator.share(shareData).catch(function() {
					downloadFile(file);
				}).then(function() {
					openWhatsApp(phone, caption + '\nPlease find the attached ' + (file.type === 'application/pdf' ? 'PDF' : 'JPG') + ' file.');
				});
			}

			downloadFile(file);
			openWhatsApp(phone, caption + '\nPlease find the attached ' + (file.type === 'application/pdf' ? 'PDF' : 'JPG') + ' file.');
		}).then(function() {
			$('#whatsapp_modal_open').prop('disabled', false);
			$('#whatsapp_modal').modal('hide');
		}).catch(function(err) {
			$('#whatsapp_modal_open').prop('disabled', false);
			$('#whatsapp_modal_error').text((err && err.message) ? err.message : t('fileError', 'Could not create the receipt file.'));
		});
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
		var fileMode = isFileDocument(currentDocType);

		if(sending) {
			return;
		}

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

		if(fileMode) {
			sending = true;
			sendDocumentFile(phone).then(function() {
				sending = false;
			});
			return;
		}

		openWhatsApp(phone, message);
		$('#whatsapp_modal').modal('hide');
	});
})(jQuery);
