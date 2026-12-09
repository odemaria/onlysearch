/**
 * OnlySearch core: text normalization, matching and ranking.
 * No DOM here, so it can be unit-tested with Node.
 */
(function (root, factory) {
	var api = factory();
	if (typeof module === 'object' && module.exports) {
		module.exports = api;
	} else {
		root.OnlySearchCore = api;
	}
})(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var DIACRITICS = /[̀-ͯ]/g;
	var NON_ALNUM = /[^a-z0-9]+/g;

	/** Lowercase, no accents, only letters and digits separated by single spaces. */
	function normalize(text) {
		return String(text == null ? '' : text)
			.toLowerCase()
			.normalize('NFD')
			.replace(DIACRITICS, '')
			.replace(NON_ALNUM, ' ')
			.trim();
	}

	function tokens(text) {
		var n = normalize(text);
		return n ? n.split(' ') : [];
	}

	/** "gatos" also tries "gato"; "antiparasitarios" also "antiparasitario". */
	function variants(token) {
		var out = [token];
		if (token.length > 3 && token.charAt(token.length - 1) === 's') {
			out.push(token.slice(0, -1));
			if (token.length > 4 && token.slice(-2) === 'es') {
				out.push(token.slice(0, -2));
			}
		}
		return out;
	}

	/** 3 = whole word, 2 = word starts with it, 1 = inside a word, 0 = no match. */
	function matchWord(token, words) {
		var best = 0;
		for (var i = 0; i < words.length; i++) {
			var w = words[i];
			if (w === token) {
				return 3;
			}
			if (best < 2 && w.lastIndexOf(token, 0) === 0) {
				best = 2;
			} else if (best < 1 && token.length >= 3 && w.indexOf(token) > 0) {
				best = 1;
			}
		}
		return best;
	}

	/** Pre-computes the searchable words of each product, once per index. */
	function prepare(items) {
		return (items || []).map(function (item, position) {
			var name = tokens(item.n);
			return {
				item: item,
				position: position,
				name: name,
				nameText: name.join(' '),
				codes: tokens(item.k),
				cats: tokens(item.c)
			};
		});
	}

	function scoreToken(token, entry) {
		var best = 0;
		var vs = variants(token);
		for (var i = 0; i < vs.length; i++) {
			var v = vs[i];
			var penalty = i === 0 ? 0 : 1; // A plural variant counts a bit less.
			var name = matchWord(v, entry.name);
			if (name) {
				best = Math.max(best, name * 10 - penalty);
			}
			// Codes (SKU, barcode) must match from the start, and need 3+ characters.
			if (v.length >= 3) {
				var code = matchWord(v, entry.codes);
				if (code === 3) {
					best = Math.max(best, 40);
				} else if (code === 2) {
					best = Math.max(best, 15);
				}
			}
			var cat = matchWord(v, entry.cats);
			if (cat >= 2) {
				best = Math.max(best, cat * 2 - penalty);
			}
		}
		return best;
	}

	/**
	 * Every word of the query must match the product (name, code or category).
	 *
	 * @param {Array}  prepared Result of prepare().
	 * @param {string} query
	 * @param {Object} options  { limit: 8, outOfStock: 'end' | 'mixed' | 'hide' }
	 * @return {{total: number, results: Array}}
	 */
	function search(prepared, query, options) {
		var opts = options || {};
		var limit = opts.limit || 8;
		var outOfStock = opts.outOfStock || 'end';
		var queryTokens = tokens(query);
		var queryText = queryTokens.join(' ');
		var found = [];

		if (!queryTokens.length) {
			return { total: 0, results: [] };
		}

		for (var i = 0; i < prepared.length; i++) {
			var entry = prepared[i];
			var inStock = entry.item.s !== 0;

			if (!inStock && outOfStock === 'hide') {
				continue;
			}

			var score = 0;
			for (var t = 0; t < queryTokens.length; t++) {
				var s = scoreToken(queryTokens[t], entry);
				if (!s) {
					score = 0;
					break;
				}
				score += s;
			}
			if (!score) {
				continue;
			}

			if (entry.nameText.lastIndexOf(queryText, 0) === 0) {
				score += 25; // Name starts with the whole query.
			} else if (queryTokens.length > 1 && entry.nameText.indexOf(queryText) !== -1) {
				score += 10; // Name contains the query as a phrase.
			}

			found.push({
				entry: entry,
				score: score,
				group: outOfStock === 'end' && !inStock ? 1 : 0
			});
		}

		found.sort(function (a, b) {
			return (
				a.group - b.group ||
				b.score - a.score ||
				a.entry.name.length - b.entry.name.length ||
				a.entry.position - b.entry.position
			);
		});

		return {
			total: found.length,
			results: found.slice(0, limit).map(function (f) {
				return f.entry.item;
			})
		};
	}

	/**
	 * Splits a product name into pieces to highlight the words that match.
	 * Returns plain strings so the caller can build safe DOM text nodes.
	 *
	 * @return {Array<{text: string, match: boolean}>}
	 */
	function highlight(name, query) {
		var queryTokens = tokens(query);
		var parts = String(name).split(/(\s+)/);
		return parts
			.filter(function (p) {
				return p !== '';
			})
			.map(function (part) {
				var words = tokens(part);
				var match =
					words.length > 0 &&
					queryTokens.some(function (qt) {
						return variants(qt).some(function (v) {
							return words.some(function (w) {
								return w.lastIndexOf(v, 0) === 0 || (v.length >= 3 && w.indexOf(v) > 0);
							});
						});
					});
				return { text: part, match: match };
			});
	}

	return {
		normalize: normalize,
		tokens: tokens,
		prepare: prepare,
		search: search,
		highlight: highlight
	};
});
