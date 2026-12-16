<?php
/* Copyright (C) 2026 CustomerReturn
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       core/modules/modCustomerReturn.class.php
 * \ingroup    customerreturn
 * \brief      Module descriptor of CustomerReturn
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Module CustomerReturn:
 *  - shows the manufacturing orders (MO) behind sales orders, invoices, credit notes and shipments;
 *  - customer returns: inventory of the returned goods -> draft credit note on the project of the order.
 */
class modCustomerReturn extends DolibarrModules
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;

		$this->db = $db;

		$this->numero = 500200;
		$this->rights_class = 'customerreturn';
		$this->family = 'products';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'Manufacturing orders detail on orders/invoices and credit notes from customer return inventories';
		$this->descriptionlong = 'Shows the detail of the manufacturing orders (produced lots, consumed components and lots) on sales orders, invoices, credit notes and shipments. Adds a "Customer return" tab on inventories to generate a draft credit note linked to the sales order and to its project, and a "Returns" tab on sales orders (delivered / returned / consumed).';
		$this->editor_name = 'CustomerReturn';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-undo';

		$this->module_parts = array(
			'triggers' => 0,
			'hooks' => array('ordercard', 'invoicecard', 'expeditioncard'),
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@customerreturn');

		$this->hidden = false;
		$this->depends = array('modCommande', 'modFacture', 'modStock');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('customerreturn@customerreturn');
		$this->phpmin = array(7, 1);
		$this->need_dolibarr_version = array(18, 0);

		$this->const = array(
			array('CUSTOMERRETURN_SHOW_MO_ON_CARD', 'chaine', '1', 'Show the manufacturing orders block on order/invoice/shipment cards', 0, 'current', 0),
		);

		// Tabs. Rights are checked again in each page.
		$this->tabs = array(
			'order:+customerreturnmo:CustomerReturnTabMo:customerreturn@customerreturn:isModEnabled("mrp"):/customerreturn/mo_detail.php?element=commande&id=__ID__',
			'invoice:+customerreturnmo:CustomerReturnTabMo:customerreturn@customerreturn:isModEnabled("mrp"):/customerreturn/mo_detail.php?element=facture&id=__ID__',
			'order:+customerreturns:CustomerReturnTabReturns:customerreturn@customerreturn:1:/customerreturn/order_returns.php?id=__ID__',
			'inventory:+customerreturncn:CustomerReturnTabCreditNote:customerreturn@customerreturn:1:/customerreturn/inventory_creditnote.php?id=__ID__',
		);

		$this->boxes = array();
		$this->rights = array();
		$this->menu = array();
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param  string $options Options when enabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		$this->_remove(array(), $options);

		return $this->_init(array(), $options);
	}

	/**
	 * Function called when module is disabled.
	 *
	 * @param  string $options Options when disabling module
	 * @return int             1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
