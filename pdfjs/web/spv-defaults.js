/**
 * WP PDF Viewer – early PDF.js AppOptions (classic script).
 *
 * Loaded before viewer.mjs so we can hook `webviewerloaded` and set options
 * before PDFViewerApplication.run(). CSP blocks inline scripts, so this file
 * must remain external.
 *
 * Reads optional `spvzoom` query param from WordPress settings.
 *
 * @package WP_PDF_Viewer
 */
(function () {
	'use strict';

	const ALLOWED_ZOOM = {
		auto: true,
		'page-actual': true,
		'page-fit': true,
		'page-width': true,
		'0.5': true,
		'0.75': true,
		'1': true,
		'1.25': true,
		'1.5': true,
		'2': true,
	};

	/**
	 * @return {string}
	 */
	function readZoom() {
		try {
			const params = new URLSearchParams(window.location.search);
			const zoom = params.get('spvzoom') || 'page-fit';
			return ALLOWED_ZOOM[zoom] ? zoom : 'page-fit';
		} catch (err) {
			return 'page-fit';
		}
	}

	document.addEventListener(
		'webviewerloaded',
		function () {
			const options =
				window.PDFViewerApplicationOptions ||
				(window.PDFViewerApplication && window.PDFViewerApplicationOptions);

			if (!options || typeof options.setAll !== 'function') {
				return;
			}

			options.setAll({
				disablePreferences: true,
				defaultZoomValue: readZoom(),
				viewerCssTheme: 1,
			});
		},
		true
	);
})();
