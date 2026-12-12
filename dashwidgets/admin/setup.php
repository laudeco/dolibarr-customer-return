<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    admin/setup.php
 * \brief   Administration of the module: list of the dashboard widgets.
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

$widget = new DashWidget($db);

if ($id > 0 && in_array($action, array('activate', 'disable', 'confirm_delete'), true)) {
	if ($widget->fetch($id) > 0) {
		if ($action === 'activate' || $action === 'disable') {
			if (GETPOST('token', 'alpha') === currentToken()) {
				$widget->setActive($action === 'activate' ? 1 : 0);
			}
		} elseif (GETPOST('confirm', 'alpha') === 'yes') {
			if ($widget->delete($user) > 0) {
				setEventMessages($langs->trans('DashWidgetDeleted'), null, 'mesgs');
			} else {
				setEventMessages($widget->error, null, 'errors');
			}
		}
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */
$form = new Form($db);
$registry = DashWidgetRegistry::getInstance($db);

llxHeader('', $langs->trans('DashWidgetsSetup'), '', '', 0, 0, array(), array('/dashwidgets/css/dashwidgets.css'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('DashWidgetsSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(dashwidgetsAdminPrepareHead(), 'widgets', $langs->trans('DashWidgets'), -1, 'generic');

if ($action === 'delete' && $id > 0) {
	print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$id, $langs->trans('DashWidgetDelete'), $langs->trans('DashWidgetConfirmDelete'), 'confirm_delete', '', 0, 1);
}

print '<div class="info">'.$langs->trans('DashWidgetsHelpDashboard').'</div><br>';

print '<div class="tabsAction"><a class="butAction" href="'.dol_buildpath('/dashwidgets/admin/widget_card.php', 1).'?action=create">'.$langs->trans('DashWidgetNew').'</a></div>';

$types = DashWidget::getTypes();
$widgets = DashWidget::fetchAll($db);

print '<div class="div-table-responsive">';
print '<table class="tagtable liste centpercent">';
print '<tr class="liste_titre">';
print '<th>'.$langs->trans('Title').'</th><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('DashWidgetDataMode').'</th>';
print '<th class="center">'.$langs->trans('Active').'</th><th class="right"></th>';
print '</tr>';

if (!$widgets) {
	print '<tr class="oddeven"><td colspan="5" class="opacitymedium center">'.$langs->trans('DashWidgetNone').'</td></tr>';
}
foreach ($widgets as $w) {
	$card = dol_buildpath('/dashwidgets/admin/widget_card.php', 1).'?id='.$w->id;
	print '<tr class="oddeven">';
	print '<td><a href="'.$card.'">'.dol_escape_htmltag($w->label).'</a></td>';
	print '<td>'.$langs->trans($types[$w->type] ?? $w->type).'</td>';
	print '<td>'.$langs->trans($w->data_mode === 'sql' ? 'DashWidgetModeSql' : 'DashWidgetModeVisual').'</td>';
	print '<td class="center"><a href="'.$_SERVER['PHP_SELF'].'?action='.($w->active ? 'disable' : 'activate').'&id='.$w->id.'&token='.newToken().'">';
	print img_picto($langs->trans($w->active ? 'Enabled' : 'Disabled'), $w->active ? 'switch_on' : 'switch_off');
	print '</a></td>';
	print '<td class="right nowraponall"><a class="editfielda paddingright" href="'.$card.'">'.img_edit().'</a>';
	print '<a href="'.$_SERVER['PHP_SELF'].'?action=delete&id='.$w->id.'&token='.newToken().'">'.img_delete().'</a></td>';
	print '</tr>';
}
print '</table></div>';

// Data types available in the visual mode
print '<br>'.load_fiche_titre($langs->trans('DashWidgetAvailableDataTypes'), '', '');
print '<div class="div-table-responsive"><table class="tagtable liste centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Type').'</th><th>'.$langs->trans('DashWidgetTables').'</th><th>'.$langs->trans('DashWidgetSource').'</th></tr>';
foreach ($registry->getTypes(false) as $code => $t) {
	$tabs = array();
	foreach ($t['tables'] as $tb) {
		$tabs[] = $tb['table'];
	}
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($langs->trans($t['label'])).' <span class="opacitymedium">('.$code.')</span></td>';
	print '<td>'.dol_escape_htmltag(implode(', ', $tabs)).'</td>';
	print '<td>'.($t['source'] === 'hook' ? $langs->trans('DashWidgetSourceHook') : 'Dolibarr').'</td></tr>';
}
print '</table></div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
