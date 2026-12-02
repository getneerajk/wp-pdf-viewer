/**
 * WP PDF Viewer bridge for Mozilla PDF.js.
 *
 * Hooks PDFViewerApplication to provide:
 * - URL hash page navigation (native + validation)
 * - Custom section deep-linking with exact-position scroll + highlight
 * - Bookmark / named-destination preference over text search
 * - Parent-window messaging for user-facing notices
 *
 * Do not modify PDF.js core files; this module is loaded alongside viewer.mjs.
 */

const HIGHLIGHT_CLASS = 'spv-section-highlight';
const MESSAGE_SOURCE = 'spv-bridge';

/**
 * Parse the viewer location hash into a map.
 *
 * @param {string} hash Location hash.
 * @return {Map<string, string>}
 */
function parseHash(hash) {
	const map = new Map();
	const raw = String(hash || '').replace(/^#/, '');
	if (!raw) {
		return map;
	}

	for (const part of raw.split('&')) {
		if (!part) {
			continue;
		}
		const eq = part.indexOf('=');
		if (eq === -1) {
			map.set(decodeURIComponent(part), '');
			continue;
		}
		const key = decodeURIComponent(part.slice(0, eq));
		const value = decodeURIComponent(part.slice(eq + 1));
		map.set(key, value);
	}

	return map;
}

/**
 * Normalize extracted PDF text.
 *
 * @param {string} value Raw text.
 * @return {string}
 */
function normalizeText(value) {
	return String(value || '')
		.replace(/\u00ad/g, '')
		.replace(/[\u2018\u2019]/g, "'")
		.replace(/[\u201c\u201d]/g, '"')
		.replace(/[\u2013\u2014]/g, '-')
		.replace(/\s+/g, ' ')
		.trim();
}

/**
 * Score a candidate against the requested section.
 *
 * @param {string} candidate Candidate text.
 * @param {string} needle Requested section.
 * @return {number}
 */
function scoreMatch(candidate, needle) {
	const c = normalizeText(candidate);
	const n = normalizeText(needle);

	if (!c || !n) {
		return 0;
	}

	if (c === String(needle).trim()) {
		return 400;
	}

	if (c === n) {
		return 300;
	}

	const cLower = c.toLowerCase();
	const nLower = n.toLowerCase();

	if (cLower === nLower) {
		return 200;
	}

	if (cLower.includes(nLower)) {
		const brevity = Math.max(0, 80 - Math.min(80, c.length));
		return 100 + brevity;
	}

	return 0;
}

/**
 * Post a message to the parent WordPress page when embedded.
 *
 * @param {string} type Message type.
 * @param {Record<string, unknown>} [payload] Extra fields.
 * @return {void}
 */
function postToParent(type, payload = {}) {
	try {
		if (window.parent && window.parent !== window) {
			window.parent.postMessage(
				Object.assign({ source: MESSAGE_SOURCE, type }, payload),
				'*'
			);
		}
	} catch (err) {
		// Ignore cross-origin postMessage failures.
	}
}

/**
 * Show an in-viewer toast near the bottom of the viewer.
 *
 * @param {string} message Message text.
 * @param {number} [duration=5000] Duration in ms.
 * @return {void}
 */
function showToast(message, duration = 5000) {
	let toast = document.getElementById('spv-toast');
	if (!toast) {
		toast = document.createElement('div');
		toast.id = 'spv-toast';
		toast.setAttribute('role', 'status');
		toast.setAttribute('aria-live', 'polite');
		document.body.appendChild(toast);
	}

	toast.textContent = message;
	toast.classList.add('is-visible');

	window.clearTimeout(showToast._timer);
	showToast._timer = window.setTimeout(() => {
		toast.classList.remove('is-visible');
	}, duration);
}

/**
 * Ensure highlight + toast styles exist (CSP allows style-src self + unsafe-inline).
 *
 * @return {void}
 */
function ensureStyles() {
	if (document.getElementById('spv-bridge-styles')) {
		return;
	}

	const style = document.createElement('style');
	style.id = 'spv-bridge-styles';
	style.textContent = `
		:root, html {
			color-scheme: only light;
			--body-bg-color: #f4f4f5;
			--toolbar-bg-color: #f9f9fa;
			--toolbar-border-color: #d7d7db;
			--sidebar-narrow-bg-color: rgb(244 244 245 / 0.95);
			--sidebar-toolbar-bg-color: #f5f6f7;
			--field-bg-color: #ffffff;
			--field-border-color: #bbbbbc;
			--dropdown-btn-bg-color: #d7d7db;
			--doorhanger-bg-color: #ffffff;
			--main-color: #0c0c0d;
		}
		html, body,
		#outerContainer,
		#mainContainer,
		#viewerContainer,
		#sidebarContainer {
			background-color: #f4f4f5 !important;
			color-scheme: only light;
		}
		#toolbarContainer,
		.toolbar {
			background-color: #f9f9fa !important;
		}
		.${HIGHLIGHT_CLASS} {
			position: absolute;
			background: rgba(255, 214, 10, 0.45);
			border: 1px solid rgba(255, 159, 10, 0.85);
			border-radius: 2px;
			pointer-events: none;
			z-index: 3;
			box-sizing: border-box;
			mix-blend-mode: multiply;
		}
		#spv-toast {
			position: fixed;
			left: 50%;
			bottom: 1.25rem;
			transform: translateX(-50%) translateY(120%);
			z-index: 100000;
			max-width: min(90vw, 32rem);
			padding: 0.65rem 1rem;
			border-radius: 0.35rem;
			background: #ffffff;
			color: #1c1c1e;
			border: 1px solid rgba(0, 0, 0, 0.12);
			font: 13px/1.4 system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
			text-align: center;
			box-shadow: 0 4px 16px rgba(0, 0, 0, 0.12);
			opacity: 0;
			transition: transform 0.2s ease, opacity 0.2s ease;
			pointer-events: none;
		}
		#spv-toast.is-visible {
			opacity: 1;
			transform: translateX(-50%) translateY(0);
		}
	`;
	document.head.appendChild(style);
}

/**
 * Wait for the next animation frame (optionally doubled).
 *
 * @param {number} [frames=1] Number of frames to wait.
 * @return {Promise<void>}
 */
function waitFrames(frames = 1) {
	return new Promise((resolve) => {
		const step = (left) => {
			if (left <= 0) {
				resolve();
				return;
			}
			requestAnimationFrame(() => step(left - 1));
		};
		step(frames);
	});
}

/** Ignore iframe resize events caused by our own parent width updates. */
let ignoreResizeUntil = 0;

/**
 * Read layout settings passed from WordPress on the viewer URL.
 *
 * @return {{zoom: string, widthMode: string}}
 */
function readLayoutSettings() {
	const allowedZoom = {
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

	let zoom = 'page-fit';
	let widthMode = 'fit';

	try {
		const params = new URLSearchParams(window.location.search);
		const z = params.get('spvzoom') || 'page-fit';
		zoom = allowedZoom[z] ? z : 'page-fit';
		widthMode = params.get('spvwidth') || 'fit';
	} catch (err) {
		// Keep defaults.
	}

	return { zoom, widthMode };
}

/**
 * Apply configured zoom, optionally lock scale, and tell the parent the page
 * width when width mode is `fit`.
 *
 * @param {object} app PDFViewerApplication.
 * @param {{resetParent?: boolean}} [opts] Options.
 * @return {Promise<void>}
 */
async function syncPageFitLayout(app, opts = {}) {
	const viewer = app.pdfViewer;
	if (!viewer || !app.pdfDocument) {
		return;
	}

	const { zoom, widthMode } = readLayoutSettings();
	const hugWidth = widthMode === 'fit';

	if (opts.resetParent && hugWidth) {
		postToParent('page-fit-reset');
		await new Promise((r) => setTimeout(r, 40));
	}

	viewer.currentScaleValue = zoom;
	await waitFrames(2);

	const pageView = viewer.getPageView(Math.max(0, (viewer.currentPageNumber || 1) - 1));
	const pageEl = pageView && pageView.div ? pageView.div : document.querySelector('#viewer .page');
	if (!pageEl) {
		return;
	}

	const numericScale = viewer.currentScale;
	if (hugWidth && Number.isFinite(numericScale) && numericScale > 0) {
		// Lock the scale factor (1 = 100%) so shrinking the parent does not re-fit.
		viewer.currentScale = numericScale;
	}

	await waitFrames(1);

	if (!hugWidth) {
		return;
	}

	const rect = pageEl.getBoundingClientRect();
	const width = Math.ceil(rect.width);
	if (width < 120 || width > 4000) {
		return;
	}

	ignoreResizeUntil = Date.now() + 600;
	postToParent('page-fit-size', {
		width,
		scale: numericScale,
	});
}

/**
 * Keep page-fit layout in sync when the browser viewport changes size.
 *
 * @param {object} app PDFViewerApplication.
 * @return {void}
 */
function bindLayoutSync(app) {
	if (bindLayoutSync._bound) {
		return;
	}
	bindLayoutSync._bound = true;

	let timer = 0;
	const schedule = () => {
		if (Date.now() < ignoreResizeUntil) {
			return;
		}
		window.clearTimeout(timer);
		timer = window.setTimeout(() => {
			syncPageFitLayout(app, { resetParent: true }).catch(() => {});
		}, 200);
	};

	window.addEventListener('resize', schedule);
}

/**
 * Clear previous section highlights.
 *
 * @return {void}
 */
function clearHighlights() {
	document.querySelectorAll('.' + HIGHLIGHT_CLASS).forEach((node) => node.remove());
}

/**
 * Wait until a page view's text layer is available.
 *
 * @param {object} app PDFViewerApplication.
 * @param {number} pageNumber 1-based page number.
 * @param {number} [timeoutMs=8000] Timeout.
 * @return {Promise<object|null>}
 */
function waitForPageView(app, pageNumber, timeoutMs = 8000) {
	return new Promise((resolve) => {
		const started = Date.now();

		const check = () => {
			const pageView = app.pdfViewer.getPageView(pageNumber - 1);
			if (pageView && pageView.div) {
				resolve(pageView);
				return;
			}
			if (Date.now() - started > timeoutMs) {
				resolve(null);
				return;
			}
			requestAnimationFrame(check);
		};

		check();
	});
}

/**
 * Build line-aware text chunks from PDF.js text content items.
 *
 * @param {object} textContent PDF.js text content.
 * @return {Array<{text: string, items: object[], x: number, y: number, width: number, height: number}>}
 */
function buildLineChunks(textContent) {
	const items = (textContent.items || []).filter((item) => item && typeof item.str === 'string');
	const lines = [];
	let current = null;

	for (const item of items) {
		const transform = item.transform || [1, 0, 0, 1, 0, 0];
		const x = transform[4];
		const y = transform[5];
		const fontHeight = Math.hypot(transform[2], transform[3]) || item.height || 10;
		const width = item.width || 0;

		const isEOL = item.hasEOL === true;

		if (!current) {
			current = {
				text: item.str,
				items: [item],
				x,
				y,
				width,
				height: fontHeight,
			};
		} else {
			const sameLine = Math.abs(current.y - y) <= Math.max(current.height, fontHeight) * 0.45;
			if (sameLine) {
				const gap = x > current.x + current.width + fontHeight * 0.15 ? ' ' : '';
				current.text += gap + item.str;
				current.items.push(item);
				current.width = Math.max(current.width, x + width - current.x);
				current.height = Math.max(current.height, fontHeight);
				current.y = Math.max(current.y, y);
			} else {
				lines.push(current);
				current = {
					text: item.str,
					items: [item],
					x,
					y,
					width,
					height: fontHeight,
				};
			}
		}

		if (isEOL && current) {
			lines.push(current);
			current = null;
		}
	}

	if (current) {
		lines.push(current);
	}

	return lines;
}

/**
 * Expand line matches to include adjacent short lines (multi-line headings).
 *
 * @param {Array} lines Line chunks.
 * @param {number} index Match index.
 * @param {string} needle Section needle.
 * @return {{text: string, x: number, y: number, width: number, height: number, items: object[]}}
 */
function expandMatch(lines, index, needle) {
	const base = lines[index];
	let text = base.text;
	let x = base.x;
	let y = base.y;
	let width = base.width;
	let height = base.height;
	const items = base.items.slice();

	// Prefer the single line if it already matches well.
	if (scoreMatch(text, needle) >= 200) {
		return { text, x, y, width, height, items };
	}

	// Try combining with the next line for wrapped headings.
	if (index + 1 < lines.length) {
		const combined = normalizeText(text + ' ' + lines[index + 1].text);
		if (scoreMatch(combined, needle) > scoreMatch(text, needle)) {
			const next = lines[index + 1];
			text = text + ' ' + next.text;
			x = Math.min(x, next.x);
			y = Math.max(y, next.y);
			width = Math.max(width, next.x + next.width - x);
			height = Math.max(height, y - Math.min(base.y - base.height, next.y - next.height) + Math.max(base.height, next.height));
			items.push(...next.items);
		}
	}

	return { text, x, y, width, height, items };
}

/**
 * Collect outline titles recursively.
 *
 * @param {Array|null} outline PDF outline.
 * @param {Array} [acc] Accumulator.
 * @return {Array<{title: string, dest: *}>}
 */
function flattenOutline(outline, acc = []) {
	if (!Array.isArray(outline)) {
		return acc;
	}

	for (const entry of outline) {
		if (entry && typeof entry.title === 'string') {
			acc.push({ title: entry.title, dest: entry.dest });
		}
		if (entry && entry.items) {
			flattenOutline(entry.items, acc);
		}
	}

	return acc;
}

/**
 * Resolve an outline destination to page number + PDF coordinates.
 *
 * @param {object} pdfDocument PDFDocumentProxy.
 * @param {*} dest Destination (string name or explicit array).
 * @return {Promise<{pageNumber: number, x: number|null, y: number|null}|null>}
 */
async function resolveDestination(pdfDocument, dest) {
	let explicit = dest;

	if (typeof dest === 'string') {
		explicit = await pdfDocument.getDestination(dest);
	}

	if (!Array.isArray(explicit) || !explicit.length) {
		return null;
	}

	const ref = explicit[0];
	let pageNumber;

	if (typeof ref === 'object' && ref !== null) {
		pageNumber = (await pdfDocument.getPageIndex(ref)) + 1;
	} else if (Number.isInteger(ref)) {
		pageNumber = ref + 1;
	} else {
		return null;
	}

	const viewType = explicit[1];
	let x = null;
	let y = null;

	if (viewType && typeof viewType === 'object' && viewType.name === 'XYZ') {
		x = typeof explicit[2] === 'number' ? explicit[2] : null;
		y = typeof explicit[3] === 'number' ? explicit[3] : null;
	} else if (viewType && typeof viewType === 'object' && (viewType.name === 'FitH' || viewType.name === 'FitBH')) {
		y = typeof explicit[2] === 'number' ? explicit[2] : null;
	} else if (viewType && typeof viewType === 'object' && viewType.name === 'FitR') {
		x = typeof explicit[2] === 'number' ? explicit[2] : null;
		y = typeof explicit[5] === 'number' ? explicit[5] : (typeof explicit[3] === 'number' ? explicit[3] : null);
	}

	return { pageNumber, x, y, destArray: explicit };
}

/**
 * Try to navigate using PDF bookmarks / named destinations.
 *
 * @param {object} app PDFViewerApplication.
 * @param {string} section Section query.
 * @param {number|null} preferredPage Preferred page.
 * @return {Promise<object|null>} Match info or null.
 */
async function matchOutline(app, section, preferredPage) {
	const pdfDocument = app.pdfDocument;
	if (!pdfDocument) {
		return null;
	}

	let outline = null;
	try {
		outline = await pdfDocument.getOutline();
	} catch (err) {
		outline = null;
	}

	const entries = flattenOutline(outline);
	if (!entries.length) {
		// Named destination fallback: try the section string as a name.
		try {
			const named = await pdfDocument.getDestination(section);
			if (named) {
				const resolved = await resolveDestination(pdfDocument, named);
				if (resolved) {
					return {
						source: 'nameddest',
						pageNumber: resolved.pageNumber,
						x: resolved.x,
						y: resolved.y,
						destArray: resolved.destArray,
						text: section,
						score: 450,
					};
				}
			}
		} catch (err) {
			// Not a named destination.
		}
		return null;
	}

	const candidates = [];

	for (const entry of entries) {
		const score = scoreMatch(entry.title, section);
		if (score <= 0) {
			continue;
		}

		try {
			const resolved = await resolveDestination(pdfDocument, entry.dest);
			if (!resolved) {
				continue;
			}

			let proximity = 0;
			if (preferredPage) {
				const distance = Math.abs(resolved.pageNumber - preferredPage);
				proximity = Math.max(0, 40 - distance);
			}

			candidates.push({
				source: 'outline',
				pageNumber: resolved.pageNumber,
				x: resolved.x,
				y: resolved.y,
				destArray: resolved.destArray,
				text: entry.title,
				score: score + proximity,
			});
		} catch (err) {
			// Skip broken destinations.
		}
	}

	if (!candidates.length) {
		return null;
	}

	candidates.sort((a, b) => {
		if (b.score !== a.score) {
			return b.score - a.score;
		}
		if (preferredPage) {
			const da = Math.abs(a.pageNumber - preferredPage);
			const db = Math.abs(b.pageNumber - preferredPage);
			if (da !== db) {
				return da - db;
			}
		}
		return a.pageNumber - b.pageNumber;
	});

	return candidates[0];
}

/**
 * Session cache key for a document fingerprint + page.
 *
 * @param {object} pdfDocument PDFDocumentProxy.
 * @param {number} pageNumber Page number.
 * @return {string}
 */
function pageCacheKey(pdfDocument, pageNumber) {
	const id = pdfDocument.fingerprints?.[0] || pdfDocument.fingerprint || 'pdf';
	return `spv:text:${id}:${pageNumber}`;
}

/**
 * Load text content for a page with sessionStorage caching.
 *
 * @param {object} pdfDocument PDFDocumentProxy.
 * @param {number} pageNumber Page number.
 * @return {Promise<object>}
 */
async function getPageTextContent(pdfDocument, pageNumber) {
	const key = pageCacheKey(pdfDocument, pageNumber);

	try {
		const cached = sessionStorage.getItem(key);
		if (cached) {
			return JSON.parse(cached);
		}
	} catch (err) {
		// Ignore quota / private mode errors.
	}

	const page = await pdfDocument.getPage(pageNumber);
	const textContent = await page.getTextContent({
		includeMarkedContent: false,
		disableNormalization: false,
	});

	try {
		// Store a slim copy (items only) to avoid repeated extraction.
		sessionStorage.setItem(
			key,
			JSON.stringify({
				items: (textContent.items || []).map((item) => ({
					str: item.str,
					transform: item.transform,
					width: item.width,
					height: item.height,
					hasEOL: item.hasEOL,
				})),
			})
		);
	} catch (err) {
		// Quota exceeded – continue without cache.
	}

	return textContent;
}

/**
 * Progressively search page text for the section.
 *
 * @param {object} app PDFViewerApplication.
 * @param {string} section Section query.
 * @param {number|null} preferredPage Preferred page.
 * @return {Promise<{match: object|null, scannedPages: number, totalTextChars: number}>}
 */
async function matchTextContent(app, section, preferredPage) {
	const pdfDocument = app.pdfDocument;
	const numPages = pdfDocument.numPages;
	const matches = [];
	let totalTextChars = 0;
	let scannedPages = 0;

	const order = [];
	if (preferredPage && preferredPage >= 1 && preferredPage <= numPages) {
		order.push(preferredPage);
		for (let p = preferredPage + 1; p <= numPages; p++) {
			order.push(p);
		}
		for (let p = preferredPage - 1; p >= 1; p--) {
			order.push(p);
		}
	} else {
		for (let p = 1; p <= numPages; p++) {
			order.push(p);
		}
	}

	for (const pageNumber of order) {
		const textContent = await getPageTextContent(pdfDocument, pageNumber);

		scannedPages += 1;
		const lines = buildLineChunks(textContent);

		for (const line of lines) {
			totalTextChars += line.text.length;
		}

		for (let i = 0; i < lines.length; i++) {
			const expanded = expandMatch(lines, i, section);
			const score = scoreMatch(expanded.text, section);
			if (score <= 0) {
				continue;
			}

			let proximity = 0;
			if (preferredPage) {
				proximity = Math.max(0, 40 - Math.abs(pageNumber - preferredPage));
			}

			// Prefer earlier items on the same page for deterministic heading picks.
			const orderBonus = Math.max(0, 20 - i);

			matches.push({
				source: 'text',
				pageNumber,
				x: expanded.x,
				y: expanded.y + expanded.height,
				width: expanded.width,
				height: expanded.height,
				text: expanded.text,
				items: expanded.items,
				score: score + proximity + orderBonus,
			});
		}

		// Early exit: strong exact match on preferred page.
		if (
			preferredPage &&
			pageNumber === preferredPage &&
			matches.some((m) => m.pageNumber === preferredPage && m.score >= 200)
		) {
			break;
		}

		// Early exit: exact/normalized match found anywhere after preferred page scan.
		if (matches.some((m) => m.score >= 300) && (!preferredPage || pageNumber !== preferredPage)) {
			// Still finish preferred page first; after that, exact is enough.
			if (!preferredPage || pageNumber > preferredPage || scannedPages > 1) {
				break;
			}
		}

		// Yield to the UI between pages for large PDFs.
		await new Promise((r) => setTimeout(r, 0));
	}

	if (!matches.length) {
		return { match: null, scannedPages, totalTextChars };
	}

	matches.sort((a, b) => {
		if (b.score !== a.score) {
			return b.score - a.score;
		}
		if (preferredPage) {
			// Prefer first relevant heading after preferred page, then closest.
			const aAfter = a.pageNumber >= preferredPage ? 0 : 1;
			const bAfter = b.pageNumber >= preferredPage ? 0 : 1;
			if (aAfter !== bAfter) {
				return aAfter - bAfter;
			}
			const da = Math.abs(a.pageNumber - preferredPage);
			const db = Math.abs(b.pageNumber - preferredPage);
			if (da !== db) {
				return da - db;
			}
		}
		return a.pageNumber - b.pageNumber;
	});

	return { match: matches[0], scannedPages, totalTextChars };
}

/**
 * Scroll to a PDF destination / text position.
 *
 * @param {object} app PDFViewerApplication.
 * @param {object} match Match descriptor.
 * @return {Promise<void>}
 */
async function navigateToMatch(app, match) {
	const pageNumber = match.pageNumber;
	let destArray = match.destArray;

	if (!destArray) {
		const y = typeof match.y === 'number' ? match.y : null;
		const x = typeof match.x === 'number' ? match.x : null;
		destArray = [null, { name: 'XYZ' }, x, y, null];
	}

	app.pdfViewer.scrollPageIntoView({
		pageNumber,
		destArray,
		ignoreDestinationZoom: true,
	});

	app.pdfViewer.currentPageNumber = pageNumber;
}

/**
 * Draw a highlight rectangle over matched text on a rendered page.
 *
 * @param {object} app PDFViewerApplication.
 * @param {object} match Match descriptor.
 * @return {Promise<void>}
 */
async function highlightMatch(app, match) {
	clearHighlights();

	if (match.source === 'outline' || match.source === 'nameddest') {
		// Outline destinations may not have glyph bounds; create a bar near the destination Y.
		const pageView = await waitForPageView(app, match.pageNumber);
		if (!pageView || typeof match.y !== 'number') {
			return;
		}

		const viewport = pageView.viewport;
		const [x1, y1] = viewport.convertToViewportPoint(0, match.y);
		const highlight = document.createElement('div');
		highlight.className = HIGHLIGHT_CLASS;
		highlight.style.left = '8%';
		highlight.style.width = '84%';
		highlight.style.top = Math.max(0, y1 - 4) + 'px';
		highlight.style.height = Math.max(18, (pageView.viewport.convertToViewportPoint(0, match.y - 14)[1] - y1)) + 'px';
		pageView.div.style.position = pageView.div.style.position || 'relative';
		pageView.div.appendChild(highlight);
		return;
	}

	const pageView = await waitForPageView(app, match.pageNumber);
	if (!pageView) {
		return;
	}

	const viewport = pageView.viewport;
	const items = Array.isArray(match.items) && match.items.length ? match.items : null;

	pageView.div.style.position = pageView.div.style.position || 'relative';

	if (items) {
		for (const item of items) {
			const transform = item.transform || [1, 0, 0, 1, 0, 0];
			const fontHeight = Math.hypot(transform[2], transform[3]) || item.height || 10;
			const width = item.width || 0;
			const tx = transform[4];
			const ty = transform[5];

			const [vx1, vy1] = viewport.convertToViewportPoint(tx, ty);
			const [vx2, vy2] = viewport.convertToViewportPoint(tx + width, ty + fontHeight);

			const left = Math.min(vx1, vx2);
			const top = Math.min(vy1, vy2);
			const w = Math.abs(vx2 - vx1);
			const h = Math.abs(vy2 - vy1);

			const highlight = document.createElement('div');
			highlight.className = HIGHLIGHT_CLASS;
			highlight.style.left = left + 'px';
			highlight.style.top = top + 'px';
			highlight.style.width = Math.max(2, w) + 'px';
			highlight.style.height = Math.max(2, h) + 'px';
			pageView.div.appendChild(highlight);
		}
		return;
	}

	if (typeof match.x === 'number' && typeof match.y === 'number') {
		const height = match.height || 12;
		const width = match.width || 120;
		const [vx1, vy1] = viewport.convertToViewportPoint(match.x, match.y);
		const [vx2, vy2] = viewport.convertToViewportPoint(match.x + width, match.y - height);

		const highlight = document.createElement('div');
		highlight.className = HIGHLIGHT_CLASS;
		highlight.style.left = Math.min(vx1, vx2) + 'px';
		highlight.style.top = Math.min(vy1, vy2) + 'px';
		highlight.style.width = Math.abs(vx2 - vx1) + 'px';
		highlight.style.height = Math.abs(vy2 - vy1) + 'px';
		pageView.div.appendChild(highlight);
	}
}

/**
 * Apply page + section navigation according to priority rules.
 *
 * @param {object} app PDFViewerApplication.
 * @param {{page: number|null, section: string|null}} params Navigation params.
 * @return {Promise<void>}
 */
async function applyNavigation(app, params) {
	const { page, section } = params;
	const numPages = app.pagesCount || app.pdfDocument?.numPages || 0;

	let safePage = page;
	if (safePage !== null) {
		if (safePage < 1 || (numPages && safePage > numPages)) {
			showToast('The requested page is outside the document range.');
			postToParent('invalid-page', { page: safePage, pages: numPages });
			safePage = Math.min(Math.max(1, safePage), numPages || 1);
		}
	}

	// Rule 1: page only.
	if (safePage && !section) {
		app.pdfViewer.currentPageNumber = safePage;
		app.pdfViewer.scrollPageIntoView({ pageNumber: safePage });
		return;
	}

	// Rules 2–4: section (optionally with page context).
	if (section) {
		ensureStyles();

		const outlineMatch = await matchOutline(app, section, safePage);
		if (outlineMatch) {
			await navigateToMatch(app, outlineMatch);
			await highlightMatch(app, outlineMatch);
			postToParent('section-found', {
				page: outlineMatch.pageNumber,
				source: outlineMatch.source,
				text: outlineMatch.text,
			});
			return;
		}

		const { match, totalTextChars } = await matchTextContent(app, section, safePage);

		if (!match) {
			if (totalTextChars === 0) {
				const msg = 'This PDF has no extractable text. Section navigation is unavailable.';
				showToast(msg, 8000);
				postToParent('no-extractable-text');
			} else {
				const msg = 'Section not found in this document.';
				showToast(msg);
				postToParent('section-not-found', { section });
			}

			if (safePage) {
				app.pdfViewer.currentPageNumber = safePage;
				app.pdfViewer.scrollPageIntoView({ pageNumber: safePage });
			}
			return;
		}

		await navigateToMatch(app, match);

		// Wait for text layer / page render so highlights land correctly.
		await new Promise((r) => setTimeout(r, 120));
		await highlightMatch(app, match);

		// Re-apply highlight after text layer renders (scale/layout settle).
		const { eventBus } = app;
		const onTextLayer = (evt) => {
			if (evt.pageNumber === match.pageNumber) {
				highlightMatch(app, match);
				eventBus.off('textlayerrendered', onTextLayer);
			}
		};
		eventBus.on('textlayerrendered', onTextLayer);

		postToParent('section-found', {
			page: match.pageNumber,
			source: match.source,
			text: match.text,
		});
		return;
	}
}

/**
 * Read navigation intent from the URL hash.
 *
 * @return {{page: number|null, section: string|null, enabled: boolean}}
 */
function readParams() {
	const hash = parseHash(window.location.hash);
	const enabled = hash.get('spv') === '1' || hash.has('spvsection') || hash.has('page');

	let page = null;
	if (hash.has('page')) {
		const n = parseInt(hash.get('page'), 10);
		page = Number.isFinite(n) && n > 0 ? n : null;
	}

	let section = null;
	if (hash.has('spvsection')) {
		section = normalizeText(hash.get('spvsection') || '');
		if (!section) {
			section = null;
		}
	}

	return { page, section, enabled };
}

/**
 * Boot the bridge once PDFViewerApplication is ready.
 *
 * @return {Promise<void>}
 */
async function boot() {
	const params = readParams();
	if (!params.enabled && !params.section && !params.page) {
		return;
	}

	ensureStyles();

	// Wait for the global application object.
	let attempts = 0;
	while (!window.PDFViewerApplication && attempts < 200) {
		await new Promise((r) => setTimeout(r, 25));
		attempts += 1;
	}

	const app = window.PDFViewerApplication;
	if (!app) {
		return;
	}

	await app.initializedPromise;
	bindLayoutSync(app);

	const run = async () => {
		try {
			await applyNavigation(app, params);
			await syncPageFitLayout(app);
		} catch (err) {
			const message = err && err.message ? String(err.message) : 'The PDF could not be loaded.';
			if (/password/i.test(message)) {
				showToast('This PDF is password-protected and cannot be opened.', 8000);
				postToParent('password-required');
			} else {
				showToast(message, 8000);
				postToParent('load-error', { message });
			}
		}
	};

	if (app.pdfDocument) {
		await run();
		return;
	}

	app.eventBus.on('documentloaded', () => {
		run();
	}, { once: true });

	app.eventBus.on('documenterror', (evt) => {
		const message = evt?.message || 'The PDF could not be loaded.';
		if (/password/i.test(String(message))) {
			showToast('This PDF is password-protected and cannot be opened.', 8000);
			postToParent('password-required');
		} else {
			showToast(String(message), 8000);
			postToParent('load-error', { message: String(message) });
		}
	});
}

boot();
