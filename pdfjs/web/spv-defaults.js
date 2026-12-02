/**
 * WP PDF Viewer – early PDF.js AppOptions (classic script).
 *
 * Loaded before viewer.mjs so we can hook `webviewerloaded` and set options
 * before PDFViewerApplication.run(). CSP blocks inline scripts, so this file
 * must remain external.
 *
 * @package WP_PDF_Viewer
 */
(function () {
	'use strict';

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
				// Ignore localStorage prefs so site defaults always apply.
				disablePreferences: true,
				defaultZoomValue: 'page-fit',
				// 0 = auto, 1 = light, 2 = dark
				viewerCssTheme: 1,
			});
		},
		true
	);
})();
