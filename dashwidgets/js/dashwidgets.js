/* Copyright (C) 2026 DashWidgets - GPL v3 or later
 *
 * Front script of the dashboard widgets: loads each widget asynchronously
 * (ajax/widget_data.php), renders it according to its type, and refreshes it if asked.
 * All values coming from the server are inserted with textContent / Chart.js (never innerHTML).
 */
(function (window, document) {
	'use strict';

	var PALETTE = ['#2a9d8f', '#e76f51', '#457b9d', '#e9c46a', '#8d6a9f', '#6a994e', '#d62828', '#f4a261', '#264653', '#8ab17d'];
	var chartLoading = null;
	var LOCALE = (document.documentElement.lang || 'en').replace('_', '-');

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text !== undefined && text !== null) { e.textContent = text; }
		return e;
	}

	function loadScript(src) {
		return new Promise(function (resolve, reject) {
			var s = document.createElement('script');
			s.src = src;
			s.onload = resolve;
			s.onerror = reject;
			document.head.appendChild(s);
		});
	}

	/** Chart.js is shipped with Dolibarr: use it if already on the page, else load it from the core. */
	function ensureChart(root) {
		if (window.Chart) { return Promise.resolve(window.Chart); }
		if (chartLoading) { return chartLoading; }
		var candidates = [
			'/includes/nnnick/chartjs/dist/chart.min.js',
			'/includes/nnnick/chartjs/dist/Chart.min.js',
			'/includes/nnnick/chartjs/Chart.min.js'
		];
		chartLoading = candidates.reduce(function (p, path) {
			return p.catch(function () {
				return loadScript(root + path).then(function () {
					if (!window.Chart) { throw new Error('no Chart'); }
					return window.Chart;
				});
			});
		}, Promise.reject()).catch(function () { chartLoading = null; return null; });
		return chartLoading;
	}

	/* ---------- formatting ---------- */

	function fmtNum(v, decimals) {
		if (v === null || v === undefined || isNaN(v)) { return '–'; }
		var opts = {};
		if (decimals !== '' && decimals !== undefined && decimals !== null) {
			opts.minimumFractionDigits = opts.maximumFractionDigits = parseInt(decimals, 10);
		} else {
			opts.maximumFractionDigits = (Math.abs(v) < 100 && v % 1 !== 0) ? 2 : 0;
		}
		try { return new Intl.NumberFormat(LOCALE, opts).format(v); } catch (e) { return String(v); }
	}

	var NO_FORMAT_COL = /(^|_)(id|rowid|ref|code|zip|phone|siren|siret|barcode)($|_)/i;
	function fmtCell(value, colName) {
		if (/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/.test(value)) {
			var d = new Date(value.replace(' ', 'T'));
			if (!isNaN(d)) {
				try {
					return value.length > 10 ? d.toLocaleString(LOCALE) : d.toLocaleDateString(LOCALE);
				} catch (e) { return value; }
			}
		}
		if (!NO_FORMAT_COL.test(colName) && /^-?\d+(\.\d+)?$/.test(value) && !/^0\d/.test(value)) {
			return fmtNum(parseFloat(value), '');
		}
		return value;
	}

	function withUnit(text, data) { return data.unit ? text + ' ' + data.unit : text; }

	function message(box, text, cls) {
		clearBox(box);
		box.appendChild(el('div', 'dashwidgets-msg ' + (cls || 'opacitymedium'), text));
	}

	function clearBox(box) {
		if (box._dwChart) { try { box._dwChart.destroy(); } catch (e) { /* ignore */ } box._dwChart = null; }
		box.innerHTML = '';
	}

	function link(text, url, cls) {
		var a = el('a', cls || '', text);
		a.href = url;
		return a;
	}

	function maybeLink(node, url) {
		if (!url) { return node; }
		var a = el('a', 'dashwidgets-wrapperlink');
		a.href = url;
		a.appendChild(node);
		return a;
	}

	/* ---------- lists ---------- */

	function renderList(box, data) {
		clearBox(box);
		if (!data.items.length) { return message(box, box.dataset.empty); }
		var ul = el('ul', 'dashwidgets-list');
		data.items.forEach(function (it) {
			var li = el('li');
			li.appendChild(it.url ? link(it.label, it.url) : document.createTextNode(it.label));
			ul.appendChild(li);
		});
		box.appendChild(ul);
	}

	function renderTopN(box, data) {
		clearBox(box);
		if (!data.items.length) { return message(box, box.dataset.empty); }
		var ol = el('ol', 'dashwidgets-topn');
		data.items.forEach(function (it, i) {
			var li = el('li');
			var head = el('div', 'dashwidgets-topn-head');
			head.appendChild(el('span', 'dashwidgets-topn-rank', String(i + 1)));
			var label = el('span', 'dashwidgets-topn-label');
			label.appendChild(it.url ? link(it.label, it.url) : document.createTextNode(it.label));
			head.appendChild(label);
			head.appendChild(el('span', 'dashwidgets-topn-value', withUnit(fmtNum(it.value, data.decimals), data)));
			li.appendChild(head);
			var bar = el('div', 'dashwidgets-bar');
			var fill = el('div', 'dashwidgets-bar-fill');
			fill.style.width = (data.max > 0 ? Math.max(2, Math.abs(it.value) / data.max * 100) : 0) + '%';
			bar.appendChild(fill);
			li.appendChild(bar);
			ol.appendChild(li);
		});
		box.appendChild(ol);
	}

	/* ---------- tables ---------- */

	function ruleColor(rules, colName, raw) {
		for (var i = 0; i < rules.length; i++) {
			var r = rules[i];
			if (r.col !== colName) { continue; }
			var n = parseFloat(raw), t = parseFloat(r.val), ok = false;
			switch (r.op) {
				case 'gt': ok = !isNaN(n) && n > t; break;
				case 'gte': ok = !isNaN(n) && n >= t; break;
				case 'lt': ok = !isNaN(n) && n < t; break;
				case 'lte': ok = !isNaN(n) && n <= t; break;
				case 'eq': ok = (!isNaN(n) && !isNaN(t)) ? n === t : raw === r.val; break;
				case 'ne': ok = (!isNaN(n) && !isNaN(t)) ? n !== t : raw !== r.val; break;
				case 'contains': ok = raw.toLowerCase().indexOf(r.val.toLowerCase()) !== -1; break;
			}
			if (ok) { return r.color; }
		}
		return '';
	}

	function renderTable(box, data) {
		var state = box._dwState || (box._dwState = { sort: -1, dir: 1, search: '' });
		var keepFocus = box.querySelector('.dashwidgets-search') === document.activeElement;
		clearBox(box);
		if (!data.rows.length) { return message(box, box.dataset.empty); }

		var searchInput = null;
		if (data.searchable) {
			searchInput = el('input', 'dashwidgets-search');
			searchInput.type = 'search';
			searchInput.placeholder = box.dataset.search || 'Search';
			searchInput.value = state.search;
			box.appendChild(searchInput);
		}
		var wrap = el('div', 'dashwidgets-tablewrap div-table-responsive-no-min');
		box.appendChild(wrap);

		function draw() {
			wrap.innerHTML = '';
			var rows = data.rows.slice();
			var q = state.search.toLowerCase();
			if (q) {
				rows = rows.filter(function (r) { return r.some(function (c) { return c.v.toLowerCase().indexOf(q) !== -1; }); });
			}
			if (state.sort >= 0) {
				rows.sort(function (a, b) {
					var x = a[state.sort].v, y = b[state.sort].v;
					var nx = parseFloat(x), ny = parseFloat(y);
					var c = (!isNaN(nx) && !isNaN(ny) && isFinite(x) && isFinite(y)) ? nx - ny : x.localeCompare(y, LOCALE);
					return c * state.dir;
				});
			}
			var table = el('table', 'tagtable liste noborder centpercent');
			var head = el('tr', 'liste_titre');
			data.columns.forEach(function (c, i) {
				var th = el('th', data.sortable ? 'dashwidgets-sortable' : '', c + (state.sort === i ? (state.dir > 0 ? ' ▲' : ' ▼') : ''));
				if (data.sortable) {
					th.addEventListener('click', function () {
						if (state.sort === i) { state.dir = -state.dir; } else { state.sort = i; state.dir = 1; }
						draw();
					});
				}
				head.appendChild(th);
			});
			table.appendChild(head);
			rows.forEach(function (row) {
				var tr = el('tr', 'oddeven');
				row.forEach(function (cell, i) {
					var colName = data.columns[i];
					var text = data.format ? fmtCell(cell.v, colName) : cell.v;
					var td = el('td');
					var color = ruleColor(data.rules || [], colName, cell.v);
					if (color) { td.className = 'dw-c-' + color; }
					if (data.format && /^-?\d+(\.\d+)?$/.test(cell.v) && !NO_FORMAT_COL.test(colName)) { td.className += ' right'; }
					td.appendChild(cell.u ? link(text, cell.u) : document.createTextNode(text));
					tr.appendChild(td);
				});
				table.appendChild(tr);
			});
			if (!rows.length) {
				var empty = el('tr'); var etd = el('td', 'opacitymedium center', box.dataset.empty);
				etd.colSpan = data.columns.length; empty.appendChild(etd); table.appendChild(empty);
			}
			wrap.appendChild(table);
		}
		if (searchInput) {
			searchInput.addEventListener('input', function () { state.search = searchInput.value; draw(); });
			if (keepFocus) { searchInput.focus(); }
		}
		draw();
	}

	function renderPivot(box, data) {
		clearBox(box);
		if (!data.rows.length) { return message(box, box.dataset.empty); }
		var wrap = el('div', 'dashwidgets-tablewrap div-table-responsive-no-min');
		var table = el('table', 'tagtable liste noborder centpercent');
		var head = el('tr', 'liste_titre');
		head.appendChild(el('th', '', data.corner));
		data.columns.forEach(function (c) { head.appendChild(el('th', 'right', c)); });
		head.appendChild(el('th', 'right', 'Σ'));
		table.appendChild(head);
		data.rows.forEach(function (r) {
			var tr = el('tr', 'oddeven');
			tr.appendChild(el('td', '', r.label));
			r.cells.forEach(function (v) { tr.appendChild(el('td', 'right', v === null ? '' : fmtNum(v, data.decimals))); });
			tr.appendChild(el('td', 'right dashwidgets-total', fmtNum(r.total, data.decimals)));
			table.appendChild(tr);
		});
		var foot = el('tr', 'liste_total');
		foot.appendChild(el('td', 'dashwidgets-total', 'Σ'));
		data.totals.forEach(function (v) { foot.appendChild(el('td', 'right dashwidgets-total', fmtNum(v, data.decimals))); });
		foot.appendChild(el('td', 'right dashwidgets-total', fmtNum(data.grand, data.decimals)));
		table.appendChild(foot);
		wrap.appendChild(table);
		box.appendChild(wrap);
	}

	/* ---------- indicators ---------- */

	function renderKpi(box, data) {
		clearBox(box);
		var tile = el('div', 'dashwidgets-kpi dw-s-' + (data.status || 'none'));
		tile.appendChild(el('div', 'dashwidgets-kpi-value', data.value === null ? '–' : withUnit(fmtNum(data.value, data.decimals), data)));
		box.appendChild(maybeLink(tile, data.url));
	}

	function renderKpiTrend(box, data) {
		clearBox(box);
		var tile = el('div', 'dashwidgets-kpi dw-s-' + (data.status || 'none'));
		tile.appendChild(el('div', 'dashwidgets-kpi-value', data.value === null ? '–' : withUnit(fmtNum(data.value, data.decimals), data)));
		var line = el('div', 'dashwidgets-kpi-trend');
		if (data.delta === null) {
			line.textContent = data.previous === null ? '' : '(' + withUnit(fmtNum(data.previous, data.decimals), data) + ')';
		} else {
			var arrow = data.delta > 0 ? '▲' : (data.delta < 0 ? '▼' : '■');
			line.appendChild(el('span', 'dashwidgets-kpi-delta', arrow + ' ' + (data.delta > 0 ? '+' : '') + fmtNum(data.delta, 1) + ' %'));
			line.appendChild(el('span', 'opacitymedium', '  (' + withUnit(fmtNum(data.previous, data.decimals), data) + ')'));
		}
		tile.appendChild(line);
		box.appendChild(maybeLink(tile, data.url));
	}

	function renderGauge(box, data) {
		clearBox(box);
		var wrapper = el('div', 'dashwidgets-gauge dw-s-' + (data.status || 'none'));
		var pct = data.pct;
		wrapper.appendChild(el('div', 'dashwidgets-kpi-value', pct === null ? '–' : fmtNum(pct, 0) + ' %'));
		var bar = el('div', 'dashwidgets-bar dashwidgets-bar-big');
		var fill = el('div', 'dashwidgets-bar-fill');
		fill.style.width = (pct === null ? 0 : Math.max(0, Math.min(100, pct))) + '%';
		bar.appendChild(fill);
		wrapper.appendChild(bar);
		var detail = withUnit(fmtNum(data.value, data.decimals), data);
		if (data.target !== null) { detail += ' / ' + withUnit(fmtNum(data.target, data.decimals), data); }
		wrapper.appendChild(el('div', 'dashwidgets-gauge-detail opacitymedium', detail));
		box.appendChild(maybeLink(wrapper, data.url));
	}

	function renderCounters(box, data) {
		clearBox(box);
		if (!data.items.length) { return message(box, box.dataset.empty); }
		var grid = el('div', 'dashwidgets-counters');
		data.items.forEach(function (it) {
			var tile = el('div', 'dashwidgets-counter dw-s-' + (it.status || 'none'));
			tile.appendChild(el('div', 'dashwidgets-counter-value', it.value === null ? it.raw : fmtNum(it.value, data.decimals)));
			tile.appendChild(el('div', 'dashwidgets-counter-label opacitymedium', it.label));
			grid.appendChild(maybeLink(tile, it.url));
		});
		box.appendChild(grid);
	}

	function renderShortcuts(box, data) {
		clearBox(box);
		if (!data.links.length) { return message(box, box.dataset.empty); }
		var wrap = el('div', 'dashwidgets-shortcuts');
		data.links.forEach(function (l) { wrap.appendChild(link(l.label, l.url, 'butAction dashwidgets-shortcut')); });
		box.appendChild(wrap);
	}

	/* ---------- charts ---------- */

	function renderChartFallback(box, data) {
		var cols = ['']; var rows = [];
		data.datasets.forEach(function (d) { cols.push(d.label); });
		data.labels.forEach(function (l, i) {
			var r = [{ v: l }];
			data.datasets.forEach(function (d) { r.push({ v: String(d.data[i]) }); });
			rows.push(r);
		});
		renderTable(box, { columns: cols, rows: rows, searchable: 0, sortable: 0, format: 0, rules: [] });
	}

	function renderChart(box, data) {
		if (!data.labels.length || !data.datasets.length) { return message(box, box.dataset.empty); }
		ensureChart(box.dataset.root || '').then(function (Chart) {
			clearBox(box);
			if (!Chart) { return renderChartFallback(box, data); }
			var v2 = /^2\./.test(Chart.version || '');
			var holder = el('div', 'dashwidgets-chart');
			var canvas = document.createElement('canvas');
			holder.appendChild(canvas);
			box.appendChild(holder);

			var round = (data.type === 'pie' || data.type === 'doughnut');
			var area = data.type === 'area';
			var line = data.type === 'line' || area;
			var datasets = data.datasets.map(function (d, i) {
				var color = PALETTE[i % PALETTE.length];
				if (round) {
					return { label: d.label, data: d.data, backgroundColor: data.labels.map(function (_, k) { return PALETTE[k % PALETTE.length]; }) };
				}
				return {
					label: d.label,
					data: d.data,
					backgroundColor: line ? color + '33' : color,
					borderColor: color,
					borderWidth: 2,
					tension: 0.25,
					fill: area
				};
			});
			var options = {
				responsive: true,
				maintainAspectRatio: false,
				plugins: { legend: { display: round || datasets.length > 1, position: round ? 'right' : 'top' } }
			};
			var type = round ? data.type : (line ? 'line' : 'bar');
			if (!round) {
				var stacked = data.type === 'stacked';
				var horizontal = data.type === 'hbar';
				if (v2) {
					var axis = { ticks: { beginAtZero: true }, stacked: stacked };
					var cat = { stacked: stacked };
					options.scales = horizontal ? { xAxes: [axis], yAxes: [cat] } : { xAxes: [cat], yAxes: [axis] };
					options.legend = { display: round || datasets.length > 1 };
					if (horizontal) { type = 'horizontalBar'; }
				} else {
					options.scales = { x: { stacked: stacked }, y: { stacked: stacked, beginAtZero: true } };
					if (horizontal) { options.indexAxis = 'y'; }
				}
			} else if (data.type === 'doughnut' && !v2) {
				options.cutout = '60%';
			}
			box._dwChart = new Chart(canvas.getContext('2d'), {
				type: type,
				data: { labels: data.labels, datasets: datasets },
				options: options
			});
			if (data.type === 'doughnut') {
				var total = data.datasets[0].data.reduce(function (a, b) { return a + b; }, 0);
				box.appendChild(el('div', 'dashwidgets-doughnut-total center opacitymedium', 'Σ ' + withUnit(fmtNum(total, data.decimals), data)));
			}
		});
	}

	var RENDERERS = {
		list: renderList, topn: renderTopN, table: renderTable, pivot: renderPivot,
		kpi: renderKpi, kpi_trend: renderKpiTrend, gauge: renderGauge, counters: renderCounters, shortcuts: renderShortcuts,
		bar: renderChart, hbar: renderChart, stacked: renderChart, line: renderChart, area: renderChart, pie: renderChart, doughnut: renderChart
	};

	/* ---------- loading / refresh ---------- */

	function load(box) {
		var url = box.dataset.url + '?id=' + encodeURIComponent(box.dataset.widgetId);
		return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (!data.ok) { return message(box, data.error || box.dataset.error, 'error'); }
				var render = RENDERERS[data.type];
				if (!render) { return message(box, box.dataset.error, 'error'); }
				render(box, data);
				scheduleRefresh(box, data.refresh);
			})
			.catch(function () { message(box, box.dataset.error, 'error'); });
	}

	function scheduleRefresh(box, seconds) {
		if (box._dwTimer || !seconds || seconds < 10) { return; }
		box._dwTimer = window.setInterval(function () {
			if (!document.body.contains(box)) {	// box removed from the page
				window.clearInterval(box._dwTimer);
				return;
			}
			if (document.hidden) { return; }	// do not poll in background tabs
			load(box);
		}, seconds * 1000);
	}

	function init(box) {
		if (box.dataset.dwInit) { return; }
		box.dataset.dwInit = '1';
		load(box);
	}

	window.DashWidgets = {
		initAll: function () {
			var boxes = document.querySelectorAll('.dashwidgets-container');
			for (var i = 0; i < boxes.length; i++) { init(boxes[i]); }
		}
	};
	window.DashWidgets.initAll();
})(window, document);
