<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    admin/widget_card.php
 * \brief   Create / edit a dashboard widget: type, title, activation, data (visual builder or SQL).
 */
$res = 0;
if (!$res && !empty($_SERVER['CONTEXT_DOCUMENT_ROOT'])) {
	$res = @include $_SERVER['CONTEXT_DOCUMENT_ROOT'].'/main.inc.php';
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1)).'/main.inc.php')) {
	$res = @include substr($tmp, 0, ($i + 1)).'/main.inc.php';
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1))).'/main.inc.php')) {
	$res = @include dirname(substr($tmp, 0, ($i + 1))).'/main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/../lib/dashwidgets.lib.php';
require_once __DIR__.'/../class/dashwidget.class.php';

$langs->loadLangs(array('admin', 'dashwidgets@dashwidgets'));

if (empty($user->admin)) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$id = GETPOST('id', 'int');
$backurl = dol_buildpath('/dashwidgets/admin/setup.php', 1);

$widget = new DashWidget($db);
if ($id > 0 && $widget->fetch($id) <= 0) {
	accessforbidden($langs->trans('DashWidgetNotFound'));
}
$errors = array();

if ($action === 'save') {
	// The form posts every field: rebuild the widget from the request
	$widget->setFromRequest();
	if ($widget->save($user) > 0) {
		setEventMessages($langs->trans('DashWidgetSaved'), null, 'mesgs');
		header('Location: '.$backurl);
		exit;
	}
	$errors = $widget->errors;
	$action = $widget->id ? 'edit' : 'create';
}

/*
 * View
 */
$registry = DashWidgetRegistry::getInstance($db);
$cfg = $widget->visual_config;
if (!$cfg) {
	$cfg = array('datatype' => '', 'columns' => array(array('field' => '')), 'filters' => array(), 'orderby' => '', 'orderdir' => 'ASC', 'limit' => 0);
}

// Data for the JS builder (fields of each data type, with their tables)
$jsTypes = array();
foreach ($registry->getTypes(true) as $code => $t) {
	$fields = array();
	foreach ($t['fields'] as $key => $f) {
		$fields[] = array(
			'key' => $key,
			'label' => $langs->trans($t['tables'][$f['table']]['label']).' › '.$langs->trans($f['label']).' ('.$key.')',
			'type' => $f['type'],
			'link' => !empty($f['url']),
		);
	}
	$jsTypes[$code] = array('label' => $langs->trans($t['label']), 'fields' => $fields);
}
$jsConfig = array(
	'types' => $jsTypes,
	'initial' => $cfg,
	'previewUrl' => dol_buildpath('/dashwidgets/ajax/admin_preview.php', 1),
	'autoPreview' => (bool) $widget->id,
	'options' => array(
		'rules' => isset($widget->options['rules']) ? $widget->options['rules'] : array(),
		'links' => isset($widget->options['links']) ? $widget->options['links'] : array(),
	),
	'typeHelp' => array(
		'kpi' => $langs->trans('DashWidgetKpiHelp'),
		'kpi_trend' => $langs->trans('DashWidgetKpiTrendHelp'),
		'gauge' => $langs->trans('DashWidgetGaugeHelp'),
		'counters' => $langs->trans('DashWidgetCountersHelp'),
		'topn' => $langs->trans('DashWidgetTopNHelp'),
		'pivot' => $langs->trans('DashWidgetPivotHelp'),
		'stacked' => $langs->trans('DashWidgetStackedHelp'),
	),
	'x' => $widget->x_column,
	'y' => $widget->getYColumns(),
	'i18n' => array(
		'field' => $langs->trans('DashWidgetField'),
		'alias' => $langs->trans('DashWidgetAlias'),
		'remove' => $langs->trans('Delete'),
		'count' => $langs->trans('DashWidgetCountRows'),
		'none' => $langs->trans('DashWidgetNone2'),
		'column' => $langs->trans('DashWidgetColumn'),
		'ruleOps' => array('gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤', 'eq' => '=', 'ne' => '≠', 'contains' => $langs->trans('DashWidgetOpContains')),
		'colors' => array('green' => $langs->trans('DashWidgetColorGreen'), 'orange' => $langs->trans('DashWidgetColorOrange'), 'red' => $langs->trans('DashWidgetColorRed'), 'blue' => $langs->trans('DashWidgetColorBlue'), 'grey' => $langs->trans('DashWidgetColorGrey')),
		'scLabel' => $langs->trans('DashWidgetShortcutLabel'),
		'scUrl' => $langs->trans('DashWidgetShortcutUrl'),
		'valuePlaceholder' => $langs->trans('DashWidgetValue'),
		'noColumns' => $langs->trans('DashWidgetNoColumnsYet'),
		'testOk' => $langs->trans('DashWidgetTestOk'),
		'sample' => $langs->trans('DashWidgetSample'),
		'funcs' => array(
			'' => $langs->trans('DashWidgetFuncNone'), 'count' => $langs->trans('DashWidgetFuncCount'), 'countdistinct' => $langs->trans('DashWidgetFuncCountDistinct'),
			'sum' => $langs->trans('DashWidgetFuncSum'), 'avg' => $langs->trans('DashWidgetFuncAvg'), 'min' => $langs->trans('DashWidgetFuncMin'), 'max' => $langs->trans('DashWidgetFuncMax'),
		),
		'transforms' => array('' => $langs->trans('DashWidgetFuncNone'), 'year' => $langs->trans('DashWidgetByYear'), 'month' => $langs->trans('DashWidgetByMonth'), 'day' => $langs->trans('DashWidgetByDay')),
		'ops' => array(
			'eq' => '=', 'ne' => '≠', 'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤',
			'like' => $langs->trans('DashWidgetOpContains'), 'notlike' => $langs->trans('DashWidgetOpNotContains'),
			'in' => $langs->trans('DashWidgetOpIn'), 'notin' => $langs->trans('DashWidgetOpNotIn'),
			'null' => $langs->trans('DashWidgetOpNull'), 'notnull' => $langs->trans('DashWidgetOpNotNull'),
			'lastdays' => $langs->trans('DashWidgetOpLastDays'), 'nextdays' => $langs->trans('DashWidgetOpNextDays'),
			'thismonth' => $langs->trans('DashWidgetOpThisMonth'), 'thisyear' => $langs->trans('DashWidgetOpThisYear'),
		),
	),
);

llxHeader('', $langs->trans('DashWidgets'), '', '', 0, 0, array('/dashwidgets/js/dashwidgets_admin.js'), array('/dashwidgets/css/dashwidgets.css'));

print load_fiche_titre($widget->id ? $langs->trans('DashWidgetEdit') : $langs->trans('DashWidgetNew'), '<a href="'.$backurl.'">'.$langs->trans('BackToList').'</a>', 'title_setup');

if ($errors) {
	print '<div class="error">'.implode('<br>', array_map('dol_escape_htmltag', $errors)).'</div>';
}

$e = 'dol_escape_htmltag';
$mode = $widget->data_mode;
$sel = function ($a, $b) {
	return $a == $b ? ' selected' : '';
};

print '<form method="POST" id="dw_form" action="'.$_SERVER['PHP_SELF'].'" class="dw-admin">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<input type="hidden" name="id" value="'.((int) $widget->id).'">';
print '<input type="hidden" name="query_sql_b64" id="dw_sql_b64" value="">';

print dol_get_fiche_head(array(), '', '', -1);
print '<table class="border centpercent tableforfield">';

print '<tr><td class="titlefieldcreate fieldrequired">'.$langs->trans('Title').'</td><td><input type="text" name="label" class="minwidth300" maxlength="255" value="'.$e($widget->label).'" required></td></tr>';

print '<tr><td class="fieldrequired">'.$langs->trans('Type').'</td><td><select name="type" id="dw_type" class="minwidth200">';
foreach (DashWidget::getTypeGroups() as $groupLabel => $codes) {
	print '<optgroup label="'.$e($langs->trans($groupLabel)).'">';
	foreach ($codes as $code => $lab) {
		print '<option value="'.$code.'"'.$sel($widget->type, $code).'>'.$e($langs->trans($lab)).'</option>';
	}
	print '</optgroup>';
}
print '</select></td></tr>';

print '<tr><td>'.$langs->trans('Active').'</td><td><select name="active"><option value="1"'.$sel($widget->active, 1).'>'.$langs->trans('Yes').'</option><option value="0"'.$sel($widget->active, 0).'>'.$langs->trans('No').'</option></select></td></tr>';

print '<tr><td>'.$langs->trans('DashWidgetMaxRows').'</td><td><input type="number" name="max_rows" min="1" max="10000" value="'.((int) $widget->max_rows).'" class="maxwidth100"></td></tr>';

print '<tr><td>'.$langs->trans('DashWidgetOrder').'</td><td><input type="number" name="rank" value="'.((int) $widget->rank).'" class="maxwidth100"></td></tr>';

// Data
print '<tr class="dw-data"><td>'.$langs->trans('DashWidgetDataMode').'</td><td>';
print '<label><input type="radio" name="data_mode" value="visual"'.($mode === 'visual' ? ' checked' : '').'> '.$langs->trans('DashWidgetModeVisual').'</label> &nbsp; ';
print '<label><input type="radio" name="data_mode" value="sql"'.($mode === 'sql' ? ' checked' : '').'> '.$langs->trans('DashWidgetModeSql').'</label>';
print '</td></tr>';
print '</table>';

// Visual builder
print '<div id="dw_visual"><br><div class="titre">'.$langs->trans('DashWidgetVisualBuilder').'</div>';
print '<table class="border centpercent tableforfield"><tr><td class="titlefieldcreate">'.$langs->trans('DashWidgetDataType').'</td><td>';
print '<select name="datatype" id="dw_datatype" class="minwidth300"><option value=""></option>';
foreach ($jsTypes as $code => $t) {
	print '<option value="'.$e($code).'"'.$sel($cfg['datatype'], $code).'>'.$e($t['label']).'</option>';
}
print '</select></td></tr>';
print '<tr><td>'.$langs->trans('DashWidgetColumns').'</td><td><table class="dw-builder" id="dw_cols"></table><a href="#" id="dw_add_col" class="butActionSmall">+ '.$langs->trans('DashWidgetAddColumn').'</a></td></tr>';
print '<tr><td>'.$langs->trans('DashWidgetFilters').'</td><td><table class="dw-builder" id="dw_filters"></table><a href="#" id="dw_add_filter" class="butActionSmall">+ '.$langs->trans('DashWidgetAddFilter').'</a>';
print '<div class="opacitymedium small">'.$langs->trans('DashWidgetFilterHelp').'</div></td></tr>';
print '<tr><td>'.$langs->trans('DashWidgetSortBy').'</td><td><select name="vorderby" id="dw_orderby"></select> ';
print '<select name="vorderdir"><option value="ASC"'.$sel($cfg['orderdir'], 'ASC').'>ASC</option><option value="DESC"'.$sel($cfg['orderdir'], 'DESC').'>DESC</option></select></td></tr>';
print '<tr><td>'.$langs->trans('DashWidgetLimit').'</td><td><input type="number" name="vlimit" min="0" max="10000" value="'.((int) $cfg['limit']).'" class="maxwidth100"> <span class="opacitymedium">'.$langs->trans('DashWidgetLimitHelp').'</span></td></tr>';
print '</table></div>';

// SQL
print '<div id="dw_sqlblock"><br><div class="titre">'.$langs->trans('DashWidgetSqlQuery').'</div>';
print '<textarea id="dw_sql" spellcheck="false">'.$e($widget->data_mode === 'sql' ? $widget->query_sql : '').'</textarea>';
print '<div class="opacitymedium small">'.$langs->trans('DashWidgetSqlHelp').'</div></div>';

// Columns of charts + test
print '<div id="dw_axes"><br><div class="titre">'.$langs->trans('DashWidgetChartAxes').'</div><table class="border centpercent tableforfield">';
print '<tr><td class="titlefieldcreate">'.$langs->trans('DashWidgetXColumn').'</td><td><select name="x_column" id="dw_x" class="minwidth200">';
if ($widget->x_column !== '') {
	print '<option value="'.$e($widget->x_column).'" selected>'.$e($widget->x_column).'</option>';
}
print '</select></td></tr>';
print '<tr><td>'.$langs->trans('DashWidgetYColumn').'</td><td><select name="y_column[]" id="dw_y" class="minwidth200" multiple size="4">';
foreach ($widget->getYColumns() as $y) {
	print '<option value="'.$e($y).'" selected>'.$e($y).'</option>';
}
print '</select> <span class="opacitymedium small">'.$langs->trans('DashWidgetYHelp').'</span></td></tr></table></div>';

// Display options (by widget type)
$opt = function ($k, $d = '') use ($widget) {
	return $widget->getOption($k, $d);
};
$yn = function ($name, $val) use ($langs) {
	return '<select name="'.$name.'"><option value="1"'.($val ? ' selected' : '').'>'.$langs->trans('Yes').'</option><option value="0"'.($val ? '' : ' selected').'>'.$langs->trans('No').'</option></select>';
};
print '<div id="dw_options"><br><div class="titre">'.$langs->trans('DashWidgetDisplayOptions').'</div><table class="border centpercent tableforfield">';
print '<tr><td class="titlefieldcreate">'.$langs->trans('DashWidgetRefresh').'</td><td><input type="number" name="opt_refresh" min="0" max="86400" class="maxwidth100" value="'.((int) $opt('refresh', 0)).'"> <span class="opacitymedium small">'.$langs->trans('DashWidgetRefreshHelp').'</span></td></tr>';
print '<tr class="dw-opt dw-opt-num"><td>'.$langs->trans('DashWidgetUnit').'</td><td><input type="text" name="opt_unit" maxlength="16" class="maxwidth100" value="'.$e($opt('unit')).'"> &nbsp; '.$langs->trans('DashWidgetDecimals').' <input type="number" name="opt_decimals" min="0" max="6" class="maxwidth50" value="'.$e($opt('decimals')).'"></td></tr>';
print '<tr class="dw-opt dw-opt-thr"><td>'.$langs->trans('DashWidgetThresholds').'</td><td>';
print '<select name="opt_thr_dir"><option value="higher"'.($opt('thr_dir', 'higher') === 'higher' ? ' selected' : '').'>'.$langs->trans('DashWidgetHigherBetter').'</option><option value="lower"'.($opt('thr_dir', 'higher') === 'lower' ? ' selected' : '').'>'.$langs->trans('DashWidgetLowerBetter').'</option></select> ';
print $langs->trans('DashWidgetThrWarn').' <input type="text" name="opt_thr_warn" class="maxwidth75" value="'.$e($opt('thr_warn')).'"> ';
print $langs->trans('DashWidgetThrCrit').' <input type="text" name="opt_thr_crit" class="maxwidth75" value="'.$e($opt('thr_crit')).'"> ';
print '<div class="opacitymedium small">'.$langs->trans('DashWidgetThresholdsHelp').'</div></td></tr>';
print '<tr class="dw-opt dw-opt-gauge"><td>'.$langs->trans('DashWidgetTarget').'</td><td><input type="text" name="opt_target" class="maxwidth100" value="'.$e($opt('target')).'"> <span class="opacitymedium small">'.$langs->trans('DashWidgetTargetHelp').'</span></td></tr>';
print '<tr class="dw-opt dw-opt-table"><td>'.$langs->trans('DashWidgetTableOptions').'</td><td>';
print $langs->trans('DashWidgetSearchable').' '.$yn('opt_searchable', (int) $opt('searchable', 1)).' &nbsp; ';
print $langs->trans('DashWidgetSortable').' '.$yn('opt_sortable', (int) $opt('sortable', 1)).' &nbsp; ';
print $langs->trans('DashWidgetAutoFormat').' '.$yn('opt_format', (int) $opt('format', 1)).'</td></tr>';
print '<tr class="dw-opt dw-opt-table"><td>'.$langs->trans('DashWidgetColorRules').'</td><td><table class="dw-builder" id="dw_rules"></table><a href="#" id="dw_add_rule" class="butActionSmall">+ '.$langs->trans('DashWidgetAddRule').'</a></td></tr>';
print '<tr class="dw-opt dw-opt-shortcuts"><td>'.$langs->trans('DashWidgetShortcutsList').'</td><td><table class="dw-builder" id="dw_shortcuts"></table><a href="#" id="dw_add_shortcut" class="butActionSmall">+ '.$langs->trans('DashWidgetAddShortcut').'</a>';
print '<div class="opacitymedium small">'.$langs->trans('DashWidgetShortcutsHelp').'</div></td></tr>';
print '</table></div>';

print '<div id="dw_listhelp" class="opacitymedium small"><br>'.$langs->trans('DashWidgetListHelp').'</div>';
print '<div id="dw_tablehelp" class="opacitymedium small"><br>'.$langs->trans('DashWidgetTableHelp').'</div>';
print '<div id="dw_typehelp" class="opacitymedium small"><br></div>';

print '<br><a href="#" id="dw_test" class="butAction">'.$langs->trans('DashWidgetTest').'</a>';
print '<div id="dw_result"></div>';

print dol_get_fiche_end();

print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'"> &nbsp; <a class="button button-cancel" href="'.$backurl.'">'.$langs->trans('Cancel').'</a></div>';
print '</form>';

print '<script>window.DW_CONFIG = '.json_encode($jsConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR).';</script>';

llxFooter();
$db->close();
