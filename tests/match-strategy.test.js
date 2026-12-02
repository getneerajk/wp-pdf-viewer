/**
 * Lightweight matching-strategy checks (no WordPress / PDF.js required).
 *
 * Run: node tests/match-strategy.test.js
 */

'use strict';

const path = require('path');
const api = require(path.join(__dirname, '../assets/js/section-navigation.js'));

function assert(condition, message) {
	if (!condition) {
		throw new Error(message);
	}
}

assert(api.normalizeText('  Why   did\nthis  ') === 'Why did this', 'normalize whitespace');
assert(api.scoreMatch('Why did this happen', 'Why did this happen') === 400, 'exact match');
assert(api.scoreMatch('why did this happen', 'Why did this happen') === 200, 'case-insensitive');
assert(api.scoreMatch('Chapter 1: Why did this happen today', 'Why did this happen') > 100, 'partial');
assert(api.scoreMatch('Unrelated heading', 'Why') === 0, 'non-match');

const best = api.pickBestMatch(
	[
		{ text: 'Why', pageNumber: 2 },
		{ text: 'Why did this happen', pageNumber: 7 },
		{ text: 'Why did this happen', pageNumber: 9 },
	],
	'Why did this happen',
	7
);

assert(best && best.pageNumber === 7, 'prefer match near preferred page');

const after = api.pickBestMatch(
	[
		{ text: 'Introduction', pageNumber: 1 },
		{ text: 'Introduction', pageNumber: 8 },
	],
	'Introduction',
	7
);

assert(after && after.pageNumber === 8, 'prefer first heading after preferred page when tied');

console.log('All matching-strategy checks passed.');
