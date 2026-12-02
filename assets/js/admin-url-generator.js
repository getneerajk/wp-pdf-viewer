/**
 * WP PDF Viewer – admin URL generator (media picker + copy).
 *
 * @package WP_PDF_Viewer
 */
(function ($) {
	'use strict';

	const i18n = (window.spvUrlGenerator && window.spvUrlGenerator.i18n) || {};
	let frame = null;

	/**
	 * Copy text from an input by id.
	 *
	 * @param {string} inputId Input element id.
	 * @param {HTMLElement} button Copy button.
	 * @return {void}
	 */
	function copyField(inputId, button) {
		const input = document.getElementById(inputId);
		if (!input) {
			return;
		}

		const value = input.value;
		const restore = function () {
			window.setTimeout(function () {
				button.textContent = i18n.copy || 'Copy';
			}, 1500);
		};

		const onSuccess = function () {
			button.textContent = i18n.copied || 'Copied!';
			restore();
		};

		const onFail = function () {
			input.focus();
			input.select();
			button.textContent = i18n.copyFailed || 'Could not copy. Select the text and copy manually.';
			restore();
		};

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(value).then(onSuccess).catch(onFail);
			return;
		}

		input.focus();
		input.select();
		try {
			if (document.execCommand('copy')) {
				onSuccess();
			} else {
				onFail();
			}
		} catch (err) {
			onFail();
		}
	}

	$(function () {
		$('#spv-select-pdf').on('click', function (event) {
			event.preventDefault();

			if (frame) {
				frame.open();
				return;
			}

			frame = wp.media({
				title: i18n.selectPdf || 'Select PDF',
				button: {
					text: i18n.usePdf || 'Use this PDF',
				},
				library: {
					type: 'application/pdf',
				},
				multiple: false,
			});

			frame.on('select', function () {
				const attachment = frame.state().get('selection').first().toJSON();
				const id = attachment && attachment.id ? String(attachment.id) : '';
				const label =
					(attachment && (attachment.title || attachment.filename)) ||
					(id ? '#' + id : '');

				$('#spv-file-id').val(id);
				$('#spv-file-label').text(label);
				$('#spv-select-pdf').text(i18n.changePdf || 'Change PDF');
			});

			frame.open();
		});

		$(document).on('click', '.spv-copy-btn', function (event) {
			event.preventDefault();
			const target = this.getAttribute('data-spv-copy-target');
			if (target) {
				copyField(target, this);
			}
		});

		$('#spv-url-generator-form').on('submit', function (event) {
			const fileId = parseInt($('#spv-file-id').val(), 10) || 0;
			if (fileId <= 0) {
				event.preventDefault();
				window.alert(i18n.noFile || 'Please select a PDF file.');
				return;
			}

			const pageVal = String($('#spv-pdfpage').val() || '').trim();
			if (pageVal !== '' && (!/^\d+$/.test(pageVal) || parseInt(pageVal, 10) < 1)) {
				event.preventDefault();
				window.alert(i18n.invalidPage || 'Page must be a positive number.');
			}
		});
	});
})(jQuery);
