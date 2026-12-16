<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    class/actions_customerreturn.class.php
 * \ingroup customerreturn
 * \brief   Hooks: manufacturing orders block on sales order, invoice / credit note and shipment cards.
 */
class ActionsCustomerReturn
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var array */
	public $results = array();

	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Printed just before the "Related objects" block of the card.
	 *
	 * @param  array        $parameters Hook parameters
	 * @param  CommonObject $object     Current object
	 * @param  string       $action     Current action
	 * @param  HookManager  $hookmanager Hook manager
	 * @return int                      0 = keep the standard block
	 */
	public function showLinkedObjectBlock($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$contexts = explode(':', $parameters['context']);
		if (!array_intersect($contexts, array('ordercard', 'invoicecard', 'expeditioncard'))) {
			return 0;
		}
		if (!is_object($object) || empty($object->id) || !in_array($object->element, array('commande', 'facture', 'shipping'), true)) {
			return 0;
		}
		if (!getDolGlobalString('CUSTOMERRETURN_SHOW_MO_ON_CARD') || !isModEnabled('mrp') || !$user->hasRight('mrp', 'read')) {
			return 0;
		}
		if (!empty($action) && $action !== 'view') {
			return 0;
		}

		dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
		dol_include_once('/customerreturn/lib/customerreturn.lib.php');
		$langs->load('customerreturn@customerreturn');

		$finder = new CustomerReturnMoFinder($this->db);
		$mos = $finder->findMos($object->element, $object->id);
		if (empty($mos)) {
			return 0;
		}

		$morehtmlright = '';
		if ($object->element !== 'shipping') {
			$url = dol_buildpath('/customerreturn/mo_detail.php', 1).'?element='.urlencode($object->element).'&id='.((int) $object->id);
			$morehtmlright = '<a href="'.$url.'">'.$langs->trans('CustomerReturnSeeMoDetail').'</a>';
		}

		// Printed directly: the caller does not print resPrint for this hook.
		print '<!-- customerreturn: manufacturing orders -->';
		print load_fiche_titre($langs->trans('CustomerReturnMoTitle'), $morehtmlright, 'mrp');
		print customerreturnRenderMos($this->db, $mos, true);
		print '<br>';

		return 0;
	}
}
