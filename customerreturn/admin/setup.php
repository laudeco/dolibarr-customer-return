<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    admin/setup.php
 * \ingroup customerreturn
 * \brief   Setup of the CustomerReturn module.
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
require_once DOL_DOCUMENT_ROOT.'/product/class/html.formproduct.class.php';
require_once __DIR__.'/../lib/customerreturn.lib.php';

$langs->loadLangs(array('admin', 'stocks', 'customerreturn@customerreturn'));

if (empty($user->admin)) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');

if ($action === 'save' && GETPOST('token', 'alpha') === currentToken()) {
	dolibarr_set_const($db, 'CUSTOMERRETURN_SHOW_MO_ON_CARD', GETPOST('CUSTOMERRETURN_SHOW_MO_ON_CARD', 'int') ? '1' : '0', 'chaine', 0, '', $conf->entity);
	$wh = (int) GETPOST('CUSTOMERRETURN_WAREHOUSE', 'int');
	dolibarr_set_const($db, 'CUSTOMERRETURN_WAREHOUSE', $wh > 0 ? (string) $wh : '', 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

/*
 * View
 */
$form = new Form($db);
$formproduct = new FormProduct($db);

llxHeader('', $langs->trans('CustomerReturnSetup'));

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('CustomerReturnSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(customerreturnAdminPrepareHead(), 'settings', $langs->trans('CustomerReturn'), -1, 'generic');

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="save">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';

print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('CustomerReturnSetupShowMo'), $langs->trans('CustomerReturnSetupShowMoHelp')).'</td><td>';
print $form->selectyesno('CUSTOMERRETURN_SHOW_MO_ON_CARD', getDolGlobalString('CUSTOMERRETURN_SHOW_MO_ON_CARD'), 1);
print '</td></tr>';

print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('CustomerReturnSetupWarehouse'), $langs->trans('CustomerReturnSetupWarehouseHelp')).'</td><td>';
print $formproduct->selectWarehouses(getDolGlobalInt('CUSTOMERRETURN_WAREHOUSE') ?: '', 'CUSTOMERRETURN_WAREHOUSE', '', 1);
print '</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans('CustomerReturnSetupStandalone').'</td><td>';
print yn(getDolGlobalString('INVOICE_CREDIT_NOTE_STANDALONE') ? 1 : 0).' <span class="opacitymedium small">(INVOICE_CREDIT_NOTE_STANDALONE)</span>';
print '</td></tr>';

print '</table>';
print '<div class="center"><input type="submit" class="button button-save" value="'.dol_escape_htmltag($langs->trans('Save')).'"></div>';
print '</form>';

print dol_get_fiche_end();
llxFooter();
$db->close();
