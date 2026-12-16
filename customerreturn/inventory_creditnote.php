<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    inventory_creditnote.php
 * \ingroup customerreturn
 * \brief   Tab "Customer return" of an inventory: link to the sales order and generate the draft credit note.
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

require_once DOL_DOCUMENT_ROOT.'/product/inventory/class/inventory.class.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
dol_include_once('/customerreturn/class/customerreturncreditnote.class.php');
dol_include_once('/customerreturn/lib/customerreturn.lib.php');

$langs->loadLangs(array('stocks', 'orders', 'bills', 'products', 'customerreturn@customerreturn'));

$id = (int) GETPOST('id', 'int');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');

if (!isModEnabled('stock') || !customerreturnCanReadInventory($user)) {
	accessforbidden();
}

$object = new Inventory($db);
if ($id <= 0 || $object->fetch($id) <= 0) {
	recordNotFound();
}

$service = new CustomerReturnCreditNote($db);
$canLink = customerreturnCanWriteInventory($user);
$canCreateCn = $user->hasRight('facture', 'creer');

/*
 * Actions
 */
if ($action === 'setorder' && $canLink) {
	$ref = trim(GETPOST('orderref', 'alphanohtml'));
	$order = new Commande($db);
	if ($ref === '' || $order->fetch(0, $ref) <= 0) {
		setEventMessages($langs->trans('CustomerReturnErrorOrderNotFound', $ref), null, 'errors');
	} elseif ($service->linkInventoryToOrder($object, $order->id) > 0) {
		setEventMessages($langs->trans('CustomerReturnOrderLinked', $order->ref), null, 'mesgs');
	} else {
		setEventMessages($service->error, null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF'].'?id='.$object->id);
	exit;
}

$orderId = $service->findOrderId($object);
$order = null;
if ($orderId > 0) {
	$order = new Commande($db);
	if ($order->fetch($orderId) > 0) {
		$order->fetch_thirdparty();
	} else {
		$order = null;
	}
}

if ($action === 'confirm_create' && $confirm === 'yes' && $canCreateCn && $order) {
	$cnid = $service->create($user, $object, $order);
	if ($cnid > 0) {
		setEventMessages($langs->trans('CustomerReturnCreditNoteCreated'), null, 'mesgs');
		header('Location: '.DOL_URL_ROOT.'/compta/facture/card.php?facid='.$cnid);
		exit;
	}
	setEventMessages($service->error, $service->errors, 'errors');
	$action = '';
}

/*
 * View
 */
$form = new Form($db);
llxHeader('', $object->ref.' - '.$langs->trans('CustomerReturnTabCreditNote'));

if ($action === 'create' && $order) {
	print $form->formconfirm(
		$_SERVER['PHP_SELF'].'?id='.$object->id,
		$langs->trans('CustomerReturnGenerateCreditNote'),
		$langs->trans('CustomerReturnConfirmGenerate', $order->ref),
		'confirm_create',
		'',
		0,
		1
	);
}

customerreturnPrintBanner($object, 'customerreturncn');

print '<div class="fichecenter"><br>';
print '<div class="opacitymedium marginbottomonly">'.$langs->trans('CustomerReturnInventoryHelp').'</div>';

// Sales order
print '<table class="border centpercent tableforfield">';
print '<tr><td class="titlefield">'.$langs->trans('CustomerOrder').'</td><td>';
if ($order) {
	print $order->getNomUrl(1).' &nbsp; '.$order->thirdparty->getNomUrl(1);
	if (!empty($order->fk_project)) {
		require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
		$proj = new Project($db);
		if ($proj->fetch($order->fk_project) > 0) {
			print ' &nbsp; '.$proj->getNomUrl(1);
		}
	} else {
		print ' &nbsp; <span class="opacitymedium">'.$langs->trans('CustomerReturnOrderWithoutProject').'</span>';
	}
} else {
	print '<span class="opacitymedium">'.$langs->trans('CustomerReturnNoOrder').'</span>';
}
if ($canLink) {
	print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'?id='.$object->id.'" class="inline-block marginleftonly">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="setorder">';
	print '<input type="text" name="orderref" class="maxwidth150" placeholder="'.dol_escape_htmltag($langs->trans('Ref')).'" value="'.dol_escape_htmltag($order ? $order->ref : (string) $object->title).'">';
	print ' <input type="submit" class="button smallpaddingimp" value="'.dol_escape_htmltag($langs->trans('CustomerReturnLinkOrder')).'">';
	print '</form>';
}
print '</td></tr>';

// Existing credit notes
$cnIds = $service->getCreditNoteIds($object->id);
print '<tr><td>'.$langs->trans('CustomerReturnCreditNotes').'</td><td>';
if (empty($cnIds)) {
	print '<span class="opacitymedium">'.$langs->trans('None').'</span>';
}
foreach ($cnIds as $cnid) {
	$cn = new Facture($db);
	if ($cn->fetch($cnid) > 0) {
		print $cn->getNomUrl(1).' '.$cn->getLibStatut(5).' '.price($cn->total_ttc, 0, $langs, 1, -1, -1, $conf->currency).'<br>';
	}
}
print '</td></tr>';
print '</table>';

// Preview
if ($order) {
	$lines = $service->preview($object, $order);
	$sourceId = $service->findSourceInvoiceId($order->id);

	print '<br>';
	print load_fiche_titre($langs->trans('CustomerReturnPreview'), '', '');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('Product').'</td>';
	print '<td>'.$langs->trans('Batch').'</td>';
	print '<td class="right">'.$langs->trans('CustomerReturnQtyReturned').'</td>';
	print '<td class="right">'.$langs->trans('PriceUHT').'</td>';
	print '<td class="right">'.$langs->trans('ReductionShort').'</td>';
	print '<td class="right">'.$langs->trans('VAT').'</td>';
	print '<td class="right">'.$langs->trans('TotalHT').'</td>';
	print '<td>'.$langs->trans('CustomerReturnPriceSource').'</td>';
	print '</tr>';
	$total = 0;
	foreach ($lines as $l) {
		$total += $l['total_ht'];
		print '<tr class="oddeven">';
		print '<td>'.$l['product']->getNomUrl(1).' - '.dol_escape_htmltag($l['product']->label).'</td>';
		print '<td class="small">'.dol_escape_htmltag($l['desc']).'</td>';
		print '<td class="right">'.customerreturnQty($l['qty']).'</td>';
		print '<td class="right">'.price($l['subprice']).'</td>';
		print '<td class="right">'.($l['remise_percent'] ? dol_escape_htmltag($l['remise_percent']).' %' : '').'</td>';
		print '<td class="right">'.vatrate($l['tva_tx'], true).'</td>';
		print '<td class="right">'.price($l['total_ht']).'</td>';
		print '<td class="small">'.$langs->trans($l['source'] === 'order' ? 'CustomerReturnPriceFromOrder' : 'CustomerReturnPriceFromProduct').'</td>';
		print '</tr>';
	}
	if (empty($lines)) {
		print '<tr class="oddeven"><td colspan="8"><span class="opacitymedium">'.$langs->trans('CustomerReturnErrorNothingReturned').'</span></td></tr>';
	} else {
		print '<tr class="liste_total"><td colspan="6">'.$langs->trans('Total').'</td><td class="right">'.price($total).'</td><td></td></tr>';
	}
	print '</table></div>';

	print '<div class="opacitymedium small">';
	if ($sourceId) {
		$src = new Facture($db);
		$src->fetch($sourceId);
		print $langs->trans('CustomerReturnSourceInvoice', $src->getNomUrl(1));
	} else {
		print $langs->trans(getDolGlobalString('INVOICE_CREDIT_NOTE_STANDALONE') ? 'CustomerReturnStandaloneCreditNote' : 'CustomerReturnErrorNoSourceInvoice');
	}
	print '</div>';

	// Button
	print '<div class="tabsAction">';
	$reason = '';
	if (!$canCreateCn) {
		$reason = $langs->trans('NotEnoughPermissions');
	} elseif (!in_array((int) $object->status, array(1, 2), true)) {
		$reason = $langs->trans('CustomerReturnErrorInventoryStatus');
	} elseif (!empty($cnIds)) {
		$reason = $langs->trans('CustomerReturnErrorAlreadyDone');
	} elseif (empty($lines)) {
		$reason = $langs->trans('CustomerReturnErrorNothingReturned');
	} elseif (!$sourceId && !getDolGlobalString('INVOICE_CREDIT_NOTE_STANDALONE')) {
		$reason = $langs->trans('CustomerReturnErrorNoSourceInvoice');
	}
	if ($reason === '') {
		print dolGetButtonAction('', $langs->trans('CustomerReturnGenerateCreditNote'), 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=create&token='.newToken(), '', true);
	} else {
		print dolGetButtonAction($reason, $langs->trans('CustomerReturnGenerateCreditNote'), 'default', '#', '', false);
	}
	print '</div>';
}

print '</div>';
print dol_get_fiche_end();

llxFooter();
$db->close();
