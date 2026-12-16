<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    mo_detail.php
 * \ingroup customerreturn
 * \brief   Tab "Manufacturing" of a sales order or a customer invoice / credit note:
 *          detail of the manufacturing orders (produced lots, consumed components and lots).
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
if (!$res && file_exists('../main.inc.php')) {
	$res = @include '../main.inc.php';
}
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
dol_include_once('/customerreturn/lib/customerreturn.lib.php');

$langs->loadLangs(array('orders', 'bills', 'mrp', 'customerreturn@customerreturn'));

$id = (int) GETPOST('id', 'int');
$element = GETPOST('element', 'aZ09') === 'facture' ? 'facture' : 'commande';

if ($element === 'commande') {
	$object = new Commande($db);
	restrictedArea($user, 'commande', $id);
} else {
	$object = new Facture($db);
	restrictedArea($user, 'facture', $id);
}
if (!isModEnabled('mrp') || !$user->hasRight('mrp', 'read')) {
	accessforbidden();
}
if ($id <= 0 || $object->fetch($id) <= 0) {
	recordNotFound();
}
$object->fetch_thirdparty();

/*
 * View
 */
llxHeader('', $object->ref.' - '.$langs->trans('CustomerReturnTabMo'));

customerreturnPrintBanner($object, 'customerreturnmo');

$finder = new CustomerReturnMoFinder($db);
$mos = $finder->findMos($element, $object->id);

print '<div class="fichecenter"><br>';
print '<div class="opacitymedium marginbottomonly">'.$langs->trans('CustomerReturnMoHelp').'</div>';
print customerreturnRenderMos($db, $mos, false);
print '</div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
