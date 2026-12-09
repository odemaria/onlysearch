/**
 * OnlySearch UI: opens the box, loads the index once and renders results.
 */
(function () {
	'use strict';

	var config = window.OnlySearchConfig;
	var core = window.OnlySearchCore;
	if (!config || !core) {
		return;
	}

	var texts = config.texts;
	var STORAGE_KEY = 'onlysearch:index';
	var STORAGE_TTL = 10 * 60 * 1000; // Re-check the index every 10 minutes.
	var MOBILE = window.matchMedia('(max-width: 767px)');

	var indexPromise = null;
	var prepared = null;

	/* ---------- Index loading ---------- */

	function readCache() {
		try {
			var raw = window.sessionStorage.getItem(STORAGE_KEY);
			if (!raw) {
				return null;
			}
			var cached = JSON.parse(raw);
			if (cached.url === config.indexUrl && Date.now() - cached.at < STORAGE_TTL) {
				return cached.data;
			}
		} catch (e) {
			/* Private mode or corrupt value: ignore. */
		}
		return null;
	}

	function writeCache(data) {
		try {
			window.sessionStorage.setItem(
				STORAGE_KEY,
				JSON.stringify({ url: config.indexUrl, at: Date.now(), data: data })
			);
		} catch (e) {
			/* Quota exceeded: the index just will not be cached. */
		}
	}

	function fetchJson(url) {
		// "no-cache" revalidates with the server (a quick 304 for a static
		// file), so visitors always get the current prices and stock.
		return fetch(url, { cache: 'no-cache', credentials: 'omit' }).then(function (res) {
			if (!res.ok) {
				throw new Error('HTTP ' + res.status);
			}
			return res.json();
		});
	}

	function loadIndex() {
		if (indexPromise) {
			return indexPromise;
		}
		var cached = readCache();
		var source = cached
			? Promise.resolve(cached)
			: fetchJson(config.indexUrl)
					.catch(function () {
						return config.restUrl && config.restUrl !== config.indexUrl
							? fetchJson(config.restUrl)
							: Promise.reject();
					})
					.then(function (data) {
						writeCache(data);
						return data;
					});

		indexPromise = source.then(
			function (data) {
				prepared = core.prepare(data && data.items);
				return prepared;
			},
			function (err) {
				indexPromise = null; // Allow a retry on the next interaction.
				throw err;
			}
		);
		return indexPromise;
	}

	/* ---------- Helpers ---------- */

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text != null) {
			node.textContent = text;
		}
		return node;
	}

	function format(template, value) {
		return String(template).replace(/%[sd]/, value);
	}

	function searchPageUrl(query) {
		var url = new URL(config.searchUrl, window.location.href);
		url.searchParams.set('s', query);
		url.searchParams.set('post_type', 'product');
		return url.toString();
	}

	/* ---------- One search box ---------- */

	function SearchBox(root, index) {
		this.root = root;
		this.isIcon = root.getAttribute('data-layout') === 'icon';
		this.toggle = root.querySelector('.onlysearch__toggle');
		this.closeBtn = root.querySelector('.onlysearch__close');
		this.form = root.querySelector('.onlysearch__form');
		this.input = root.querySelector('.onlysearch__input');
		this.list = root.querySelector('.onlysearch__results');
		this.status = root.querySelector('.onlysearch__status');
		this.active = -1;
		this.options = [];
		this.idPrefix = this.list.id || 'onlysearch-' + index;
		this.bind();
	}

	SearchBox.prototype.bind = function () {
		var self = this;
		var warm = function () {
			loadIndex().catch(function () {});
		};

		if (this.toggle) {
			this.toggle.addEventListener('pointerenter', warm);
			this.toggle.addEventListener('click', function () {
				self.root.classList.contains('is-open') ? self.close() : self.open();
			});
		}
		if (this.closeBtn) {
			this.closeBtn.addEventListener('click', function () {
				self.close();
				self.toggle && self.toggle.focus();
			});
		}

		this.input.addEventListener('focus', warm);
		this.input.addEventListener('input', function () {
			self.update();
		});
		this.input.addEventListener('keydown', function (e) {
			self.onKey(e);
		});

		document.addEventListener('pointerdown', function (e) {
			if (!self.root.contains(e.target)) {
				self.isIcon ? self.close() : self.hideResults();
			}
		});
	};

	SearchBox.prototype.open = function () {
		this.root.classList.add('is-open');
		this.toggle.setAttribute('aria-expanded', 'true');
		if (MOBILE.matches) {
			document.documentElement.classList.add('onlysearch-locked');
		}
		this.place();
		loadIndex().catch(function () {});
		var input = this.input;
		window.requestAnimationFrame(function () {
			input.focus();
		});
		if (input.value) {
			this.update();
		}
	};

	/** Keeps the dropdown inside the screen: it opens to the side with room. */
	SearchBox.prototype.place = function () {
		var panel = this.root.querySelector('.onlysearch__panel');
		this.root.classList.remove('onlysearch--align-left');
		if (MOBILE.matches) {
			return;
		}
		if (panel.getBoundingClientRect().left < 8) {
			this.root.classList.add('onlysearch--align-left');
		}
	};

	SearchBox.prototype.close = function () {
		if (!this.isIcon || !this.root.classList.contains('is-open')) {
			return;
		}
		this.root.classList.remove('is-open');
		this.toggle.setAttribute('aria-expanded', 'false');
		document.documentElement.classList.remove('onlysearch-locked');
		this.hideResults();
	};

	SearchBox.prototype.hideResults = function () {
		this.list.hidden = true;
		this.input.setAttribute('aria-expanded', 'false');
		this.input.removeAttribute('aria-activedescendant');
		this.active = -1;
		this.options = [];
	};

	SearchBox.prototype.update = function () {
		var self = this;
		var query = this.input.value.trim();

		if (core.normalize(query).length < config.minChars) {
			this.hideResults();
			return;
		}

		if (!prepared) {
			this.renderMessage(texts.loading);
			loadIndex().then(
				function () {
					if (self.input.value.trim() === query) {
						self.update();
					}
				},
				function () {
					self.renderMessage(texts.error);
				}
			);
			return;
		}

		var found = core.search(prepared, query, {
			limit: config.maxResults,
			outOfStock: config.outOfStock
		});
		this.render(query, found);
	};

	SearchBox.prototype.renderMessage = function (message) {
		this.list.textContent = '';
		this.list.appendChild(el('li', 'onlysearch__message', message));
		this.showList();
		this.options = [];
		this.active = -1;
	};

	SearchBox.prototype.render = function (query, found) {
		var self = this;
		var list = this.list;
		list.textContent = '';
		this.options = [];
		this.active = -1;
		this.input.removeAttribute('aria-activedescendant');

		if (!found.results.length) {
			this.renderMessage(format(texts.noResults, query));
			this.status.textContent = list.textContent;
			return;
		}

		found.results.forEach(function (item, i) {
			var li = el('li', 'onlysearch__item');
			li.setAttribute('role', 'option');
			li.id = self.idPrefix + '-opt-' + i;

			var link = el('a', 'onlysearch__link');
			link.href = item.u;
			link.tabIndex = -1;

			if (item.m) {
				var img = el('img', 'onlysearch__thumb');
				img.src = item.m;
				img.alt = '';
				img.width = 48;
				img.height = 48;
				img.loading = 'lazy';
				img.decoding = 'async';
				link.appendChild(img);
			}

			var body = el('span', 'onlysearch__body');
			var name = el('span', 'onlysearch__name');
			core.highlight(item.n, query).forEach(function (part) {
				name.appendChild(part.match ? el('mark', null, part.text) : document.createTextNode(part.text));
			});
			body.appendChild(name);

			if (item.s === 0) {
				body.appendChild(el('span', 'onlysearch__badge', texts.outOfStock));
			}
			link.appendChild(body);

			if (item.p) {
				var price = el('span', 'onlysearch__price');
				if (item.r) {
					price.appendChild(el('del', null, item.r));
					price.appendChild(document.createTextNode(' '));
				}
				price.appendChild(el('span', null, item.p));
				link.appendChild(price);
			}

			if (item.s === 0) {
				li.classList.add('is-out-of-stock');
			}
			li.appendChild(link);
			li.addEventListener('pointermove', function () {
				self.setActive(i, false);
			});
			list.appendChild(li);
			self.options.push(li);
		});

		var more = el('li', 'onlysearch__more');
		var moreLink = el('a', null, format(texts.viewAll, found.total));
		moreLink.href = searchPageUrl(query);
		moreLink.tabIndex = -1;
		more.appendChild(moreLink);
		list.appendChild(more);

		this.showList();
		this.status.textContent = format(texts.resultsAvailable, found.results.length);
	};

	SearchBox.prototype.showList = function () {
		this.list.hidden = false;
		this.input.setAttribute('aria-expanded', 'true');
	};

	SearchBox.prototype.setActive = function (index, scroll) {
		if (this.active >= 0 && this.options[this.active]) {
			this.options[this.active].classList.remove('is-active');
			this.options[this.active].removeAttribute('aria-selected');
		}
		this.active = index;
		var option = this.options[index];
		if (option) {
			option.classList.add('is-active');
			option.setAttribute('aria-selected', 'true');
			this.input.setAttribute('aria-activedescendant', option.id);
			if (scroll !== false) {
				option.scrollIntoView({ block: 'nearest' });
			}
		} else {
			this.input.removeAttribute('aria-activedescendant');
		}
	};

	SearchBox.prototype.onKey = function (e) {
		var count = this.options.length;

		if (e.key === 'ArrowDown' && count) {
			e.preventDefault();
			this.setActive((this.active + 1) % count);
		} else if (e.key === 'ArrowUp' && count) {
			e.preventDefault();
			this.setActive(this.active <= 0 ? count - 1 : this.active - 1);
		} else if (e.key === 'Enter' && this.active >= 0 && this.options[this.active]) {
			e.preventDefault();
			window.location.href = this.options[this.active].querySelector('a').href;
		} else if (e.key === 'Escape') {
			if (this.isIcon) {
				this.close();
				this.toggle.focus();
			} else {
				this.hideResults();
			}
		}
	};

	/* ---------- Start ---------- */

	function start() {
		var roots = document.querySelectorAll('[data-onlysearch]');
		for (var i = 0; i < roots.length; i++) {
			if (!roots[i].onlysearch) {
				roots[i].onlysearch = new SearchBox(roots[i], i);
			}
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
	window.OnlySearch = { start: start, loadIndex: loadIndex };
})();
