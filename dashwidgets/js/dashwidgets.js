/* Copyright (C) 2026 DashWidgets - GPL v3 or later
 *
 * Front script of the dashboard widgets: loads each widget asynchronously
 * (ajax/widget_data.php) and renders it according to its type.
 * All values coming from the server are inserted with textContent / Chart.js (never innerHTML).
 */
(function (window, document) {
	'use strict';

	var PALETTE = ['#2a9d8f', '#e76f51', '#457b9d', '#e9c46a', '#8d6a9f', '#6a994e', '#d62828', '#f4a261', '#264653', '#8ab17d'];
	var chartLoading = null;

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

	function message(box, text, cls) {
		box.innerHTML = '';
		box.appendChild(el('div', 'dashwidgets-msg ' + (cls || 'opacitymedium'), text));
	}

	function renderList(box, data) {
		box.innerHTML = '';
		if (!data.items.length) { return message(box, box.dataset.empty); }
		var ul = el('ul', 'dashwidgets-list');
		data.items.forEach(function (it) {
			var li = el('li');
			if (it.url) {
				var a = el('a', '', it.label);
				a.href = it.url;
				li.appendChild(a);
			} else {
				li.textContent = it.label;
			}
			ul.appendChild(li);
		});
		box.appendChild(ul);
	}

	function renderTable(box, data) {
		box.innerHTML = '';
		if (!data.rows.length) { return message(box, box.dataset.empty); }
		var wrap = el('div', 'dashwidgets-tablewrap div-table-responsive-no-min');
		var table = el('table', 'tagtable liste noborder centpercent');
		var thead = el('tr', 'liste_titre');
		data.columns.forEach(function (c) { thead.appendChild(el('th', '', c)); });
		table.appendChild(thead);
		data.rows.forEach(function (row) {
			var tr = el('tr', 'oddeven');
			row.forEach(function (cell) {
				var td = el('td');
				if (cell.u) {
					var a = el('a', '', cell.v);
					a.href = cell.u;
					td.appendChild(a);
				} else {
					td.textContent = cell.v;
				}
				tr.appendChild(td);
			});
			table.appendChild(tr);
		});
		wrap.appendChild(table);
		box.appendChild(wrap);
	}

	/** Fallback when Chart.js is not available: label / value table */
	function renderChartFallback(box, data) {
		var cols = ['']; var rows = [];
		data.datasets.forEach(function (d) { cols.push(d.label); });
		data.labels.forEach(function (l, i) {
			var r = [{ v: l }];
			data.datasets.forEach(function (d) { r.push({ v: String(d.data[i]) }); });
			rows.push(r);
		});
		renderTable(box, { columns: cols, rows: rows });
	}

	function renderChart(box, data) {
		if (!data.labels.length || !data.datasets.length) { return message(box, box.dataset.empty); }
		ensureChart(box.dataset.root || '').then(function (Chart) {
			box.innerHTML = '';
			if (!Chart) { return renderChartFallback(box, data); }
			var holder = el('div', 'dashwidgets-chart');
			var canvas = document.createElement('canvas');
			holder.appendChild(canvas);
			box.appendChild(holder);

			var pie = data.type === 'pie';
			var datasets = data.datasets.map(function (d, i) {
				var color = PALETTE[i % PALETTE.length];
				if (pie) {
					return { label: d.label, data: d.data, backgroundColor: data.labels.map(function (_, k) { return PALETTE[k % PALETTE.length]; }) };
				}
				return {
					label: d.label,
					data: d.data,
					backgroundColor: data.type === 'line' ? color + '33' : color,
					borderColor: color,
					borderWidth: 2,
					tension: 0.25,
					fill: false
				};
			});
			var options = {
				responsive: true,
				maintainAspectRatio: false,
				plugins: { legend: { display: pie || datasets.length > 1, position: pie ? 'right' : 'top' } }
			};
			if (!pie) { options.scales = { y: { beginAtZero: true } }; }
			new Chart(canvas.getContext('2d'), {
				type: pie ? 'pie' : data.type,
				data: { labels: data.labels, datasets: datasets },
				options: options
			});
		});
	}

	var RENDERERS = { list: renderList, table: renderTable, bar: renderChart, line: renderChart, pie: renderChart };

	function init(box) {
		if (box.dataset.dwInit) { return; }
		box.dataset.dwInit = '1';
		var url = box.dataset.url + '?id=' + encodeURIComponent(box.dataset.widgetId);
		fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (!data.ok) { return message(box, data.error || box.dataset.error, 'error'); }
				var render = RENDERERS[data.type];
				if (!render) { return message(box, box.dataset.error, 'error'); }
				render(box, data);
			})
			.catch(function () { message(box, box.dataset.error, 'error'); });
	}

	window.DashWidgets = {
		initAll: function () {
			var boxes = document.querySelectorAll('.dashwidgets-container');
			for (var i = 0; i < boxes.length; i++) { init(boxes[i]); }
		}
	};
	window.DashWidgets.initAll();
})(window, document);
