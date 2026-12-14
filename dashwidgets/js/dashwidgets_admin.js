/* Copyright (C) 2026 DashWidgets - GPL v3 or later
 *
 * Widget configuration form: visual query builder, SQL mode, axes selection, query test.
 * Configuration comes from window.DW_CONFIG (printed by admin/widget_card.php).
 */
(function (window, document) {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var C = window.DW_CONFIG;
		var form = document.getElementById('dw_form');
		if (!C || !form) { return; }

		var $ = function (id) { return document.getElementById(id); };
		var typeSel = $('dw_type');
		var dataSel = $('dw_datatype');
		var colsT = $('dw_cols');
		var filtersT = $('dw_filters');
		var orderSel = $('dw_orderby');
		var xSel = $('dw_x');
		var ySel = $('dw_y');
		var sqlArea = $('dw_sql');
		var result = $('dw_result');
		var initial = C.initial || {};

		function el(tag, attrs, text) {
			var e = document.createElement(tag);
			Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
			if (text !== undefined) { e.textContent = text; }
			return e;
		}
		function option(value, label, selected) {
			var o = el('option', { value: value }, label);
			if (selected) { o.selected = true; }
			return o;
		}
		function currentFields() {
			var t = C.types[dataSel.value];
			return t ? t.fields : [];
		}
		function fieldDef(key) {
			var f = currentFields();
			for (var i = 0; i < f.length; i++) { if (f[i].key === key) { return f[i]; } }
			return null;
		}
		function fieldSelect(name, selected, withCount) {
			var s = el('select', { name: name, 'class': 'dw-field minwidth200' });
			s.appendChild(option('', ''));
			if (withCount) { s.appendChild(option('__count', C.i18n.count, selected === '__count')); }
			currentFields().forEach(function (f) { s.appendChild(option(f.key, f.label, f.key === selected)); });
			return s;
		}
		function simpleSelect(name, map, selected) {
			var s = el('select', { name: name });
			Object.keys(map).forEach(function (k) { s.appendChild(option(k, map[k], k === selected)); });
			return s;
		}
		function removeBtn(tr, after) {
			var a = el('a', { href: '#', title: C.i18n.remove }, '✕');
			a.addEventListener('click', function (ev) { ev.preventDefault(); tr.parentNode.removeChild(tr); if (after) { after(); } });
			return a;
		}
		function td(child) { var t = el('td'); if (child) { t.appendChild(child); } return t; }

		/* Columns -------------------------------------------------- */
		function addColumn(v) {
			v = v || {};
			var tr = el('tr');
			var fsel = fieldSelect('vcol_field[]', v.field, true);
			var alias = el('input', { type: 'text', name: 'vcol_alias[]', placeholder: C.i18n.alias, 'class': 'maxwidth150', value: v.alias || '' });
			var func = simpleSelect('vcol_func[]', C.i18n.funcs, v.func || '');
			var tr2 = simpleSelect('vcol_transform[]', C.i18n.transforms, v.transform || '');
			var link = simpleSelect('vcol_link[]', { '0': '—', '1': 'URL' }, v.link ? '1' : '0');
			[fsel, alias, func, tr2, link].forEach(function (c) { tr.appendChild(td(c)); });
			tr.appendChild(td(removeBtn(tr, refreshOrder)));
			fsel.addEventListener('change', function () { updateRow(); refreshOrder(); });
			[alias, func, tr2].forEach(function (c) { c.addEventListener('change', refreshOrder); });

			// Show only the options relevant to the chosen field
			function updateRow() {
				var d = fieldDef(fsel.value);
				tr2.style.display = (d && d.type === 'date') ? '' : 'none';
				link.style.display = (d && d.link) ? '' : 'none';
				if (!d || !d.link) { link.value = '0'; }
				if (!d || d.type !== 'date') { tr2.value = ''; }
			}
			updateRow();
			colsT.appendChild(tr);
		}

		function columnRows() { return colsT.querySelectorAll('tr'); }
		function refreshOrder() {
			var keep = orderSel.value !== '' ? orderSel.value : String(initial.orderby === undefined ? '' : initial.orderby);
			orderSel.innerHTML = '';
			orderSel.appendChild(option('', '—'));
			var n = 0;
			Array.prototype.forEach.call(columnRows(), function (tr, i) {
				var field = tr.querySelector('[name="vcol_field[]"]').value;
				if (field === '') { return; }
				var alias = tr.querySelector('[name="vcol_alias[]"]').value;
				var d = fieldDef(field);
				var label = alias || (field === '__count' ? C.i18n.count : (d ? d.label : field));
				orderSel.appendChild(option(String(n), (n + 1) + '. ' + label, String(n) === keep));
				n++;
			});
		}

		/* Filters -------------------------------------------------- */
		function addFilter(v) {
			v = v || {};
			var tr = el('tr');
			var fsel = fieldSelect('vf_field[]', v.field, false);
			var op = simpleSelect('vf_op[]', C.i18n.ops, v.op || 'eq');
			var val = el('input', { type: 'text', name: 'vf_value[]', 'class': 'minwidth150', value: v.value || '' });
			[fsel, op, val].forEach(function (c) { tr.appendChild(td(c)); });
			tr.appendChild(td(removeBtn(tr)));
			function updateRow() {
				var noValue = ['null', 'notnull', 'thismonth', 'thisyear'].indexOf(op.value) !== -1;
				val.style.display = noValue ? 'none' : '';
				var d = fieldDef(fsel.value);
				val.placeholder = (d && d.type === 'date' && ['lastdays', 'nextdays'].indexOf(op.value) === -1) ? 'YYYY-MM-DD' : (['in', 'notin'].indexOf(op.value) !== -1 ? 'a,b,c' : '');
			}
			op.addEventListener('change', updateRow);
			fsel.addEventListener('change', updateRow);
			updateRow();
			filtersT.appendChild(tr);
		}

		function resetBuilder(cfg) {
			colsT.innerHTML = '';
			filtersT.innerHTML = '';
			((cfg && cfg.columns) || []).forEach(addColumn);
			if (!colsT.querySelector('tr')) { addColumn(); }
			((cfg && cfg.filters) || []).forEach(addFilter);
			refreshOrder();
		}

		/* Colour rules (tables) ------------------------------------ */
		var rulesT = $('dw_rules');
		var shortcutsT = $('dw_shortcuts');
		function addRule(v) {
			v = v || {};
			var tr = el('tr');
			tr.appendChild(td(el('input', { type: 'text', name: 'rule_col[]', placeholder: C.i18n.column, 'class': 'maxwidth150', value: v.col || '' })));
			tr.appendChild(td(simpleSelect('rule_op[]', C.i18n.ruleOps, v.op || 'gt')));
			tr.appendChild(td(el('input', { type: 'text', name: 'rule_val[]', placeholder: C.i18n.valuePlaceholder, 'class': 'maxwidth100', value: v.val || '' })));
			tr.appendChild(td(simpleSelect('rule_color[]', C.i18n.colors, v.color || 'green')));
			tr.appendChild(td(removeBtn(tr)));
			rulesT.appendChild(tr);
		}
		function addShortcut(v) {
			v = v || {};
			var tr = el('tr');
			tr.appendChild(td(el('input', { type: 'text', name: 'sc_label[]', placeholder: C.i18n.scLabel, 'class': 'minwidth150', value: v.label || '' })));
			tr.appendChild(td(el('input', { type: 'text', name: 'sc_url[]', placeholder: C.i18n.scUrl, 'class': 'minwidth300', value: v.url || '' })));
			tr.appendChild(td(removeBtn(tr)));
			shortcutsT.appendChild(tr);
		}
		((C.options && C.options.rules) || []).forEach(addRule);
		((C.options && C.options.links) || []).forEach(addShortcut);
		if (!shortcutsT.querySelector('tr')) { addShortcut(); }
		$('dw_add_rule').addEventListener('click', function (e) { e.preventDefault(); addRule(); });
		$('dw_add_shortcut').addEventListener('click', function (e) { e.preventDefault(); addShortcut(); });

		/* Form behaviour ------------------------------------------ */
		var CHARTS = ['bar', 'hbar', 'stacked', 'line', 'area', 'pie', 'doughnut'];
		var OPT_VISIBLE = {
			'dw-opt-num': ['kpi', 'kpi_trend', 'gauge', 'counters', 'topn', 'pivot', 'doughnut'],
			'dw-opt-thr': ['kpi', 'kpi_trend', 'gauge', 'counters'],
			'dw-opt-gauge': ['gauge'],
			'dw-opt-table': ['table'],
			'dw-opt-shortcuts': ['shortcuts']
		};
		function show(node, on) { if (node) { node.style.display = on ? '' : 'none'; } }
		function mode() {
			var r = form.querySelector('input[name="data_mode"]:checked');
			return r ? r.value : 'visual';
		}
		function toggle() {
			var t = typeSel.value;
			var chart = CHARTS.indexOf(t) !== -1;
			var data = t !== 'shortcuts';
			Array.prototype.forEach.call(form.querySelectorAll('.dw-data'), function (n) { show(n, data); });
			show($('dw_visual'), data && mode() === 'visual');
			show($('dw_sqlblock'), data && mode() === 'sql');
			show($('dw_axes'), chart);
			show($('dw_listhelp'), t === 'list');
			show($('dw_tablehelp'), t === 'table');
			show($('dw_test'), data);
			show(result, data);
			Object.keys(OPT_VISIBLE).forEach(function (cls) {
				Array.prototype.forEach.call(form.querySelectorAll('.' + cls), function (n) { show(n, OPT_VISIBLE[cls].indexOf(t) !== -1); });
			});
			var help = $('dw_typehelp');
			help.textContent = (C.typeHelp && C.typeHelp[t]) || '';
			show(help, !!help.textContent);
			ySel.multiple = (t !== 'pie' && t !== 'doughnut');
		}

		function encodeSql(s) { return window.btoa(unescape(encodeURIComponent(s))); }
		function syncSql() { $('dw_sql_b64').value = mode() === 'sql' ? encodeSql(sqlArea.value) : ''; }

		function fillAxes(columns) {
			var plain = columns.filter(function (c) { return !(c.length > 4 && c.slice(-4) === '_url'); });
			var curX = xSel.value || C.x;
			var curY = Array.prototype.filter.call(ySel.options, function (o) { return o.selected; }).map(function (o) { return o.value; });
			if (!curY.length) { curY = C.y || []; }
			xSel.innerHTML = '';
			ySel.innerHTML = '';
			plain.forEach(function (c, i) {
				xSel.appendChild(option(c, c, c === curX || (!curX && i === 0)));
				ySel.appendChild(option(c, c, curY.indexOf(c) !== -1 || (!curY.length && i === 1)));
			});
		}

		function test() {
			syncSql();
			result.innerHTML = '';
			var fd = new FormData(form);
			fd.delete('action');
			fetch(C.previewUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (d.columns && d.columns.length) { fillAxes(d.columns); }
					if (d.errors && d.errors.length) {
						var box = el('div', { 'class': 'dw-errors' });
						d.errors.forEach(function (m) { box.appendChild(el('div', {}, m)); });
						result.appendChild(box);
					} else {
						result.appendChild(el('div', { 'class': 'dw-ok' }, C.i18n.testOk));
					}
					if (d.sql && mode() === 'visual') { result.appendChild(el('pre', { 'class': 'dw-generated' }, d.sql)); }
					if (d.columns && d.columns.length) {
						result.appendChild(el('div', { 'class': 'opacitymedium' }, C.i18n.sample));
						var wrap = el('div', { 'class': 'dw-preview div-table-responsive-no-min' });
						var table = el('table', { 'class': 'tagtable liste noborder centpercent' });
						var h = el('tr', { 'class': 'liste_titre' });
						d.columns.forEach(function (c) { h.appendChild(el('th', {}, c)); });
						table.appendChild(h);
						(d.rows || []).forEach(function (row) {
							var tr = el('tr', { 'class': 'oddeven' });
							row.forEach(function (v) { tr.appendChild(el('td', {}, v)); });
							table.appendChild(tr);
						});
						wrap.appendChild(table);
						result.appendChild(wrap);
					}
				})
				.catch(function () { result.appendChild(el('div', { 'class': 'dw-errors' }, 'Error')); });
		}

		/* Wiring --------------------------------------------------- */
		dataSel.addEventListener('change', function () { resetBuilder({ columns: [{}] }); });
		$('dw_add_col').addEventListener('click', function (e) { e.preventDefault(); addColumn(); refreshOrder(); });
		$('dw_add_filter').addEventListener('click', function (e) { e.preventDefault(); addFilter(); });
		$('dw_test').addEventListener('click', function (e) { e.preventDefault(); test(); });
		typeSel.addEventListener('change', toggle);
		Array.prototype.forEach.call(form.querySelectorAll('input[name="data_mode"]'), function (r) { r.addEventListener('change', toggle); });
		form.addEventListener('submit', syncSql);

		resetBuilder(initial);
		toggle();
		if (C.autoPreview) { test(); }
	});
})(window, document);
