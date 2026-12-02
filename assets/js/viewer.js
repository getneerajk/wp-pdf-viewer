/**
 * WP PDF Viewer – parent-page bridge for iframe messages.
 *
 * @package WP_PDF_Viewer
 */
(function () {
	'use strict';

	const i18n = (window.spvViewer && window.spvViewer.i18n) || {};

	/**
	 * Find the viewer wrapper that owns an iframe window.
	 *
	 * @param {MessageEvent} event Message event.
	 * @return {HTMLElement|null}
	 */
	function findWrap(event) {
		const iframes = document.querySelectorAll('.spv-viewer-iframe');
		for (let i = 0; i < iframes.length; i++) {
			if (iframes[i].contentWindow === event.source) {
				return iframes[i].closest('.spv-viewer-wrap');
			}
		}
		return null;
	}

	/**
	 * Show a transient status message on a viewer wrapper.
	 *
	 * @param {HTMLElement} wrap Viewer wrap.
	 * @param {string} message Message text.
	 * @param {number} [duration=5000] Display duration in ms.
	 * @return {void}
	 */
	function showMessage(wrap, message, duration) {
		if (!wrap || !message) {
			return;
		}

		const el = wrap.querySelector('.spv-viewer-message');
		if (!el) {
			return;
		}

		el.textContent = message;
		el.hidden = false;

		window.clearTimeout(wrap._spvMessageTimer);
		wrap._spvMessageTimer = window.setTimeout(function () {
			el.hidden = true;
			el.textContent = '';
		}, typeof duration === 'number' ? duration : 5000);
	}

	/**
	 * Restore the wrapper to the full content column width.
	 *
	 * @param {HTMLElement} wrap Viewer wrap.
	 * @return {void}
	 */
	function resetFitWidth(wrap) {
		wrap.style.width = '';
		wrap.style.maxWidth = '';
		wrap.classList.remove('spv-has-fit-width');
	}

	/**
	 * Constrain the wrapper to the fitted PDF page width.
	 *
	 * @param {HTMLElement} wrap Viewer wrap.
	 * @param {number} width Page width in CSS pixels.
	 * @return {void}
	 */
	function applyFitWidth(wrap, width) {
		const parent = wrap.parentElement;
		const available = parent ? parent.getBoundingClientRect().width : 0;
		const next = Math.max(280, Math.ceil(width));
		const capped = available > 0 ? Math.min(next, Math.floor(available)) : next;

		wrap.style.width = capped + 'px';
		wrap.style.maxWidth = '100%';
		wrap.classList.add('spv-has-fit-width');
	}

	window.addEventListener('message', function (event) {
		const data = event.data;
		if (!data || data.source !== 'spv-bridge' || typeof data.type !== 'string') {
			return;
		}

		const wrap = findWrap(event);
		if (!wrap) {
			return;
		}

		switch (data.type) {
			case 'section-not-found':
				showMessage(wrap, i18n.sectionNotFound || 'Section not found in this document.');
				break;
			case 'no-extractable-text':
				showMessage(wrap, i18n.noText || 'This PDF has no extractable text. Section navigation is unavailable.', 8000);
				break;
			case 'password-required':
				showMessage(wrap, i18n.passwordRequired || 'This PDF is password-protected and cannot be opened.', 8000);
				break;
			case 'invalid-page':
				showMessage(wrap, i18n.invalidPage || 'The requested page is outside the document range.');
				break;
			case 'load-error':
				showMessage(wrap, data.message || i18n.loadError || 'The PDF could not be loaded.', 8000);
				break;
			case 'section-found':
				break;
			case 'page-fit-reset':
				if (wrap.getAttribute('data-spv-width-mode') === 'fit') {
					resetFitWidth(wrap);
				}
				break;
			case 'page-fit-size':
				if (
					wrap.getAttribute('data-spv-width-mode') === 'fit' &&
					typeof data.width === 'number' &&
					data.width > 0
				) {
					applyFitWidth(wrap, data.width);
				}
				break;
			default:
				break;
		}
	});
})();
