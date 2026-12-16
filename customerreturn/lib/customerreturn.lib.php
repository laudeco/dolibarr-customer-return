<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    lib/customerreturn.lib.php
 * \ingroup customerreturn
 * \brief   Helpers of the CustomerReturn module
 */

/**
 * Tabs of the admin page
 *
 * @return array Tabs definition
 */
function customerreturnAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load('customerreturn@customerreturn');

	$h = 0;
	$head = array();
	$head[$h][0] = dol_buildpath('/customerreturn/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'customerreturn@customerreturn');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'customerreturn@customerreturn', 'remove');

	return $head;
}

/**
 * Can the user create inventories ? (simple or advanced permissions)
 *
 * @param  User $user User
 * @return bool
 */
function customerreturnCanWriteInventory($user)
{
	if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
		return (bool) $user->hasRight('stock', 'inventory_advance', 'write');
	}
	return (bool) $user->hasRight('stock', 'creer');
}

/**
 * Can the user read inventories ?
 *
 * @param  User $user User
 * @return bool
 */
function customerreturnCanReadInventory($user)
{
	if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
		return (bool) $user->hasRight('stock', 'inventory_advance', 'read');
	}
	return (bool) $user->hasRight('stock', 'lire');
}

/**
 * Format a quantity (no useless decimals)
 *
 * @param  float $qty Quantity
 * @return string
 */
function customerreturnQty($qty)
{
	$s = number_format(round((float) $qty, 4), 4, ',', ' ');
	return rtrim(rtrim($s, '0'), ',');
}

/**
 * HTML of the detail of manufacturing orders.
 *
 * @param  DoliDB $db      Database handler
 * @param  array  $mos     fk_mo => info, as returned by CustomerReturnMoFinder::findMos()
 * @param  bool   $compact true = one table row per MO (for the card), false = full detail per MO (for the tab)
 * @return string
 */
function customerreturnRenderMos($db, array $mos, $compact = true)
{
	global $langs;

	require_once DOL_DOCUMENT_ROOT.'/mrp/class/mo.class.php';
	require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
	require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';

	$langs->loadLangs(array('mrp', 'products', 'stocks', 'productbatch', 'customerreturn@customerreturn'));

	static $products = array();
	static $warehouses = array();
	$productLink = function ($id) use ($db, &$products) {
		if (empty($id)) {
			return '';
		}
		if (!isset($products[$id])) {
			$p = new Product($db);
			$products[$id] = ($p->fetch($id) > 0) ? $p : null;
		}
		return $products[$id] ? $products[$id]->getNomUrl(1).' - '.dol_escape_htmltag($products[$id]->label) : '#'.$id;
	};
	$warehouseName = function ($id) use ($db, &$warehouses) {
		if (empty($id)) {
			return '';
		}
		if (!isset($warehouses[$id])) {
			$w = new Entrepot($db);
			$warehouses[$id] = ($w->fetch($id) > 0) ? $w->getNomUrl(1) : '#'.$id;
		}
		return $warehouses[$id];
	};

	$out = '';
	if (empty($mos)) {
		return '<span class="opacitymedium">'.$langs->trans('CustomerReturnNoMo').'</span>';
	}

	if ($compact) {
		$out .= '<div class="div-table-responsive-no-min">';
		$out .= '<table class="noborder centpercent">';
		$out .= '<tr class="liste_titre">';
		$out .= '<td>'.$langs->trans('Ref').'</td>';
		$out .= '<td>'.$langs->trans('Product').'</td>';
		$out .= '<td class="right">'.$langs->trans('Qty').'</td>';
		$out .= '<td>'.$langs->trans('CustomerReturnProducedLots').'</td>';
		$out .= '<td>'.$langs->trans('CustomerReturnConsumedComponents').'</td>';
		$out .= '<td class="right">'.$langs->trans('Status').'</td>';
		$out .= '</tr>';
	}

	foreach ($mos as $fk_mo => $info) {
		$mo = new Mo($db);
		if ($mo->fetch($fk_mo) <= 0) {
			continue;
		}

		$produced = array();
		$consumed = array();
		$toconsume = array();
		foreach ($mo->lines as $line) {
			if ($line->role === 'produced') {
				$produced[] = $line;
			} elseif ($line->role === 'consumed') {
				$consumed[] = $line;
			} elseif ($line->role === 'toconsume') {
				$toconsume[] = $line;
			}
		}

		if ($compact) {
			$lots = array();
			foreach ($produced as $line) {
				$lots[] = ($line->batch !== '' && $line->batch !== null ? dol_escape_htmltag($line->batch) : '-').' ('.customerreturnQty($line->qty).')';
			}
			$comps = array();
			foreach ($consumed as $line) {
				$comps[] = $productLink($line->fk_product).($line->batch ? ' <span class="badge badge-secondary">'.dol_escape_htmltag($line->batch).'</span>' : '').' x '.customerreturnQty($line->qty);
			}
			$out .= '<tr class="oddeven">';
			$out .= '<td class="nowraponall">'.$mo->getNomUrl(1).'</td>';
			$out .= '<td>'.$productLink($mo->fk_product).'</td>';
			$out .= '<td class="right">'.customerreturnQty($mo->qty).'</td>';
			$out .= '<td>'.implode('<br>', $lots).'</td>';
			$out .= '<td class="small">'.(empty($comps) ? '<span class="opacitymedium">-</span>' : implode('<br>', $comps)).'</td>';
			$out .= '<td class="right nowraponall">'.$mo->getLibStatut(5).'</td>';
			$out .= '</tr>';
			continue;
		}

		// Full detail
		$out .= '<div class="customerreturn-mo marginbottomonly">';
		$title = $mo->getNomUrl(1).' &nbsp; '.$productLink($mo->fk_product).' &nbsp; x '.customerreturnQty($mo->qty).' &nbsp; '.$mo->getLibStatut(5);
		$out .= load_fiche_titre($title, '', '');
		$out .= '<div class="opacitymedium small marginbottomonly">';
		$why = array();
		if ($info['linked']) {
			$why[] = $langs->trans('CustomerReturnMoLinked');
		}
		if (!empty($info['lots'])) {
			$why[] = $langs->trans('CustomerReturnMoShippedLots', dol_escape_htmltag(implode(', ', array_unique($info['lots']))));
		}
		if ($info['share'] !== null) {
			$why[] = $langs->trans('CustomerReturnMoShare', price($info['share'] * 100, 0, '', 1, 0, 1));
		}
		$out .= implode(' · ', $why);
		if (!empty($mo->fk_project)) {
			require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
			$proj = new Project($db);
			if ($proj->fetch($mo->fk_project) > 0) {
				$out .= ' · '.$proj->getNomUrl(1);
			}
		}
		$out .= '</div>';

		$sections = array(
			'CustomerReturnProduced' => $produced,
			'CustomerReturnConsumed' => $consumed,
			'CustomerReturnToConsume' => $toconsume,
		);
		$out .= '<div class="div-table-responsive-no-min">';
		$out .= '<table class="noborder centpercent">';
		$out .= '<tr class="liste_titre">';
		$out .= '<td>'.$langs->trans('Type').'</td>';
		$out .= '<td>'.$langs->trans('Product').'</td>';
		$out .= '<td>'.$langs->trans('Batch').'</td>';
		$out .= '<td>'.$langs->trans('Warehouse').'</td>';
		$out .= '<td class="right">'.$langs->trans('Qty').'</td>';
		$out .= '</tr>';
		foreach ($sections as $label => $lines) {
			if (empty($lines)) {
				continue;
			}
			foreach ($lines as $line) {
				$out .= '<tr class="oddeven">';
				$out .= '<td class="nowraponall">'.$langs->trans($label).'</td>';
				$out .= '<td>'.$productLink($line->fk_product).'</td>';
				$out .= '<td>'.dol_escape_htmltag((string) $line->batch).'</td>';
				$out .= '<td>'.$warehouseName($line->fk_warehouse).'</td>';
				$out .= '<td class="right">'.customerreturnQty($line->qty).'</td>';
				$out .= '</tr>';
			}
		}
		$out .= '</table></div></div>';
	}

	if ($compact) {
		$out .= '</table></div>';
	}

	return $out;
}

/**
 * Print the tabs and the banner of a sales order, an invoice or an inventory.
 *
 * @param  CommonObject $object Commande, Facture or Inventory (thirdparty already fetched for order/invoice)
 * @param  string       $tab    Active tab code
 * @return void
 */
function customerreturnPrintBanner($object, $tab)
{
	global $db, $langs;

	$form = new Form($db);
	$morehtmlref = '<div class="refidno">';

	if ($object->element === 'commande') {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/order.lib.php';
		$head = commande_prepare_head($object);
		print dol_get_fiche_head($head, $tab, $langs->trans('CustomerOrder'), -1, $object->picto);
		$linkback = '<a href="'.DOL_URL_ROOT.'/commande/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
		$morehtmlref .= $langs->trans('RefCustomer').' : '.dol_escape_htmltag((string) $object->ref_client);
	} elseif ($object->element === 'facture') {
		require_once DOL_DOCUMENT_ROOT.'/core/lib/invoice.lib.php';
		$head = facture_prepare_head($object);
		print dol_get_fiche_head($head, $tab, $langs->trans('InvoiceCustomer'), -1, 'bill');
		$linkback = '<a href="'.DOL_URL_ROOT.'/compta/facture/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
		$morehtmlref .= $langs->trans('RefCustomer').' : '.dol_escape_htmltag((string) $object->ref_customer);
	} else {
		require_once DOL_DOCUMENT_ROOT.'/product/inventory/lib/inventory.lib.php';
		$head = inventoryPrepareHead($object);
		print dol_get_fiche_head($head, $tab, $langs->trans('Inventory'), -1, $object->picto);
		$linkback = '<a href="'.DOL_URL_ROOT.'/product/inventory/list.php?restore_lastsearch_values=1">'.$langs->trans('BackToList').'</a>';
		$morehtmlref .= dol_escape_htmltag((string) $object->title);
	}

	if ($object->element !== 'inventory') {
		if (!empty($object->thirdparty)) {
			$morehtmlref .= '<br>'.$object->thirdparty->getNomUrl(1);
		}
		if (isModEnabled('project') && !empty($object->fk_project)) {
			require_once DOL_DOCUMENT_ROOT.'/projet/class/project.class.php';
			$proj = new Project($db);
			if ($proj->fetch((int) $object->fk_project) > 0) {
				$morehtmlref .= '<br>'.$proj->getNomUrl(1).($proj->title ? '<span class="opacitymedium"> - '.dol_escape_htmltag($proj->title).'</span>' : '');
			}
		}
	}
	$morehtmlref .= '</div>';

	dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);
	print '<div class="underbanner clearboth"></div>';
}
