/*
 * Container edit screen (post type "container"), plan: docs/container-edit-page-redesign-plan.md
 *
 * 1. Summary panel (includes/container-display.php): filled from the data-* attributes of the totals rows of
 *    Container Orders and Container Orders Prices. Nothing is recalculated here.
 * 2. Container Orders Prices: a header row per order (label, items, order total, CSV total, difference) above
 *    the order's rows, which stay open; the Order column is hidden (the name is in the header). Filters
 *    (differences, over $1, not in the invoice, not in the container), search, and expand / collapse of all
 *    orders together from the toolbar. Without JS the table stays flat and complete.
 * 3. Container Orders: filters (differences, not in the container, status) and search.
 *
 * Display only: rows are hidden or shown, never changed (except the Full Payment label, moved out of the hidden
 * Order column).
 */
(function () {
	'use strict';

	var STORE_PRICES = 'matrixContainerPricesFilter';
	var STORE_ORDERS = 'matrixContainerOrdersFilter';

	function money(value, signed) {
		var v = Math.round(parseFloat(value) * 100) / 100;
		if (isNaN(v)) {
			return '';
		}
		var text = '$' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		if (v < 0) {
			return '\u2212' + text;
		}
		return (signed && v > 0 ? '+' : '') + text;
	}

	function number(value, decimals) {
		var v = parseFloat(value);
		if (isNaN(v)) {
			return '';
		}
		return v.toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
	}

	function el(tag, className, html) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (html !== undefined) {
			node.innerHTML = html;
		}
		return node;
	}

	function escapeHtml(text) {
		return String(text).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function store(key, value) {
		try {
			if (value === undefined) {
				return window.localStorage.getItem(key);
			}
			window.localStorage.setItem(key, value);
		} catch (e) {
			// private mode / storage disabled: the filter is just not remembered
		}
		return null;
	}

	/* Pill buttons + search + optional buttons, in the style of the report pages (.mx-gp-*). */
	function buildToolbar(options) {
		var bar = el('div', 'mx-gp matrix-table-toolbar');
		var pills = el('div', 'mx-gp-presets');
		pills.setAttribute('role', 'group');
		pills.setAttribute('aria-label', options.label);
		var buttons = {};

		options.filters.forEach(function (filter) {
			var b = el('button', 'mx-gp-preset');
			b.type = 'button';
			b.setAttribute('data-filter', filter.key);
			b.setAttribute('aria-pressed', 'false');
			b.innerHTML = escapeHtml(filter.label) + (filter.count !== undefined ? ' <span class="matrix-pill-count">' + filter.count + '</span>' : '');
			if (filter.count === 0 && filter.key !== 'all') {
				b.disabled = true;
			}
			pills.appendChild(b);
			buttons[filter.key] = b;
		});
		bar.appendChild(pills);

		var right = el('div', 'matrix-toolbar-right');
		var search = el('input', 'matrix-table-search');
		search.type = 'search';
		search.placeholder = options.searchPlaceholder;
		search.setAttribute('aria-label', options.searchPlaceholder);
		right.appendChild(search);

		(options.extra || []).forEach(function (node) {
			right.appendChild(node);
		});

		var count = el('span', 'matrix-table-count');
		count.setAttribute('aria-live', 'polite');
		right.appendChild(count);
		bar.appendChild(right);

		return { bar: bar, buttons: buttons, search: search, count: count };
	}

	function setActive(buttons, key) {
		Object.keys(buttons).forEach(function (k) {
			var on = k === key;
			buttons[k].classList.toggle('is-active', on);
			buttons[k].setAttribute('aria-pressed', on ? 'true' : 'false');
		});
	}

	/* ---------- 1. Summary ---------- */

	function fillSummary(prices) {
		var panel = document.getElementById('matrix-container-summary');
		if (!panel) {
			return;
		}
		function kpi(name, html) {
			var node = panel.querySelector('[data-kpi="' + name + '"]');
			if (node) {
				node.innerHTML = html;
			}
		}

		var orders = document.querySelector('#container-orders-table tfoot tr[data-orders]');
		if (orders) {
			var d = orders.dataset;
			var extra = parseInt(d.extra, 10) || 0;
			var unresolved = parseInt(d.unresolved, 10) || 0;
			var notes = [];
			if (extra) {
				notes.push('+' + extra + ' not in container');
			}
			if (unresolved) {
				notes.push(unresolved + ' CSV row not found on the site');
			}
			kpi('orders', escapeHtml(d.orders) + (notes.length ? ' <small>' + notes.join(' &middot; ') + '</small>' : ''));
			kpi('repairs', escapeHtml(d.repairs));
			kpi('sqm', number(d.sqm, 2) + ' <small>/ ' + (d.csvSqm !== '' ? number(d.csvSqm, 2) : 'no CSV') + '</small>');
			kpi('totals', money(d.usd) + (d.gbp !== undefined ? ' <small>/ \u00a3' + number(d.gbp, 2) + '</small>' : ''));
		}

		var pricesRow = document.querySelector('#container-prices-table tfoot tr[data-total]');
		if (pricesRow) {
			var p = pricesRow.dataset;
			var missingUsd = parseInt(p.missingUsd, 10) || 0;
			kpi('payment', money(p.total) + (missingUsd ? ' <small>' + missingUsd + ' without USD price</small>' : ''));
			if (p.csvTotal === '') {
				kpi('payment-csv', '<span class="matrix-muted">No CSV</span>');
				kpi('payment-diff', '<span class="matrix-muted">-</span>');
				kpi('diff-orders', '<span class="matrix-muted">-</span>');
			} else {
				var diff = Math.round((parseFloat(p.total) - parseFloat(p.csvTotal)) * 100) / 100;
				var cls = diff > 0 ? 'positive' : (diff < 0 ? 'negative' : 'neutral');
				kpi('payment-csv', money(p.csvTotal));
				kpi('payment-diff', '<span class="matrix-diff-pill ' + cls + '">' + money(diff, true) + '</span>');
				kpi('diff-orders', prices.withDiff + ' <small>of ' + prices.total + ' &middot; ' + prices.major + ' over $1</small>');
			}
		}
	}

	/* ---------- 2. Container Orders Prices ---------- */

	function initPrices() {
		var table = document.getElementById('container-prices-table');
		if (!table || !table.tBodies.length) {
			return { withDiff: 0, major: 0, total: 0 };
		}
		var tbody = table.tBodies[0];
		var columns = table.tHead ? table.tHead.rows[0].cells.length : 17;
		var footer = table.querySelector('tfoot tr[data-total]');
		var hasCsv = footer ? footer.dataset.csvTotal !== '' : false;

		// groups: consecutive rows from one matrix-group-start to the next
		var groups = [];
		Array.prototype.forEach.call(tbody.rows, function (row) {
			if (row.classList.contains('matrix-group-start') || !groups.length) {
				groups.push({ rows: [] });
			}
			groups[groups.length - 1].rows.push(row);
		});
		if (!groups.length) {
			return { withDiff: 0, major: 0, total: 0 };
		}

		groups.forEach(function (g) {
			var first = g.rows[0];
			g.hasDiff = false;
			g.hasMajor = false;
			g.noCsv = false;
			g.extra = first.classList.contains('matrix-row-extra');
			g.totalRow = null;

			g.rows.forEach(function (row) {
				Array.prototype.forEach.call(row.querySelectorAll('td.csv-diff, td.csv-diff-sum'), function (td) {
					if (td.textContent.trim() === '') {
						return;
					}
					if (td.classList.contains('diff-nocsv')) {
						// the order itself is missing from the invoice (an item missing from it can be in another container)
						if (td.classList.contains('csv-diff-sum')) {
							g.noCsv = true;
						}
						return;
					}
					if (td.classList.contains('diff-minor') || td.classList.contains('diff-major')) {
						g.hasDiff = true;
					}
					if (td.classList.contains('diff-major')) {
						g.hasMajor = true;
					}
				});
				if (row.cells.length >= 17 && row.cells[14].textContent.trim() !== '') {
					g.totalRow = row;
				}
			});
			// counts written by the view on the order's first row (data-count-site / data-count-invoice)
			var countParts = [];
			var countSite = first.getAttribute('data-count-site');
			var countInvoice = first.getAttribute('data-count-invoice');
			if (countSite) {
				countParts.push(countSite + (countSite === '1' ? ' item' : ' items') + ' on site');
			}
			if (countInvoice) {
				countParts.push(countInvoice + ' on invoice');
			}
			g.text = first.cells[0] ? first.cells[0].textContent.replace(/\s+/g, ' ').trim().toLowerCase() : '';

			// header row
			var head = el('tr', 'matrix-group-head ' + (first.classList.contains('matrix-group-even') ? 'matrix-group-even' : 'matrix-group-odd') + (g.extra ? ' matrix-row-extra' : ''));
			var cell = el('td');
			// the Order column is hidden once grouped
			cell.colSpan = columns - 1;
			var inner = el('div', 'matrix-group-inner');
			var title = el('span', 'matrix-group-title');
			title.innerHTML = '<span class="matrix-group-label">' + (first.cells[0] ? first.cells[0].innerHTML : '') + '</span>' +
				(countParts.length ? '<span class="matrix-group-meta" title="On site: the order items shown here (an Individual Bay counts once, battens included, POS items not). On invoice: the order\'s numbered invoice lines (one per NO; each section of an Individual Bay can have its own NO) and battens; accessories are not counted.">' + countParts.join(' &middot; ') + '</span>' : '');
			inner.appendChild(title);

			var totals = el('span', 'matrix-group-totals');
			if (g.totalRow) {
				var c = g.totalRow.cells;
				var diffCell = c[16];
				var pill = 'neutral';
				if (diffCell.classList.contains('diff-nocsv')) {
					pill = 'nocsv';
				} else if (diffCell.classList.contains('positive')) {
					pill = 'positive';
				} else if (diffCell.classList.contains('negative')) {
					pill = 'negative';
				}
				totals.innerHTML = '<span><em>Total</em> ' + c[14].innerHTML + '</span>' +
					'<span><em>CSV</em> ' + c[15].innerHTML + '</span>' +
					'<span class="matrix-diff-pill ' + pill + '">' + diffCell.innerHTML + '</span>';
			} else {
				totals.innerHTML = '<span class="matrix-muted">Total not shown</span>';
			}
			if (g.noCsv && hasCsv) {
				totals.insertAdjacentHTML('afterbegin', '<span class="matrix-flag">Not in the invoice</span>');
			}
			inner.appendChild(totals);
			cell.appendChild(inner);
			head.appendChild(cell);
			tbody.insertBefore(head, first);
			g.head = head;
		});

		table.classList.add('matrix-grouped');

		// Full Payment label: from the hidden Order cell into the empty No. cell, running over the empty Material
		// cell (cells are kept, so the nth-child column styles still match)
		if (footer && footer.cells.length >= 3 && footer.cells[1].textContent.trim() === '' && footer.cells[2].textContent.trim() === '') {
			var label = el('span', 'matrix-cell-note matrix-total-label');
			label.textContent = footer.cells[0].textContent;
			footer.cells[1].appendChild(label);
			footer.cells[1].classList.add('matrix-total-label-cell');
		}

		var counts = {
			all: groups.length,
			diff: groups.filter(function (g) { return g.hasDiff; }).length,
			major: groups.filter(function (g) { return g.hasMajor; }).length,
			nocsv: groups.filter(function (g) { return g.noCsv; }).length,
			extra: groups.filter(function (g) { return g.extra; }).length
		};
		var filters = [{ key: 'all', label: 'All orders', count: counts.all }];
		if (hasCsv) {
			filters.push(
				{ key: 'diff', label: 'With differences', count: counts.diff },
				{ key: 'major', label: 'Over $1', count: counts.major },
				{ key: 'nocsv', label: 'Not in the invoice', count: counts.nocsv }
			);
		}
		if (counts.extra) {
			filters.push({ key: 'extra', label: 'Not in container', count: counts.extra });
		}

		// all orders open by default; only the toolbar collapses or expands them, all together
		var expanded = true;
		var expandAll = el('button', 'mx-gp-ghost', '<span class="dashicons dashicons-editor-expand" aria-hidden="true"></span>Expand all');
		expandAll.type = 'button';
		var collapseAll = el('button', 'mx-gp-ghost', '<span class="dashicons dashicons-editor-contract" aria-hidden="true"></span>Collapse all');
		collapseAll.type = 'button';

		var toolbar = buildToolbar({
			label: 'Show orders',
			filters: filters,
			searchPlaceholder: 'Search order or ref',
			extra: [expandAll, collapseAll]
		});
		var wrap = table.closest('.matrix-ctable-wrap');
		wrap.parentNode.insertBefore(toolbar.bar, wrap);

		// the order headers span the whole table; their content stays within the visible width
		// (0 while the box is closed or hidden: keep the last width, the CSS falls back to 100%)
		function setWidth() {
			if (wrap.clientWidth > 0) {
				wrap.style.setProperty('--matrix-wrap-width', wrap.clientWidth + 'px');
			}
		}
		setWidth();
		if (window.ResizeObserver) {
			new ResizeObserver(setWidth).observe(wrap);
		} else {
			window.addEventListener('resize', setWidth);
		}
		if (window.jQuery) {
			window.jQuery(document).on('postbox-toggled', setWidth);
		}

		var current = store(STORE_PRICES);
		if (!toolbar.buttons[current] || toolbar.buttons[current].disabled) {
			current = 'all';
		}

		function matches(g) {
			if (current === 'diff' && !g.hasDiff) { return false; }
			if (current === 'major' && !g.hasMajor) { return false; }
			if (current === 'nocsv' && !g.noCsv) { return false; }
			if (current === 'extra' && !g.extra) { return false; }
			var q = toolbar.search.value.trim().toLowerCase();
			return q === '' || g.text.indexOf(q) !== -1;
		}

		function render() {
			var shown = 0;
			groups.forEach(function (g) {
				var visible = matches(g);
				if (visible) {
					shown++;
				}
				g.head.hidden = !visible;
				g.rows.forEach(function (row) {
					row.hidden = !visible || !expanded;
				});
			});
			setActive(toolbar.buttons, current);
			expandAll.setAttribute('aria-pressed', expanded ? 'true' : 'false');
			collapseAll.setAttribute('aria-pressed', expanded ? 'false' : 'true');
			expandAll.classList.toggle('is-active', expanded);
			collapseAll.classList.toggle('is-active', !expanded);
			toolbar.count.textContent = shown === groups.length ? groups.length + ' orders' : shown + ' of ' + groups.length + ' orders';
		}

		Object.keys(toolbar.buttons).forEach(function (key) {
			toolbar.buttons[key].addEventListener('click', function () {
				current = key;
				store(STORE_PRICES, key);
				render();
			});
		});
		toolbar.search.addEventListener('input', render);
		expandAll.addEventListener('click', function () {
			expanded = true;
			render();
		});
		collapseAll.addEventListener('click', function () {
			expanded = false;
			render();
		});

		render();
		return { withDiff: counts.diff, major: counts.major, total: counts.all };
	}

	/* ---------- 3. Container Orders ---------- */

	function initOrders() {
		var table = document.getElementById('container-orders-table');
		if (!table || !table.tBodies.length) {
			return;
		}
		var rows = Array.prototype.slice.call(table.tBodies[0].rows);
		if (!rows.length) {
			return;
		}

		var info = rows.map(function (row) {
			var diff = row.querySelector('td.csv-diff-sum');
			return {
				row: row,
				diff: !!(diff && diff.textContent.trim() !== '' && (diff.classList.contains('diff-minor') || diff.classList.contains('diff-major'))),
				extra: row.classList.contains('matrix-row-extra'),
				status: row.getAttribute('data-status') || '',
				text: (row.cells[0].textContent + ' ' + (row.cells[1] ? row.cells[1].textContent : '')).replace(/\s+/g, ' ').trim().toLowerCase()
			};
		});

		var filters = [
			{ key: 'all', label: 'All', count: info.length },
			{ key: 'diff', label: 'SQM differences', count: info.filter(function (i) { return i.diff; }).length }
		];
		var extraCount = info.filter(function (i) { return i.extra; }).length;
		if (extraCount) {
			filters.push({ key: 'extra', label: 'Not in container', count: extraCount });
		}

		// status filter: the statuses present, with the badge text
		var statusSelect = el('select', 'matrix-table-select');
		statusSelect.setAttribute('aria-label', 'Order status');
		statusSelect.innerHTML = '<option value="">All statuses</option>';
		var seen = {};
		info.forEach(function (i) {
			if (i.status && !seen[i.status]) {
				var badge = i.row.querySelector('.matrix-status');
				seen[i.status] = badge ? badge.textContent.trim() : i.status;
			}
		});
		Object.keys(seen).forEach(function (status) {
			var option = el('option');
			option.value = status;
			option.textContent = seen[status];
			statusSelect.appendChild(option);
		});

		var toolbar = buildToolbar({
			label: 'Show orders',
			filters: filters,
			searchPlaceholder: 'Search order or ref',
			extra: Object.keys(seen).length > 1 ? [statusSelect] : []
		});
		var wrap = table.closest('.matrix-ctable-wrap');
		wrap.parentNode.insertBefore(toolbar.bar, wrap);

		var current = store(STORE_ORDERS);
		if (!toolbar.buttons[current] || toolbar.buttons[current].disabled) {
			current = 'all';
		}

		function render() {
			var q = toolbar.search.value.trim().toLowerCase();
			var status = statusSelect.value;
			var shown = 0;
			info.forEach(function (i) {
				var visible = (current !== 'diff' || i.diff) && (current !== 'extra' || i.extra) &&
					(status === '' || i.status === status) && (q === '' || i.text.indexOf(q) !== -1);
				i.row.hidden = !visible;
				if (visible) {
					shown++;
				}
			});
			setActive(toolbar.buttons, current);
			toolbar.count.textContent = shown === info.length ? info.length + ' rows' : shown + ' of ' + info.length + ' rows';
		}

		Object.keys(toolbar.buttons).forEach(function (key) {
			toolbar.buttons[key].addEventListener('click', function () {
				current = key;
				store(STORE_ORDERS, key);
				render();
			});
		});
		toolbar.search.addEventListener('input', render);
		statusSelect.addEventListener('change', render);
		render();
	}

	function init() {
		var prices = { withDiff: 0, major: 0, total: 0 };
		try {
			prices = initPrices();
		} catch (e) {
			window.console && console.error('Container Orders Prices grouping', e);
		}
		try {
			initOrders();
		} catch (e) {
			window.console && console.error('Container Orders filters', e);
		}
		fillSummary(prices);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
