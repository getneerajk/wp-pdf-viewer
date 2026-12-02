/**
 * WP PDF Viewer – section matching helpers (shared reference implementation).
 *
 * The live navigation that runs inside the PDF.js iframe lives in:
 *   pdfjs/web/spv-bridge.mjs
 *
 * This file mirrors the matching/normalization rules for documentation,
 * testing, and potential parent-page reuse. Keep scoring behaviour in sync
 * with spv-bridge.mjs.
 *
 * @package WP_PDF_Viewer
 */
(function (root, factory) {
	'use strict';

	const api = factory();

	if (typeof module === 'object' && module.exports) {
		module.exports = api;
	}

	root.SPVSectionNavigation = api;
})(typeof globalThis !== 'undefined' ? globalThis : typeof window !== 'undefined' ? window : global, function () {
	'use strict';

	/**
	 * Normalize PDF-extracted text for comparison.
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
	 * Score a candidate match against the requested section.
	 *
	 * Priority: exact > normalized exact > case-insensitive > partial.
	 *
	 * @param {string} candidate Candidate text.
	 * @param {string} needle    Requested section.
	 * @return {number} Higher is better; 0 means no match.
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
	 * Pick the best match from scored candidates with page proximity.
	 *
	 * @param {Array<{text: string, pageNumber: number, score?: number}>} candidates Candidates.
	 * @param {string} section Section needle.
	 * @param {number|null} preferredPage Preferred page.
	 * @return {object|null}
	 */
	function pickBestMatch(candidates, section, preferredPage) {
		const scored = [];

		for (let i = 0; i < candidates.length; i++) {
			const item = candidates[i];
			let score = typeof item.score === 'number' ? item.score : scoreMatch(item.text, section);
			if (score <= 0) {
				continue;
			}
			if (preferredPage) {
				score += Math.max(0, 40 - Math.abs(item.pageNumber - preferredPage));
			}
			scored.push(Object.assign({}, item, { score: score }));
		}

		if (!scored.length) {
			return null;
		}

		scored.sort(function (a, b) {
			if (b.score !== a.score) {
				return b.score - a.score;
			}
			if (preferredPage) {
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

		return scored[0];
	}

	return {
		normalizeText: normalizeText,
		scoreMatch: scoreMatch,
		pickBestMatch: pickBestMatch,
	};
});
