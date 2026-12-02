/**
 * WP PDF Viewer – toolbar visibility from WordPress settings.
 *
 * Reads `spvui` query flags (ordered 0/1 string) and permanently hides
 * Manage / Add pages controls.
 *
 * Flag order: find, page_number, zoom_out, zoom_in, zoom, highlight, text, draw, tools, print, save
 *
 * @package WP_PDF_Viewer
 */
(function () {
	'use strict';

	const CONTROL_ORDER = [
		'find',
		'page_number',
		'zoom_out',
		'zoom_in',
		'zoom',
		'highlight',
		'text',
		'draw',
		'tools',
		'print',
		'save',
	];

	/**
	 * Parse spvui query param into a settings map.
	 *
	 * @return {Record<string, boolean>}
	 */
	function readSettings() {
		const params = new URLSearchParams(window.location.search);
		const raw = params.get('spvui') || '';
		const settings = {};

		CONTROL_ORDER.forEach(function (key, index) {
			settings[key] = raw.charAt(index) !== '0';
		});

		return settings;
	}

	/**
	 * Hide elements matching selectors.
	 *
	 * @param {string[]} selectors CSS selectors.
	 * @return {void}
	 */
	function hideAll(selectors) {
		selectors.forEach(function (selector) {
			document.querySelectorAll(selector).forEach(function (el) {
				el.hidden = true;
				el.setAttribute('aria-hidden', 'true');
				el.style.setProperty('display', 'none', 'important');
			});
		});
	}

	/**
	 * Hide the nearest toolbar group containing a control.
	 *
	 * @param {string} selector Child selector.
	 * @return {void}
	 */
	function hideToolbarGroup(selector) {
		const el = document.querySelector(selector);
		if (!el) {
			return;
		}
		const group = el.closest('.toolbarHorizontalGroup, .toolbarButtonWithContainer, .dropdownToolbarButton');
		if (group) {
			group.hidden = true;
			group.style.setProperty('display', 'none', 'important');
		} else {
			hideAll([selector]);
		}
	}

	/**
	 * Apply toolbar visibility.
	 *
	 * @param {Record<string, boolean>} settings UI settings.
	 * @return {void}
	 */
	function apply(settings) {
		// Always remove Manage / Add pages.
		hideAll([
			'#viewsManagerToggleButton',
			'#viewsManager',
			'#viewsManagerAddFileButton',
			'#viewsManagerAddFilePicker',
			'#viewsManagerResizer',
		]);
		hideToolbarGroup('#viewsManagerToggleButton');

		if (!settings.find) {
			hideToolbarGroup('#viewFindButton');
			hideAll(['#viewFind']);
		}

		if (!settings.page_number) {
			hideToolbarGroup('#previous');
			hideToolbarGroup('#pageNumber');
			hideAll(['#pageNumber', '#numPages', '#previous', '#next']);
		}

		if (!settings.zoom_out) {
			hideAll(['#zoomOutButton']);
		}

		if (!settings.zoom_in) {
			hideAll(['#zoomInButton']);
		}

		if (!settings.zoom_out && !settings.zoom_in) {
			const zoomPair = document.getElementById('zoomOutButton');
			if (zoomPair && zoomPair.parentElement) {
				zoomPair.parentElement.style.setProperty('display', 'none', 'important');
			}
		}

		if (!settings.zoom) {
			hideToolbarGroup('#scaleSelect');
			hideAll(['#scaleSelectContainer', '#scaleSelect']);
		}

		if (!settings.highlight) {
			hideAll(['#editorHighlight', '#editorHighlightButton', '#editorHighlightParamsToolbar']);
		}

		if (!settings.text) {
			hideAll(['#editorFreeText', '#editorFreeTextButton', '#editorFreeTextParamsToolbar']);
		}

		if (!settings.draw) {
			hideAll(['#editorInk', '#editorInkButton', '#editorInkParamsToolbar']);
		}

		if (!settings.tools) {
			hideAll(['#secondaryToolbarToggle', '#secondaryToolbarToggleButton', '#secondaryToolbar']);
		}

		if (!settings.print) {
			hideAll(['#printButton', '#secondaryPrint']);
		}

		if (!settings.save) {
			hideAll(['#downloadButton', '#secondaryDownload']);
		}

		// If annotation editors are all off, hide remaining editor chrome (incl. stamp / images).
		if (!settings.highlight && !settings.text && !settings.draw) {
			hideAll(['#editorModeButtons', '#editorModeSeparator', '#editorStamp', '#editorSignature']);
		}
	}

	function boot() {
		apply(readSettings());
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot, true);
	} else {
		boot();
	}

	document.addEventListener(
		'webviewerloaded',
		function () {
			window.setTimeout(boot, 0);
			window.setTimeout(boot, 250);
		},
		true
	);
})();
