/**
 * Tallyman cockpit. Vanilla JS, no dependencies, no CDN.
 * Three tabs: Stock Grid, Smart Planner, Audit Ledger.
 */
(function () {
	'use strict';

	if (!window.TALLYMAN_BOOT) {
		return;
	}

	var boot = window.TALLYMAN_BOOT;
	var api = boot.restUrl;
	var nonce = boot.nonce;
	var settings = boot.settings || { lead_time: 14, target_cover: 30, safety_buffer: 5 };
	var preload = boot.preload || {};
	var appEl = document.getElementById('tallyman-app') || document.body;

	var state = {
		tab: 'grid',
		grid: { page: 1, pages: 1, total: 0, rows: [], search: '', stock: 'all', cat: 0, managed: 1, orderby: 'risk', health: '', expanded: {}, staged: {} },
		planner: { page: 1, pages: 1, total: 0, rows: [], mult: 1.0, filter: 'all', summary: null },
		ledger: { page: 1, pages: 1, total: 0, rows: [], search: '', source: 'all' },
		controllers: {},
		activeEdit: null,
		batchId: null
	};

	/* ---------------- fetch helper ---------------- */

	function nextSignal(key) {
		if (typeof AbortController === 'undefined') { return undefined; }
		if (state.controllers[key]) {
			try { state.controllers[key].abort(); } catch (e) {}
		}
		state.controllers[key] = new AbortController();
		return state.controllers[key].signal;
	}

	function isAbort(err) {
		return err && (err.name === 'AbortError' || err.code === 20);
	}

	function req(path, options) {
		options = options || {};
		var url = api + path;
		if (options.query) {
			var qs = new URLSearchParams(options.query);
			url += '?' + qs.toString();
		}
		return fetch(url, {
			method: options.method || 'GET',
			credentials: 'same-origin',
			signal: options.signal,
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce
			},
			body: options.body ? JSON.stringify(options.body) : undefined
		}).then(function (r) {
			return r.json().then(function (data) {
				if (!r.ok) {
					throw new Error((data && data.message) || 'Request failed');
				}
				return data;
			});
		});
	}

	function esc(str) {
		var el = document.createElement('span');
		el.textContent = str == null ? '' : String(str);
		return el.innerHTML;
	}

	function toast(msg, isError) {
		var existing = appEl.querySelector('.sl-toast');
		if (existing) {
			existing.remove();
		}
		var el = document.createElement('div');
		el.className = 'sl-toast' + (isError ? ' error' : '');
		el.textContent = msg;
		appEl.appendChild(el);
		setTimeout(function () { el.remove(); }, 3200);
	}

	function downloadCsv(r) {
		var blob = new Blob([r.content], { type: 'text/csv;charset=utf-8' });
		var a = document.createElement('a');
		a.href = URL.createObjectURL(blob);
		a.download = r.filename;
		document.body.appendChild(a);
		a.click();
		a.remove();
		URL.revokeObjectURL(a.href);
	}

	function renderSkeleton(el, cols, rows) {
		var html = '<table class="sl-table widefat"><tbody>';
		for (var i = 0; i < (rows || 6); i++) {
			html += '<tr>';
			for (var c = 0; c < cols; c++) {
				html += '<td><div class="sl-skeleton" style="width:' + (c === 0 ? '72%' : '48%') + '"></div></td>';
			}
			html += '</tr>';
		}
		html += '</tbody></table>';
		el.innerHTML = html;
	}

	/* ---------------- tabs + URL state ---------------- */

	var tabs = document.querySelectorAll('.sl-tab');

	function currentPage() {
		if (state.tab === 'planner') { return state.planner.page; }
		if (state.tab === 'ledger') { return state.ledger.page; }
		if (state.tab === 'pro') { return 1; }
		return state.grid.page;
	}

	function syncUrl() {
		if (!window.history || !window.history.replaceState) { return; }
		var params = new URLSearchParams(window.location.search);
		params.set('tallyman_tab', state.tab);
		params.set('tallyman_page', String(currentPage()));
		window.history.replaceState(null, '', window.location.pathname + '?' + params.toString());
	}

	function scrollKey() {
		return 'tallyman_scroll_' + state.tab + '_' + currentPage();
	}

	var scrollTimer = null;
	window.addEventListener('scroll', function () {
		clearTimeout(scrollTimer);
		scrollTimer = setTimeout(function () {
			try { sessionStorage.setItem(scrollKey(), String(window.scrollY)); } catch (e) {}
		}, 120);
	});

	function restoreScroll() {
		try {
			var y = parseInt(sessionStorage.getItem(scrollKey()), 10);
			if (!isNaN(y) && y > 0) {
			requestAnimationFrame(function () { requestAnimationFrame(function () { window.scrollTo(0, y); }); });
		}
		} catch (e) {}
	}

	function activateTab(tab) {
		state.tab = tab;
		tabs.forEach(function (x) {
			var on = x.getAttribute('data-tab') === tab;
			x.classList.toggle('is-active', on);
			x.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		document.querySelectorAll('.sl-panel').forEach(function (p) {
			var active = p.id === 'sl-panel-' + tab;
			p.classList.toggle('is-hidden', !active);
			if (active) { p.removeAttribute('hidden'); } else { p.setAttribute('hidden', 'hidden'); }
		});
		syncUrl();
		if (tab === 'grid') { loadGrid(); }
		if (tab === 'planner') { loadPlanner(); }
		if (tab === 'ledger') { loadLedger(); }
	}

	tabs.forEach(function (t) {
		t.addEventListener('click', function () { activateTab(t.getAttribute('data-tab')); });
	});

	/* ---------------- settings modal ---------------- */

	var settingsBtn = document.getElementById('sl-settings');
	if (settingsBtn) {
		settingsBtn.addEventListener('click', function () {
			openSettings();
		});
	}

	/* Close any open modal (shared by CSV + Settings). */
	function closeModal() {
		var root = document.getElementById('sl-modal-root');
		if (root) { root.innerHTML = ''; }
	}

	function wireModalClose(root) {
		var backdrop = root.querySelector('.sl-modal-backdrop');
		var closeBtn = root.querySelector('.sl-modal-close');
		if (closeBtn) { closeBtn.addEventListener('click', closeModal); }
		if (backdrop) {
			backdrop.addEventListener('click', function (e) {
				if (e.target === backdrop) { closeModal(); }
			});
		}
	}

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			var root = document.getElementById('sl-modal-root');
			if (root && root.innerHTML !== '') { closeModal(); }
		}
	});

	function openSettings() {
		var root = document.getElementById('sl-modal-root');
		root.innerHTML =
			'<div class="sl-modal-backdrop"><div class="sl-modal" role="dialog" aria-modal="true" aria-labelledby="sl-settings-title">' +
			'<div class="sl-modal-head"><h2 id="sl-settings-title">Settings</h2><button type="button" class="sl-modal-close" aria-label="Close">' + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>' + '</button></div>' +
			'<div class="sl-field"><label>Default low-stock threshold</label><input type="number" min="0" id="sl-lowstock" class="small-text" value="' + (settings.low_stock_threshold || 0) + '"></div>' +
			'<div class="sl-field"><label>Default supplier lead time (days)</label><input type="number" id="sl-lead" class="small-text" value="' + settings.lead_time + '"></div>' +
			'<div class="sl-field"><label>Target cover (days)</label><input type="number" id="sl-cover" class="small-text" value="' + settings.target_cover + '"></div>' +
			'<div class="sl-field"><label>Safety buffer (days)</label><input type="number" id="sl-buffer" class="small-text" value="' + settings.safety_buffer + '"></div>' +
			'<div class="sl-field"><label><input type="checkbox" id="sl-delete"' + (settings.delete_on_uninstall ? ' checked' : '') + '> Delete all data on uninstall</label></div>' +
			'<div class="sl-actions-row"><button type="button" class="button" id="sl-cancel">Cancel</button><button type="button" class="button button-primary" id="sl-save">Save</button></div>' +
			'</div></div>';
		wireModalClose(root);

		root.querySelector('#sl-cancel').addEventListener('click', closeModal);
		root.querySelector('#sl-save').addEventListener('click', function () {
			var lowVal = parseInt(root.querySelector('#sl-lowstock').value, 10);
			var leadVal = parseInt(root.querySelector('#sl-lead').value, 10);
			var coverVal = parseInt(root.querySelector('#sl-cover').value, 10);
			var bufVal = parseInt(root.querySelector('#sl-buffer').value, 10);
			var body = {
				low_stock_threshold: isNaN(lowVal) ? 0 : Math.max(0, lowVal),
				lead_time: isNaN(leadVal) ? 0 : Math.max(0, leadVal),
				target_cover: isNaN(coverVal) ? 0 : Math.max(0, coverVal),
				safety_buffer: isNaN(bufVal) ? 0 : Math.max(0, bufVal),
				delete_on_uninstall: root.querySelector('#sl-delete').checked
			};
			req('/settings', { method: 'POST', body: body })
				.then(function (r) {
					settings = r.settings;
					closeModal();
					toast('Settings saved');
					if (state.tab === 'planner') { loadPlanner(); }
				})
				.catch(function (e) { toast(e.message, true); });
		});
	}

	/* ---------------- product details, bin & notes ---------------- */

	function openNote(pid, btn) {
		var root = document.getElementById('sl-modal-root');
		root.innerHTML = '<div class="sl-modal-backdrop"><div class="sl-modal sl-note-modal" role="dialog" aria-modal="true" aria-labelledby="sl-note-title">' +
			'<div class="sl-modal-head"><h2 id="sl-note-title">Product details &amp; note</h2><button type="button" class="sl-modal-close" aria-label="Close">' +
			'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg></button></div>' +
			'<div class="sl-field"><label for="sl-note-bin">Shelf / Bin location</label><input type="text" id="sl-note-bin" maxlength="64" placeholder="e.g. A3-Top, Rack 2"></div>' +
			'<div class="sl-field-row">' +
			'<div class="sl-field"><label for="sl-note-low">Low-stock threshold</label><input type="number" id="sl-note-low" min="0" placeholder="Store default (' + esc(settings.low_stock_threshold || 0) + ')"></div>' +
			'<div class="sl-field"><label for="sl-note-backorders">Backorders</label><select id="sl-note-backorders"><option value="no">Do not allow</option><option value="notify">Allow, notify customer</option><option value="yes">Allow</option></select></div>' +
			'</div>' +
			'<div class="sl-field" id="sl-note-status-wrap" style="display:none"><label for="sl-note-status">Stock status (unmanaged)</label><select id="sl-note-status"><option value="instock">In stock</option><option value="outofstock">Out of stock</option><option value="onbackorder">On backorder</option></select></div>' +
			'<div class="sl-field"><label for="sl-note-text">Private note</label><textarea id="sl-note-text" rows="4" placeholder="Supplier memo, reorder instructions, anything private to this product..."></textarea></div>' +
			'<div class="sl-actions-row"><button type="button" class="button" id="sl-note-cancel">Cancel</button><button type="button" class="button button-primary" id="sl-note-save">Save details</button></div>' +
			'</div></div>';
		wireModalClose(root);
		var ta = root.querySelector('#sl-note-text');
		var binInput = root.querySelector('#sl-note-bin');
		var lowInput = root.querySelector('#sl-note-low');
		var boSelect = root.querySelector('#sl-note-backorders');
		var statusWrap = root.querySelector('#sl-note-status-wrap');
		var statusSelect = root.querySelector('#sl-note-status');
		var isManaged = true;

		req('/product/note', { query: { product_id: pid } })
			.then(function (r) {
				ta.value = r.note || '';
				binInput.value = r.bin || '';
				lowInput.value = r.low_threshold !== undefined && r.low_threshold !== null ? String(r.low_threshold) : '';
				if (r.backorders) { boSelect.value = r.backorders; }
				isManaged = r.managed !== false;
				if (!isManaged) {
					statusWrap.style.display = '';
					if (r.stock_status) { statusSelect.value = r.stock_status; }
				}
				binInput.focus();
			})
			.catch(function (e) { toast(e.message, true); });

		root.querySelector('#sl-note-cancel').addEventListener('click', closeModal);
		root.querySelector('#sl-note-save').addEventListener('click', function () {
			var payload = {
				product_id: pid,
				note: ta.value,
				bin: binInput.value.trim(),
				low_threshold: lowInput.value.trim(),
				backorders: boSelect.value
			};
			if (!isManaged) {
				payload.stock_status = statusSelect.value;
			}
			req('/product/note', { method: 'POST', body: payload })
				.then(function (r) {
					closeModal();
					toast('Product details saved');
					if (btn) {
						btn.classList.toggle('has-note', !!(r.note || r.bin));
						btn.title = (r.note || r.bin) ? 'View / edit details & note' : 'Add details / note';
					}
					if (state.tab === 'grid') { loadGrid(); loadSummary(); }
					else if (state.tab === 'planner') { loadPlanner(); }
				})
				.catch(function (e) { toast(e.message, true); });
		});
	}

	/* ---------------- stock grid ---------------- */

	var gridEl = document.getElementById('sl-grid');
	var pagerEl = document.getElementById('sl-grid-pager');

	document.getElementById('sl-refresh').addEventListener('click', function () {
		if (state.tab === 'grid') { loadGrid(); }
		else if (state.tab === 'planner') { loadPlanner(); }
		else { loadLedger(); }
	});

	var searchTimer = null;
	document.getElementById('sl-search').addEventListener('input', function (e) {
		clearTimeout(searchTimer);
		var val = e.target.value;
		searchTimer = setTimeout(function () {
			state.grid.search = val;
			state.grid.page = 1;
			loadGrid();
		}, 180);
	});

	/* "/" focuses search only when not typing in any field or modal */

	document.addEventListener('keydown', function (e) {
		if (e.key !== '/') { return; }
		var active = document.activeElement;
		if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT' || active.isContentEditable)) {
			return;
		}
		var modalRoot = document.getElementById('sl-modal-root');
		if (modalRoot && modalRoot.innerHTML !== '') { return; }
		var target = state.tab === 'ledger' ? document.getElementById('sl-ledger-search') : document.getElementById('sl-search');
		if (target) {
			e.preventDefault();
			target.focus();
		}
	});

	document.getElementById('sl-filter-stock').addEventListener('change', function (e) {
		state.grid.stock = e.target.value;
		state.grid.page = 1;
		loadGrid();
	});

	document.getElementById('sl-filter-cat').addEventListener('change', function (e) {
		state.grid.cat = parseInt(e.target.value, 10);
		state.grid.page = 1;
		loadGrid();
	});

	var sortEl = document.getElementById('sl-sort');
	if (sortEl) {
		sortEl.addEventListener('change', function (e) {
			state.grid.orderby = e.target.value;
			state.grid.page = 1;
			loadGrid();
		});
	}

	document.getElementById('sl-managed').addEventListener('change', function (e) {
		state.grid.managed = e.target.checked ? 1 : 0;
		if (state.grid.managed === 1 && state.grid.health === 'untracked') {
			state.grid.health = '';
			document.querySelectorAll('#sl-health-pills button').forEach(function (x) { x.classList.remove('is-active'); });
		}
		state.grid.page = 1;
		loadGrid();
	});

	document.getElementById('sl-export-stock').addEventListener('click', function () {
		req('/export/stock').then(downloadCsv).catch(function (e) { toast(e.message, true); });
	});

	document.querySelectorAll('#sl-health-pills button').forEach(function (b) {
		b.addEventListener('click', function () {
			var h = b.getAttribute('data-health');
			var on = state.grid.health === h;
			state.grid.health = on ? '' : h;
			if (state.grid.health === 'untracked') {
				state.grid.managed = 0;
				document.getElementById('sl-managed').checked = false;
			}
			document.querySelectorAll('#sl-health-pills button').forEach(function (x) {
				x.classList.toggle('is-active', !on && x === b);
			});
			state.grid.page = 1;
			loadGrid();
		});
	});

	function populateCategories(list) {
		var sel = document.getElementById('sl-filter-cat');
		if (!sel) { return; }
		sel.innerHTML = '<option value="0">All categories</option>';
		(list || []).forEach(function (c) {
			var o = document.createElement('option');
			o.value = c.id;
			o.textContent = c.name;
			sel.appendChild(o);
		});
	}

	function hasActiveGridFilters() {
		return !!(state.grid.search || state.grid.stock !== 'all' || state.grid.cat !== 0 || state.grid.health || state.grid.managed === 0);
	}

	function renderGridMeta() {
		var el = document.getElementById('sl-grid-meta');
		if (!el) { return; }
		var total = state.grid.total || 0;
		var start = total ? ((state.grid.page - 1) * 50 + 1) : 0;
		var end = total ? Math.min(total, start + state.grid.rows.length - 1) : 0;
		var html = '<span>' + (total ? ('Showing ' + start + ' to ' + end + ' of ' + total + ' SKUs') : '0 SKUs') + '</span>';
		if (hasActiveGridFilters()) {
			html += '<button type="button" class="sl-clear-filters" id="sl-clear-filters">Clear filters</button>';
		}
		el.innerHTML = html;
		var clearBtn = document.getElementById('sl-clear-filters');
		if (clearBtn) {
			clearBtn.addEventListener('click', function () {
				state.grid.search = '';
				state.grid.stock = 'all';
				state.grid.cat = 0;
				state.grid.managed = 1;
				state.grid.health = '';
				state.grid.page = 1;
				document.getElementById('sl-search').value = '';
				document.getElementById('sl-filter-stock').value = 'all';
				document.getElementById('sl-filter-cat').value = '0';
				document.getElementById('sl-managed').checked = true;
				document.querySelectorAll('#sl-health-pills button').forEach(function (x) { x.classList.remove('is-active'); });
				loadGrid();
			});
		}
	}

	function applyGridData(data) {
		state.grid.rows = data.rows || [];
		state.grid.total = data.total || 0;
		state.grid.pages = Math.max(1, data.pages || 1);
		if (state.grid.page > state.grid.pages) {
			state.grid.page = state.grid.pages;
			syncUrl();
			loadGrid();
			return;
		}
		renderGrid();
		renderGridMeta();
		renderPager(pagerEl, state.grid, loadGrid);
		restoreScroll();
	}

	function loadGrid() {
		if (!state.grid.rows.length) { renderSkeleton(gridEl, 7, 8); }
		req('/products', {
			signal: nextSignal('grid'),
			query: {
				page: state.grid.page,
				search: state.grid.search,
				stock: state.grid.stock,
				category: state.grid.cat,
				managed: state.grid.managed,
				orderby: state.grid.orderby,
				health: state.grid.health
			}
		})
			.then(applyGridData)
			.catch(function (e) {
				if (isAbort(e)) { return; }
				gridEl.innerHTML = '<p>' + esc(e.message) + '</p>';
			});
	}

	function treeRows() {
		var parents = [];
		var parentIds = {};
		var byParent = {};
		state.grid.rows.forEach(function (row, idx) {
			row.__idx = idx;
			if (row.type !== 'product_variation' || !row.parent_id) {
				parents.push(row);
				parentIds[row.id] = true;
			}
		});
		state.grid.rows.forEach(function (row) {
			if (row.type === 'product_variation' && row.parent_id) {
				if (parentIds[row.parent_id]) {
					if (!byParent[row.parent_id]) { byParent[row.parent_id] = []; }
					byParent[row.parent_id].push(row);
				} else {
					/* Variation whose parent is unmanaged/filtered out renders as standalone row. */
					parents.push(row);
				}
			}
		});
		return { parents: parents, children: byParent };
	}

	function proColumnKeys(rows, ctx) {
		var keys = [];
		rows.forEach(function (r) {
			var cols = r[(ctx || 'grid') + '_columns'];
			if (cols) {
				Object.keys(cols).forEach(function (k) {
					if (keys.indexOf(k) === -1) { keys.push(k); }
				});
			}
		});
		return keys;
	}

	function proHeader(rows, ctx) {
		return proColumnKeys(rows, ctx).map(function (k) { return '<th class="num-h">' + esc(k) + '</th>'; }).join('');
	}

	function proCells(row, keys, ctx) {
		if (!keys.length) { return ''; }
		var cols = row[(ctx || 'grid') + '_columns'] || {};
		return keys.map(function (k) {
			var v = cols[k];
			return '<td class="num" data-label="' + esc(k) + '">' + esc(v === undefined || v === null ? 'N/A' : v) + '</td>';
		}).join('');
	}

	function renderGrid() {
		var tree = treeRows();
		var proKeys = proColumnKeys(state.grid.rows, 'grid');
		var html = '<table class="sl-table widefat"><thead><tr>' +
			'<th>Product</th><th class="num-h col-stock">Available</th><th>Allocation</th><th>Rules</th>' + proHeader(state.grid.rows, 'grid') + '<th>Health</th>' +
			'</tr></thead><tbody>';

		if (!tree.parents.length) {
			html += '<tr><td colspan="' + (5 + proKeys.length) + '" class="sl-empty-row">No matching products found.</td></tr>';
		}

		tree.parents.forEach(function (row) {
			var kids = tree.children[row.id] || [];
			var open = !!state.grid.expanded[row.id];
			var stagedCls = state.grid.staged[row.id] ? ' is-staged' : '';
			html += '<tr class="sl-parent' + stagedCls + '" data-id="' + row.id + '" data-idx="' + row.__idx + '">' + cells(row, kids.length, open, false, proKeys) + '</tr>';
			kids.forEach(function (kid) {
				var kidStagedCls = state.grid.staged[kid.id] ? ' is-staged' : '';
				html += '<tr class="sl-child' + (open ? '' : ' is-hidden') + kidStagedCls + '" data-parent="' + row.id + '" data-id="' + kid.id + '" data-idx="' + kid.__idx + '">' + cells(kid, 0, false, true, proKeys) + '</tr>';
			});
		});

		html += '</tbody></table>';
		gridEl.innerHTML = html;
		bindGrid();
		updateBatchBar();
	}

	function computePending(row, edit) {
		var base = row.stock === null ? 0 : row.stock;
		if (edit.mode === '+') { return base + edit.qty; }
		if (edit.mode === '-') {
			var next = base - edit.qty;
			return row.backorders === 'no' ? Math.max(0, next) : next;
		}
		return edit.qty;
	}

	function stagedBadgeText(row, edit) {
		if (!edit) { return ''; }
		var base = row.stock === null ? 0 : row.stock;
		var pending = computePending(row, edit);
		var diff = pending - base;
		return base + ' \u2192 ' + pending + ' (' + (diff > 0 ? '+' : '') + diff + ')';
	}

	function thumbHtml(row) {
		if (row.thumb) {
			return '<img class="sl-thumb" src="' + esc(row.thumb).replace(/"/g, '&quot;') + '" alt="" loading="lazy" width="44" height="44">';
		}
		return '<span class="sl-thumb sl-thumb-ph" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg></span>';
	}

	function productIdentityHtml(row, kidCount, open, showHistory) {
		var hasMeta = !!(row.has_note || row.bin);
		var out = '<div class="sl-prod-cell">';
		if (kidCount > 0) {
			out += '<button type="button" class="sl-expander' + (open ? ' is-open' : '') + '" aria-label="Toggle variations">' +
				'<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg></button>';
		}
		out += thumbHtml(row) + '<div class="sl-prod-body"><div class="sl-prod-head">' +
			'<span class="sl-prod-title">' + esc(row.name) + '</span>';
		if (row.type === 'product_variation' && row.attrs && row.attrs.length) {
			out += row.attrs.map(function (a) { return '<span class="sl-attr-pill">' + esc(a) + '</span>'; }).join('');
		}
		out += '<span class="sl-row-actions' + (hasMeta ? ' has-active' : '') + '">' +
			'<button type="button" class="sl-note-btn' + (hasMeta ? ' has-note' : '') + '" data-pid="' + row.id + '" aria-label="Product details & note" title="' + (hasMeta ? 'Edit details, bin & note' : 'Add details, bin or note') + '">' +
			'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg></button>';
		if (showHistory) {
			out += '<button type="button" class="sl-history-btn" data-pid="' + row.id + '" data-sku="' + esc(row.sku || '').replace(/"/g, '&quot;') + '" aria-label="View stock history" title="Stock history">' +
				'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg></button>';
		}
		if (row.edit_url) {
			out += '<a class="sl-edit-link" href="' + esc(row.edit_url).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer" aria-label="Edit in WooCommerce" title="Edit in WooCommerce">' +
				'<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg></a>';
		}
		out += '</span></div><div class="sl-prod-sub">' +
			'<span class="sl-sku-code">' + esc(row.sku || 'No SKU') + '</span>';
		if (row.gtin) {
			out += '<span class="sl-sub-sep">&middot;</span><span class="sl-gtin-inline">' + esc(row.gtin) + '</span>';
		}
		if (row.bin) {
			out += '<span class="sl-bin-tag">' + esc(row.bin) + '</span>';
		}
		out += '</div></div></div>';
		return out;
	}

	function allocationCell(row) {
		var pack = row.packing_qty || 0;
		var avail = row.stock === null ? 0 : Math.max(0, row.stock);
		var shelf = avail + pack;
		var html = '<div class="sl-metric-stack">';
		if (pack > 0) {
			html += '<span class="sl-pill packing" data-pid="' + row.id + '" role="button" tabindex="0">+' + esc(pack) + ' packing</span>';
		}
		if (row.managed) {
			html += '<span class="sl-metric-sub' + (pack > 0 ? '' : ' is-main') + '">' + esc(shelf) + ' on shelf</span>';
		} else if (!pack) {
			html += '<span class="sl-muted-empty">None</span>';
		}
		html += '</div>';
		return html;
	}

	function rulesCell(row) {
		var bo = row.backorders || 'no';
		var boLabel = bo === 'yes' ? 'Backorders on' : (bo === 'notify' ? 'Backorders notify' : 'No backorders');
		var boCls = bo === 'no' ? 'is-off' : 'is-on';
		var lowTxt = row.low_threshold ? ('Low \u2264 ' + esc(row.low_threshold)) : 'Low: off';
		return '<button type="button" class="sl-rules-btn" data-pid="' + row.id + '" title="Click to edit threshold & backorders">' +
			'<span class="sl-rules-low">' + lowTxt + '</span>' +
			'<span class="sl-rules-bo ' + boCls + '">' + esc(boLabel) + '</span>' +
			'</button>';
	}

	function cells(row, kidCount, open, isChild, proKeys) {
		return '<td class="name' + (isChild ? ' sl-child-name' : '') + '">' + productIdentityHtml(row, kidCount, open, true) + '</td>' +
			'<td class="num" data-cell="stock">' + stockCell(row) + '</td>' +
			'<td data-label="Allocation">' + allocationCell(row) + '</td>' +
			'<td data-label="Rules">' + rulesCell(row) + '</td>' +
			proCells(row, proKeys, 'grid') +
			'<td class="sl-risk-cell">' + riskBadge(row.risk) + '</td>';
	}

	function stockCell(row) {
		if (!row.managed) {
			return '<span class="sl-unmanaged-cell">' +
				'<span class="sl-pill risk-unknown">Unmanaged</span>' +
				'<button type="button" class="button button-small sl-track-btn" data-pid="' + row.id + '">Track</button>' +
				'</span>';
		}
		var staged = state.grid.staged[row.id];
		var val = staged
			? (staged.raw !== undefined ? staged.raw : (staged.mode === '=' ? String(staged.qty) : staged.mode + String(staged.qty)))
			: (row.stock === null ? '' : String(row.stock));
		var zeroCls = (!staged && row.stock !== null && row.stock <= 0) ? ' is-zero' : '';
		return '<div class="sl-stock-wrap">' +
			'<span class="sl-stock-cell">' +
			'<button type="button" class="sl-step sl-step-minus" aria-label="Decrease">-</button>' +
			'<input type="text" class="sl-stock-input' + zeroCls + '" data-pid="' + row.id + '" value="' + esc(val) + '" placeholder="0" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false">' +
			'<button type="button" class="sl-step sl-step-plus" aria-label="Increase">+</button>' +
			'</span>' +
			'<span class="sl-staged-badge" data-badge="' + row.id + '">' + esc(stagedBadgeText(row, staged)) + '</span>' +
			'</div>';
	}

	function riskBadge(risk) {
		if (!risk) { return ''; }
		var map = { critical: 'Critical', low: 'Low', safe: 'Safe', healthy: 'Healthy', dead: 'Dead', unknown: 'No data' };
		var lvl = risk.level || 'unknown';
		var label = map[lvl] || lvl;
		if (risk.days_left !== null && risk.days_left !== undefined && lvl !== 'unknown' && lvl !== 'dead') {
			label += ' \u00b7 ' + risk.days_left + 'd';
		}
		return '<span class="sl-pill sl-status-pill risk-' + esc(lvl) + '">' + esc(label) + '</span>';
	}

	function bindGrid() {
		gridEl.querySelectorAll('.sl-expander').forEach(function (b) {
			b.addEventListener('click', function () {
				var pid = parseInt(b.closest('tr').getAttribute('data-id'), 10);
				state.grid.expanded[pid] = !state.grid.expanded[pid];
				renderGrid();
			});
		});

		gridEl.querySelectorAll('.sl-stock-input').forEach(function (input) {
			input.addEventListener('keydown', onGridKeydown);
			/* While the user is typing we only stage; the value is never rewritten,
			   so backspace can empty the field or hold a bare +/- prefix. */
			input.addEventListener('input', function () { stageEdit(input, false); });
			input.addEventListener('change', function () { stageEdit(input, false); });
			input.addEventListener('blur', onGridBlur);
			input.addEventListener('focus', function () { input.select(); });
		});

		gridEl.querySelectorAll('.sl-step').forEach(function (b) {
			b.addEventListener('click', function () {
				var tr0 = b.closest('tr');
				var input = tr0.querySelector('.sl-stock-input');
				var row0 = state.grid.rows[parseInt(tr0.getAttribute('data-idx'), 10)];
				if (!row0) { return; }
				var staged0 = state.grid.staged[row0.id];
				var cur = staged0 ? computePending(row0, staged0) : (row0.stock !== null ? row0.stock : 0);
				var next = cur + (b.classList.contains('sl-step-plus') ? 1 : -1);
				input.value = String(row0.backorders === 'no' ? Math.max(0, next) : next);
				stageEdit(input);
			});
		});

		gridEl.querySelectorAll('.sl-track-btn').forEach(function (b) {
			b.addEventListener('click', function () {
				req('/stock/manage', { method: 'POST', body: { product_id: parseInt(b.getAttribute('data-pid'), 10), manage: 1 } })
					.then(function () { toast('Stock tracking enabled'); loadGrid(); loadSummary(); })
					.catch(function (e) { toast(e.message, true); });
			});
		});

		gridEl.querySelectorAll('.sl-note-btn, .sl-rules-btn').forEach(function (b) {
			b.addEventListener('click', function () {
				var pid = parseInt(b.getAttribute('data-pid'), 10);
				var noteBtn = b.closest('tr') ? b.closest('tr').querySelector('.sl-note-btn') : b;
				openNote(pid, noteBtn);
			});
		});

		gridEl.querySelectorAll('.sl-history-btn').forEach(function (b) {
			b.addEventListener('click', function () {
				var q = b.getAttribute('data-sku') || b.getAttribute('data-pid') || '';
				state.ledger.search = q;
				state.ledger.page = 1;
				var input = document.getElementById('sl-ledger-search');
				if (input) { input.value = q; }
				activateTab('ledger');
			});
		});

		gridEl.querySelectorAll('.sl-pill.packing').forEach(function (pill) {
			pill.addEventListener('click', function () { openPacking(parseInt(pill.getAttribute('data-pid'), 10), pill); });
		});
	}

	function parseEdit(raw) {
		raw = raw.trim();
		if (raw === '') { return null; }
		var m = /^([+\-=])?(\d+)$/.exec(raw);
		if (!m) { return null; }
		var mode = m[1] || '=';
		var qty = parseInt(m[2], 10);
		if (isNaN(qty)) { return null; }
		return { mode: mode, qty: qty, raw: raw };
	}

	function onGridKeydown(e) {
		var input = e.target;
		var tr = input.closest('tr');

		if (e.key === 'Enter') {
			e.preventDefault();
			stageEdit(input);
			var next = tr.nextElementSibling;
			while (next && next.classList.contains('is-hidden')) { next = next.nextElementSibling; }
			if (next) {
				var ni = next.querySelector('.sl-stock-input');
				if (ni) { ni.focus(); }
			}
		} else if (e.key === 'Escape') {
			e.preventDefault();
			var row = state.grid.rows[parseInt(tr.getAttribute('data-idx'), 10)];
			unstage(row, tr, input);
			input.blur();
		}
	}

	function onGridBlur(e) {
		stageEdit(e.target, true);
	}

	function stageEdit(input, restore) {
		var tr = input.closest('tr');
		var idx = parseInt(tr.getAttribute('data-idx'), 10);
		var row = state.grid.rows[idx];
		if (!row || !row.managed) { return; }

		var parsed = parseEdit(input.value);
		if (!parsed) {
			/* Empty or partial ("+" / "-") input: drop the staged edit but keep
			   whatever the user is typing. Only when the field is left (blur)
			   do we snap back to the original stock value. */
			unstage(row, tr, input, restore === true);
			return;
		}

		var base = row.stock === null ? 0 : row.stock;
		var pending = computePending(row, parsed);

		if (pending === base) {
			unstage(row, tr, input, restore === true);
			return;
		}

		state.grid.staged[row.id] = { product_id: row.id, mode: parsed.mode, qty: parsed.qty, raw: parsed.raw };
		tr.classList.add('is-staged');
		var badge = tr.querySelector('.sl-staged-badge');
		if (badge) {
			badge.textContent = stagedBadgeText(row, state.grid.staged[row.id]);
		}
		updateBatchBar();
	}

	function unstage(row, tr, input, restoreValue) {
		if (!row) { return; }
		delete state.grid.staged[row.id];
		tr.classList.remove('is-staged');
		var badge = tr.querySelector('.sl-staged-badge');
		if (badge) { badge.textContent = ''; }
		if (input && restoreValue !== false) { input.value = row.stock === null ? '' : row.stock; }
		updateBatchBar();
	}

	function updateBatchBar() {
		var n = Object.keys(state.grid.staged).length;
		var bar = document.getElementById('sl-batch-bar');
		document.getElementById('sl-batch-count').textContent = n + (n === 1 ? ' change staged' : ' changes staged');
		var commitBtn = document.getElementById('sl-batch-commit');
		if (commitBtn) { commitBtn.textContent = n ? 'Update Stock (' + n + ')' : 'Commit Batch'; }
		bar.classList.toggle('is-hidden', n === 0);
	}

	document.getElementById('sl-batch-discard').addEventListener('click', function () {
		state.grid.staged = {};
		loadGrid();
	});

	document.getElementById('sl-batch-commit').addEventListener('click', function () {
		var rows = Object.keys(state.grid.staged).map(function (k) {
			var r = state.grid.staged[k];
			return { product_id: r.product_id, mode: r.mode, qty: r.qty };
		});
		if (!rows.length) { return; }
		var reason = document.getElementById('sl-batch-reason').value;
		var commitBtn = document.getElementById('sl-batch-commit');
		commitBtn.disabled = true;

		var chunks = [];
		for (var i = 0; i < rows.length; i += 100) {
			chunks.push(rows.slice(i, i + 100));
		}

		var totalOk = 0;
		var chain = Promise.resolve();
		chunks.forEach(function (chunk) {
			chain = chain.then(function () {
				return req('/stock/batch', { method: 'POST', body: { rows: chunk, reason: reason } })
					.then(function (r) {
						(r.results || []).forEach(function (x) {
							if (x.ok) {
								totalOk++;
								delete state.grid.staged[x.product_id];
							}
						});
					});
			});
		});

		chain
			.then(function () {
				toast('Committed ' + totalOk + ' of ' + rows.length + ' changes');
				loadGrid();
				loadSummary();
			})
			.catch(function (e) { toast(e.message, true); })
			.finally(function () { commitBtn.disabled = false; });
	});

	function renderStockSummary(s) {
		if (!s) { return; }
		var cur = (boot.currency && boot.currency.symbol) ? boot.currency.symbol : '';
		var el = document.getElementById('sl-stock-summary');
		if (!el) { return; }
		var cards = '<div class="sl-card"><strong>' + esc(s.units) + '</strong><span>Total Units</span></div>' +
			'<div class="sl-card"><strong>' + esc(cur + Number(s.retail_value).toFixed(2)) + '</strong><span>Retail Value</span></div>';
		if (boot.showCosts !== false) {
			cards += '<div class="sl-card"><strong>' + esc(cur + Number(s.cost_value).toFixed(2)) + '</strong><span>Stock Cost Value</span></div>';
		}
		(s.extra_cards || []).forEach(function (c) {
			cards += '<div class="sl-card"><strong>' + esc(c.value) + '</strong><span>' + esc(c.label) + '</span></div>';
		});
		el.innerHTML = cards;
	}

	function loadSummary() {
		req('/summary').then(renderStockSummary).catch(function () {});
	}

	function openPacking(pid, anchor) {
		req('/packing/' + pid)
			.then(function (data) {
				var existing = appEl.querySelector('.sl-popover');
				if (existing) { existing.remove(); }

				var pop = document.createElement('div');
				pop.className = 'sl-popover';
				var listHtml = data.orders.map(function (o) {
					return '<li><a href="' + esc(o.admin_url).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer">Order #' + esc(o.order_id) + '</a><span>' + esc(o.qty) + ' units</span></li>';
				}).join('');
				pop.innerHTML = '<h4>Orders packing ' + esc(data.total) + ' units</h4><ul>' + (listHtml || '<li><em>No matching orders.</em></li>') + '</ul>';

				appEl.appendChild(pop);
				var rect = anchor.getBoundingClientRect();
				pop.style.top = Math.min(window.innerHeight - 160, rect.bottom + 6) + 'px';
				pop.style.left = Math.max(8, Math.min(window.innerWidth - 260, rect.left - 40)) + 'px';

				setTimeout(function () {
					document.addEventListener('click', function close(ev) {
						if (!pop.contains(ev.target) && ev.target !== anchor) {
							pop.remove();
							document.removeEventListener('click', close);
						}
					});
				}, 0);
			})
			.catch(function (e) { toast(e.message, true); });
	}

	/* Exposed for the Pro tab script (pro.js runs outside this closure). */
	window.TALLYMAN_LOCALIZE_TIMES = localizeTimes;

	function localizeTimes(scope) {
		/* dateStyle/timeStyle cannot be combined with timeZoneName (throws a
		   RangeError), so build the format from components instead. */
		var fmt;
		try {
			fmt = new Intl.DateTimeFormat(undefined, {
				day: 'numeric', month: 'short', year: 'numeric',
				hour: 'numeric', minute: '2-digit', hour12: true
			});
		} catch (e) {
			try {
				fmt = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });
			} catch (e2) {
				return;
			}
		}
		(scope || document).querySelectorAll('[data-utc]').forEach(function (td) {
			var iso = td.getAttribute('data-utc');
			if (!iso) { return; }
			var d = new Date(iso);
			if (!isNaN(d.getTime())) {
				td.textContent = fmt.format(d);
				td.title = iso + ' (UTC)';
			}
		});
	}

	function renderPager(el, s, loader) {
		var html = '<button type="button" class="button"' + (s.page <= 1 ? ' disabled' : '') + ' data-pg="1">First</button>' +
			'<button type="button" class="button"' + (s.page <= 1 ? ' disabled' : '') + ' data-pg="' + (s.page - 1) + '">Prev</button>' +
			'<span class="sl-pageinfo">Page ' + s.page + ' of ' + s.pages + '</span>' +
			'<button type="button" class="button"' + (s.page >= s.pages ? ' disabled' : '') + ' data-pg="' + (s.page + 1) + '">Next</button>' +
			'<button type="button" class="button"' + (s.page >= s.pages ? ' disabled' : '') + ' data-pg="' + s.pages + '">Last</button>';
		el.innerHTML = html;
		el.querySelectorAll('button').forEach(function (b) {
			b.addEventListener('click', function () {
				if (b.disabled) { return; }
				s.page = Math.max(1, Math.min(s.pages, parseInt(b.getAttribute('data-pg'), 10)));
				syncUrl();
				loader();
			});
		});
	}

	/* ---------------- smart planner ---------------- */

	var plannerEl = document.getElementById('sl-planner');
	var plannerPager = document.getElementById('sl-planner-pager');

	var multTimer = null;
	document.querySelectorAll('#sl-whatif button[data-mult]').forEach(function (b) {
		b.addEventListener('click', function () {
			document.querySelectorAll('#sl-whatif button').forEach(function (x) { x.classList.remove('is-active'); });
			b.classList.add('is-active');
			state.planner.mult = parseFloat(b.getAttribute('data-mult')) || 1.0;
			var customEl = document.getElementById('sl-custom-mult');
			if (customEl) { customEl.value = String(Math.round(state.planner.mult * 100)); }
			renderPlanner();
			loadPlannerSummary();
		});
	});

	document.getElementById('sl-custom-mult').addEventListener('input', function (e) {
		var pct = Math.max(1, Math.min(500, parseFloat(e.target.value) || 100));
		state.planner.mult = pct / 100;
		document.querySelectorAll('#sl-whatif button').forEach(function (x) { x.classList.remove('is-active'); });
		renderPlanner();
		clearTimeout(multTimer);
		multTimer = setTimeout(loadPlannerSummary, 220);
	});

	var exportPlannerBtn = document.getElementById('sl-export-planner');
	if (exportPlannerBtn) {
		exportPlannerBtn.addEventListener('click', function () {
			req('/export/planner', { query: { mult: state.planner.mult, risk: state.planner.filter } })
				.then(downloadCsv)
				.catch(function (e) { toast(e.message, true); });
		});
	}

	var plannerRecalc = document.getElementById('sl-planner-recalc');
	if (plannerRecalc) {
		plannerRecalc.addEventListener('click', function () {
			plannerRecalc.disabled = true;
			req('/forecast/run', { method: 'POST' })
				.then(function () {
					toast('Forecast recalculation queued in background');
					setTimeout(function () { if (state.tab === 'planner') { loadPlanner(); } }, 2500);
				})
				.catch(function (e) { toast(e.message, true); })
				.finally(function () { plannerRecalc.disabled = false; });
		});
	}

	document.querySelectorAll('#sl-planner-filters button').forEach(function (b) {
		b.addEventListener('click', function () {
			state.planner.filter = b.getAttribute('data-pfilter') || 'all';
			state.planner.page = 1;
			document.querySelectorAll('#sl-planner-filters button').forEach(function (x) {
				x.classList.toggle('is-active', x === b);
			});
			loadPlanner();
		});
	});

	function loadPlannerSummary() {
		req('/planner/summary', { signal: nextSignal('plannerSum'), query: { mult: state.planner.mult } })
			.then(function (sum) {
				state.planner.summary = sum;
				renderPlannerSummary();
			})
			.catch(function (e) {
				if (!isAbort(e)) { renderPlannerSummary(); }
			});
	}

	function loadPlanner() {
		if (!state.planner.rows.length) { renderSkeleton(plannerEl, 6, 8); }
		loadPlannerSummary();
		req('/products', {
			signal: nextSignal('planner'),
			query: {
				page: state.planner.page,
				managed: 1,
				orderby: 'risk',
				risk: state.planner.filter === 'all' ? '' : state.planner.filter
			}
		})
			.then(function (data) {
				state.planner.rows = data.rows || [];
				state.planner.total = data.total || 0;
				state.planner.pages = Math.max(1, data.pages || 1);
				if (state.planner.page > state.planner.pages) {
					state.planner.page = state.planner.pages;
					syncUrl();
					loadPlanner();
					return;
				}
				renderPlanner();
				renderPager(plannerPager, state.planner, loadPlanner);
				restoreScroll();
			})
			.catch(function (e) {
				if (isAbort(e)) { return; }
				plannerEl.innerHTML = '<p>' + esc(e.message) + '</p>';
			});
	}

	function renderPlannerSummary() {
		var sum = state.planner.summary;
		if (!sum) { return; }
		var cur = (boot.currency && boot.currency.symbol) ? boot.currency.symbol : '';
		var revFmt = cur + Number(sum.revenue_at_risk || 0).toFixed(2);
		var critDays = sum.critical_days !== undefined ? sum.critical_days : ((settings.lead_time || 0) + (settings.safety_buffer || 0));

		var el = document.getElementById('sl-planner-summary');
		el.innerHTML =
			'<div class="sl-card risk"><strong>' + esc(sum.critical) + '</strong><span>Critical stockout risk (\u2264 ' + esc(critDays) + 'd), ' + esc(revFmt) + ' at risk</span></div>' +
			'<div class="sl-card"><strong>' + esc(sum.low) + '</strong><span>SKUs to reorder soon</span></div>' +
			'<div class="sl-card"><strong>' + esc(sum.dead) + '</strong><span>Dead SKUs (no sales in 60+ days)</span></div>';

		/* Extension point: the Pro script may append extra KPI cards here. */
		document.dispatchEvent(new CustomEvent('sl:planner-summary'));
	}

	function renderPlanner() {
		var mult = state.planner.mult;
		var lead = settings.lead_time;
		var cover = settings.target_cover;
		var buffer = settings.safety_buffer;

		var proKeys = proColumnKeys(state.planner.rows, 'planner');
		var html = '<table class="sl-table widefat"><thead><tr>' +
			'<th>Product</th><th class="num-h">Stock</th><th class="num-h">Velocity</th><th class="num-h">Runway</th><th class="num-h">Reorder</th>' + proHeader(state.planner.rows, 'planner') + '<th>Action Plan</th>' +
			'</tr></thead><tbody>';

		var rows = state.planner.rows;

		if (!rows.length) {
			html += '<tr><td colspan="' + (6 + proKeys.length) + '" class="sl-empty-row">No matching SKUs.</td></tr>';
		}

		rows.forEach(function (row) {
			var risk = row.risk || {};
			var vel = (risk.vel || 0) * mult;
			var rawStock = row.stock === null ? 0 : row.stock;
			var avail = Math.max(0, rawStock);
			var daysLeft = vel > 0 ? Math.floor(avail / vel) : null;
			var reorder = vel > 0 ? Math.max(0, Math.ceil(vel * (lead + cover + buffer) - avail)) : 0;
			var stockoutDate = daysLeft !== null
				? new Date(Date.now() + daysLeft * 86400000).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
				: null;
			var orderDate = daysLeft !== null
				? new Date(Date.now() + Math.max(0, daysLeft - lead - buffer) * 86400000).toLocaleDateString(undefined, { month: 'short', day: 'numeric' })
				: null;

			var effRisk = risk.level || 'unknown';
			if (rawStock <= 0 || (daysLeft !== null && daysLeft <= lead + buffer)) {
				effRisk = 'critical';
			} else if (daysLeft !== null && daysLeft <= lead + cover + buffer) {
				effRisk = 'low';
			}

			var verdictHtml = '<span class="sl-verdict-sub">No recent sales velocity yet.</span>';
			if (vel > 0) {
				var trendBadge = '';
				if (risk.trend_pct && Math.round(risk.trend_pct) !== 0) {
					var trVal = Math.round(risk.trend_pct);
					trendBadge = ' <span class="sl-trend ' + (trVal > 0 ? 'is-up' : 'is-down') + '">' + (trVal > 0 ? '+' : '') + trVal + '%</span>';
				}
				var headline = reorder > 0
					? ('Order ' + reorder + ' units by ' + orderDate)
					: ('Well stocked. Next check ' + orderDate);
				verdictHtml = '<strong class="sl-verdict-head">' + esc(headline) + '</strong>' +
					'<span class="sl-verdict-sub">' + esc(vel.toFixed(1) + '/day') + trendBadge + ' &middot; ' + esc(daysLeft + 'd left') + ' &middot; ' + esc('Lead ' + lead + 'd') + '</span>';
			} else if (rawStock <= 0) {
				verdictHtml = '<strong class="sl-verdict-head is-alert">Out of stock</strong><span class="sl-verdict-sub">Restock or review demand.</span>';
			}

			var runwayCell = daysLeft === null
				? '<span class="sl-muted-empty">N/A</span>'
				: '<div class="sl-metric-stack"><span class="sl-metric-main">' + esc(daysLeft) + 'd</span><span class="sl-metric-sub">' + esc(stockoutDate) + '</span></div>';

			html += '<tr data-risk="' + esc(effRisk) + '">' +
				'<td class="name">' + productIdentityHtml(row, 0, false, false) + '</td>' +
				'<td class="num" data-label="Stock"><strong>' + (row.stock === null ? 'N/A' : esc(row.stock)) + '</strong></td>' +
				'<td class="num" data-label="Velocity">' + esc(vel.toFixed(1)) + '/d</td>' +
				'<td class="num" data-label="Runway">' + runwayCell + '</td>' +
				'<td class="num" data-label="Reorder">' + (reorder > 0 ? '<span class="sl-reorder-pill">' + esc(reorder) + '</span>' : '<span class="sl-muted-empty">0</span>') + '</td>' +
				proCells(row, proKeys, 'planner') +
				'<td class="verdict" data-label="Action Plan"><div class="sl-verdict">' + verdictHtml + '</div></td>' +
				'</tr>';
		});

		html += '</tbody></table>';
		plannerEl.innerHTML = html;
		plannerEl.querySelectorAll('.sl-note-btn').forEach(function (b) {
			b.addEventListener('click', function () { openNote(parseInt(b.getAttribute('data-pid'), 10), b); });
		});
	}

	/* ---------------- audit ledger ---------------- */

	var ledgerEl = document.getElementById('sl-ledger');
	var ledgerPager = document.getElementById('sl-ledger-pager');

	document.getElementById('sl-ledger-search').addEventListener('input', function (e) {
		clearTimeout(searchTimer);
		var val = e.target.value;
		searchTimer = setTimeout(function () {
			state.ledger.search = val;
			state.ledger.page = 1;
			loadLedger();
		}, 260);
	});

	document.getElementById('sl-ledger-source').addEventListener('change', function (e) {
		state.ledger.source = e.target.value;
		state.ledger.page = 1;
		loadLedger();
	});

	function loadLedger() {
		if (!state.ledger.rows.length) { renderSkeleton(ledgerEl, 9, 8); }
		req('/ledger', {
			signal: nextSignal('ledger'),
			query: { page: state.ledger.page, search: state.ledger.search, source: state.ledger.source }
		})
			.then(function (data) {
				state.ledger.rows = data.rows || [];
				state.ledger.total = data.total || 0;
				state.ledger.pages = Math.max(1, data.pages || 1);
				if (state.ledger.page > state.ledger.pages) {
					state.ledger.page = state.ledger.pages;
					syncUrl();
					loadLedger();
					return;
				}
				renderLedger();
				renderPager(ledgerPager, state.ledger, loadLedger);
				restoreScroll();
			})
			.catch(function (e) {
				if (isAbort(e)) { return; }
				ledgerEl.innerHTML = '<p>' + esc(e.message) + '</p>';
			});
	}

	function ledgerDetailsHtml(row) {
		var parts = [];
		if (row.source === 'order' && row.ref_id) {
			if (row.order_url) {
				parts.push('<a href="' + esc(row.order_url).replace(/"/g, '&quot;') + '" target="_blank" rel="noopener noreferrer">Order #' + esc(row.ref_id) + '</a>');
			} else {
				parts.push('Order #' + esc(row.ref_id));
			}
		}
		if (row.user_name) {
			parts.push('by ' + esc(row.user_name));
		}
		if (row.note) {
			parts.push(esc(row.note));
		}
		return parts.length ? parts.join('<span class="sl-ledger-sep">&middot;</span>') : '<span class="sl-muted-empty">None</span>';
	}

	function renderLedger() {
		var html = '<table class="sl-table widefat"><thead><tr>' +
			'<th>When</th><th>Product</th><th class="num-h">Change</th><th class="num-h">Delta</th><th>Source</th><th>Details</th><th>Batch</th>' +
			'</tr></thead><tbody>';

		if (!state.ledger.rows.length) {
			html += '<tr><td colspan="7" class="sl-empty-row">No ledger entries found.</td></tr>';
		}

		state.ledger.rows.forEach(function (row) {
			var deltaCls = row.delta > 0 ? 'is-pos' : (row.delta < 0 ? 'is-neg' : 'is-flat');
			var batchHtml = '<span class="sl-muted-empty">None</span>';
			if (row.batch_id) {
				var activeCls = state.ledger.search === row.batch_id ? ' is-active' : '';
				batchHtml = '<span class="sl-batch-wrap">' +
					'<button type="button" class="sl-batch-btn' + activeCls + '" data-batch="' + esc(row.batch_id) + '" title="' + (activeCls ? 'Clear batch filter' : 'Filter by this batch') + '">' + esc(row.batch_id.slice(0, 8)) + '</button>' +
					'</span>';
			}

			var oldStr = row.old_qty === null ? 'N/A' : String(row.old_qty);
			var newStr = row.new_qty === null ? 'N/A' : String(row.new_qty);

			html += '<tr>' +
				'<td class="sl-when" data-label="When" data-utc="' + esc(row.created_at_utc || '') + '">' + esc(row.created_at_local || row.created_at) + '</td>' +
				'<td class="name"><div class="sl-ledger-prod"><span class="sl-prod-title">' + esc(row.product_name || ('#' + row.product_id)) + '</span><span class="sl-sku-code">' + esc(row.sku || 'No SKU') + '</span></div></td>' +
				'<td class="num sl-change-cell" data-label="Change"><span class="sl-change-old">' + esc(oldStr) + '</span><span class="sl-change-arr">&rarr;</span><strong class="sl-change-new">' + esc(newStr) + '</strong></td>' +
				'<td class="num" data-label="Delta"><span class="sl-delta-pill ' + deltaCls + '">' + (row.delta > 0 ? '+' : '') + esc(row.delta) + '</span></td>' +
				'<td class="sl-ledger-src" data-label="Source"><span class="sl-pill src-' + esc(row.source) + '">' + esc(row.source) + '</span></td>' +
				'<td class="sl-ledger-details" data-label="Details">' + ledgerDetailsHtml(row) + '</td>' +
				'<td class="sl-ledger-batch" data-label="Batch">' + batchHtml + '</td>' +
				'</tr>';
		});

		html += '</tbody></table>';

		ledgerEl.innerHTML = html;
		localizeTimes(ledgerEl);

		ledgerEl.querySelectorAll('.sl-batch-btn').forEach(function (b) {
			b.addEventListener('click', function () {
				var bid = b.getAttribute('data-batch') || '';
				var next = state.ledger.search === bid ? '' : bid;
				state.ledger.search = next;
				state.ledger.page = 1;
				var input = document.getElementById('sl-ledger-search');
				if (input) { input.value = next; }
				loadLedger();
			});
		});
	}

	/* ---------------- boot ---------------- */

	if (preload.categories) {
		populateCategories(preload.categories);
	}
	if (preload.summary) {
		renderStockSummary(preload.summary);
	} else {
		loadSummary();
	}

	(function bootFromUrl() {
		var params = new URLSearchParams(window.location.search);
		var tab = params.get('tallyman_tab') || 'grid';
		var page = parseInt(params.get('tallyman_page'), 10) || 1;
		if (tab === 'planner') { state.planner.page = page; }
		else if (tab === 'ledger') { state.ledger.page = page; }
		else { state.grid.page = page; tab = tab === 'pro' ? 'pro' : 'grid'; }

		if (tab === 'grid' && page === 1 && preload.products) {
			state.tab = 'grid';
			syncUrl();
			applyGridData(preload.products);
			return;
		}
		if (document.querySelector('.sl-tab[data-tab="' + tab + '"]')) {
			activateTab(tab);
		} else {
			loadGrid();
		}
	})();
})();
