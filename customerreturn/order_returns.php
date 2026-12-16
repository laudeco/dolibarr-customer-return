<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    order_returns.php
 * \ingroup customerreturn
 * \brief   Tab "Returns" of a sales order: return inventories, credit notes and delivered / returned / consumed.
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
require_once DOL_DOCUMENT_ROOT.'/product/inventory/class/inventory.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
dol_include_once('/customerreturn/class/customerreturncreditnote.class.php');
dol_include_once('/customerreturn/lib/customerreturn.lib.php');

$langs->loadLangs(array('orders', 'bills', 'stocks', 'products', 'customerreturn@customerreturn'));

$id = (int) GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');

restrictedArea($user, 'commande', $id);

$object = new Commande($db);
if ($id <= 0 || $object->fetch($id) <= 0) {
	recordNotFound();
}
$object->fetch_thirdparty();

$finder = new CustomerReturnMoFinder($db);
$service = new CustomerReturnCreditNote($db);
$canReadInv = customerreturnCanReadInventory($user);
$canWriteInv = customerreturnCanWriteInventory($user);

/*
 * Actions
 */
if ($action === 'newinventory' && $canWriteInv && GETPOST('token', 'alpha') === currentToken()) {
	$inv = new Inventory($db);
	$ref = '';
	if (method_exists($inv, 'getNextNumRef')) {
		$ref = (string) $inv->getNextNumRef();
	}
	if ($ref === '' || $ref === '0') {
		$n = count($finder->getLinkedIds('commande', $object->id, 'inventory')) + 1;
		$ref = 'RET-'.$object->ref.($n > 1 ? '-'.$n : '');
	}
	$inv->ref = $ref;
	$inv->title = $object->ref;
	$inv->fk_warehouse = getDolGlobalInt('CUSTOMERRETURN_WAREHOUSE') ?: null;
	$inv->status = 0;

	$db->begin();
	$res = $inv->create($user);
	if ($res > 0 && $service->linkInventoryToOrder($inv, $object->id) > 0) {
		$db->commit();
		header('Location: '.DOL_URL_ROOT.'/product/inventory/card.php?id='.$inv->id);
		exit;
	}
	$db->rollback();
	setEventMessages($inv->error ?: $service->error, $inv->errors, 'errors');
}

/*
 * View
 */
llxHeader('', $object->ref.' - '.$langs->trans('CustomerReturnTabReturns'));

customerreturnPrintBanner($object, 'customerreturns');

print '<div class="fichecenter"><br>';
print '<div class="opacitymedium marginbottomonly">'.$langs->trans('CustomerReturnOrderHelp').'</div>';

// 1. Return inventories
$inventoryIds = $finder->getLinkedIds('commande', $object->id, 'inventory');
$returned = array();
$totalCredited = 0;

$button = '';
if ($canWriteInv) {
	$button = dolGetButtonTitle($langs->trans('CustomerReturnNewInventory'), '', 'fa fa-plus-circle', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=newinventory&token='.newToken());
}
print load_fiche_titre($langs->trans('CustomerReturnInventories'), $button, 'inventory');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Ref').'</td>';
print '<td>'.$langs->trans('Label').'</td>';
print '<td>'.$langs->trans('Warehouse').'</td>';
print '<td class="right">'.$langs->trans('CustomerReturnQtyReturned').'</td>';
print '<td>'.$langs->trans('CustomerReturnCreditNotes').'</td>';
print '<td class="right">'.$langs->trans('Status').'</td>';
print '</tr>';
if (empty($inventoryIds)) {
	print '<tr class="oddeven"><td colspan="6"><span class="opacitymedium">'.$langs->trans('CustomerReturnNoInventory').'</span></td></tr>';
}
foreach ($inventoryIds as $invid) {
	$inv = new Inventory($db);
	if ($inv->fetch($invid) <= 0) {
		continue;
	}
	$ret = CustomerReturnCreditNote::computeReturned($service->fetchInventoryRows($inv->id));
	$qty = 0;
	if ((int) $inv->status !== Inventory::STATUS_CANCELED) {
		foreach ($ret as $p => $r) {
			$returned[$p] = (isset($returned[$p]) ? $returned[$p] : 0) + $r['qty'];
			$qty += $r['qty'];
		}
	}
	$cns = array();
	foreach ($service->getCreditNoteIds($inv->id) as $cnid) {
		$cn = new Facture($db);
		if ($cn->fetch($cnid) > 0) {
			$cns[] = $cn->getNomUrl(1).' '.$cn->getLibStatut(3).' '.price($cn->total_ttc, 0, $langs, 1, -1, -1, $conf->currency);
			$totalCredited += $cn->total_ttc;
		}
	}
	$wh = '';
	if ($inv->fk_warehouse > 0) {
		$w = new Entrepot($db);
		if ($w->fetch($inv->fk_warehouse) > 0) {
			$wh = $w->getNomUrl(1);
		}
	}
	print '<tr class="oddeven">';
	print '<td class="nowraponall">'.($canReadInv ? $inv->getNomUrl(1) : dol_escape_htmltag($inv->ref));
	print ' <a href="'.dol_buildpath('/customerreturn/inventory_creditnote.php', 1).'?id='.$inv->id.'" title="'.dol_escape_htmltag($langs->trans('CustomerReturnTabCreditNote')).'">'.img_picto('', 'bill').'</a></td>';
	print '<td>'.dol_escape_htmltag((string) $inv->title).'</td>';
	print '<td>'.$wh.'</td>';
	print '<td class="right">'.customerreturnQty($qty).'</td>';
	print '<td>'.(empty($cns) ? '<span class="opacitymedium">-</span>' : implode('<br>', $cns)).'</td>';
	print '<td class="right">'.$inv->getLibStatut(5).'</td>';
	print '</tr>';
}
if ($totalCredited) {
	print '<tr class="liste_total"><td colspan="4">'.$langs->trans('Total').'</td><td>'.price($totalCredited, 0, $langs, 1, -1, -1, $conf->currency).'</td><td></td></tr>';
}
print '</table></div><br>';

// 2. Delivered / returned / consumed
$delivered = $finder->getDeliveredComponents($object->id);
$products = array_unique(array_merge(array_keys($delivered), array_keys($returned)));

print load_fiche_titre($langs->trans('CustomerReturnConsumption'), '', 'product');
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td>'.$langs->trans('Product').'</td>';
print '<td class="right">'.$langs->trans('CustomerReturnDelivered').'</td>';
print '<td class="right">'.$langs->trans('CustomerReturnReturned').'</td>';
print '<td class="right">'.$langs->trans('CustomerReturnConsumedQty').'</td>';
print '<td class="right">'.$langs->trans('CustomerReturnConsumedPercent').'</td>';
print '</tr>';
if (empty($products)) {
	print '<tr class="oddeven"><td colspan="5"><span class="opacitymedium">'.$langs->trans('CustomerReturnNothingDelivered').'</span></td></tr>';
}
foreach ($products as $fk_product) {
	$d = isset($delivered[$fk_product]) ? $delivered[$fk_product] : 0;
	$r = isset($returned[$fk_product]) ? $returned[$fk_product] : 0;
	$c = $d - $r;
	$p = new Product($db);
	$p->fetch($fk_product);
	print '<tr class="oddeven">';
	print '<td>'.$p->getNomUrl(1).' - '.dol_escape_htmltag($p->label).'</td>';
	print '<td class="right">'.customerreturnQty($d).'</td>';
	print '<td class="right">'.customerreturnQty($r).'</td>';
	print '<td class="right'.($c < 0 ? ' error' : '').'">'.customerreturnQty($c).'</td>';
	print '<td class="right">'.($d > 0 ? price($c / $d * 100, 0, '', 1, 0, 0).' %' : '').'</td>';
	print '</tr>';
}
print '</table></div>';

print '</div>';
print dol_get_fiche_end();

llxFooter();
$db->close();
