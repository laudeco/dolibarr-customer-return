<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    class/dashwidgetregistry.class.php
 * \brief   Registry of the "data types" usable in the visual mode (products, orders, ...).
 *
 * Other modules can add their own data types with the hook method
 * "addDashWidgetDataTypes" (context "dashwidgetsdatatypes"), see README.md.
 *
 * A data type definition:
 *  array(
 *    'label'          => 'Translation key or text',
 *    'module'         => 'commande',        // optional: module that must be enabled
 *    'entity_field'   => 'c.entity',        // optional: multicompany filter on the main table
 *    'entity_element' => 'commande',        // optional: element name for getEntity()
 *    'tables' => array(                     // "its tables": main table first, then joinable tables
 *       'c' => array('table' => 'commande', 'main' => true, 'label' => 'Orders'),
 *       's' => array('table' => 'societe', 'on' => 's.rowid = c.fk_soc', 'label' => 'ThirdParty'),
 *       'p' => array('table' => 'product', 'on' => 'p.rowid = cd.fk_product', 'requires' => array('cd')),
 *    ),
 *    'fields' => array(                     // selectable / filterable columns, keyed "alias.column"
 *       'c.ref' => array('label' => 'Ref', 'type' => 'string', 'url' => array('/commande/card.php?id=', 'c.rowid')),
 *       'c.total_ht' => array('label' => 'TotalHT', 'type' => 'num'),
 *    ),
 *  )
 * Field types: int, num, string, date. A joined table is only added to the query when one of its fields is used
 * (tables must be declared after the tables they "require").
 */
class DashWidgetRegistry
{
	/** @var DoliDB */
	public $db;

	/** @var array<string,array> */
	protected $types = array();

	/** @var string Source being registered: 'core' or 'hook' */
	protected $currentSource = 'core';

	/** @var self|null */
	protected static $instance = null;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->registerCoreTypes();
	}

	/**
	 * Shared instance, with data types provided by other modules (through hooks) already loaded.
	 *
	 * @param  DoliDB $db Database handler
	 * @return self
	 */
	public static function getInstance($db)
	{
		if (self::$instance === null) {
			$registry = new self($db);
			$registry->loadHookTypes();
			self::$instance = $registry;
		}
		return self::$instance;
	}

	/**
	 * Ask other modules for their data types
	 *
	 * @return void
	 */
	protected function loadHookTypes()
	{
		global $hookmanager, $db;

		if (!is_object($hookmanager)) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/hookmanager.class.php';
			$hookmanager = new HookManager($this->db);
		}
		$hookmanager->initHooks(array('dashwidgetsdatatypes'));

		$this->currentSource = 'hook';
		$parameters = array();
		$action = '';
		$hookmanager->executeHooks('addDashWidgetDataTypes', $parameters, $this, $action);
		$this->currentSource = 'core';
	}

	/**
	 * Register (or replace) a data type.
	 *
	 * @param  string $code Unique code ([a-z0-9_]+)
	 * @param  array  $def  Definition (see class description)
	 * @return bool         True if registered
	 */
	public function addType($code, array $def)
	{
		if (!preg_match('/^[a-z0-9_]+$/', (string) $code)) {
			dol_syslog(__METHOD__.' invalid data type code '.$code, LOG_WARNING);
			return false;
		}
		if (empty($def['tables']) || !is_array($def['tables']) || empty($def['fields']) || !is_array($def['fields'])) {
			dol_syslog(__METHOD__.' data type '.$code.' must define tables and fields', LOG_WARNING);
			return false;
		}

		// Tables
		$tables = array();
		$main = '';
		foreach ($def['tables'] as $alias => $t) {
			if (!preg_match('/^[a-z][a-z0-9_]*$/i', (string) $alias) || empty($t['table']) || !preg_match('/^[a-z0-9_]+$/i', $t['table'])) {
				dol_syslog(__METHOD__.' data type '.$code.': invalid table '.$alias, LOG_WARNING);
				return false;
			}
			$isMain = !empty($t['main']);
			if ($isMain) {
				$main = $alias;
			} elseif (empty($t['on'])) {
				dol_syslog(__METHOD__.' data type '.$code.': table '.$alias.' needs an "on" condition', LOG_WARNING);
				return false;
			}
			$tables[$alias] = array(
				'table' => $t['table'],
				'main' => $isMain,
				'on' => isset($t['on']) ? $t['on'] : '',
				'jointype' => (isset($t['jointype']) && strtoupper($t['jointype']) === 'INNER') ? 'INNER' : 'LEFT',
				'requires' => isset($t['requires']) ? (array) $t['requires'] : array(),
				'label' => isset($t['label']) ? $t['label'] : $t['table'],
			);
		}
		if ($main === '') {
			dol_syslog(__METHOD__.' data type '.$code.': no main table', LOG_WARNING);
			return false;
		}

		// Fields
		$fields = array();
		foreach ($def['fields'] as $key => $f) {
			$parts = explode('.', (string) $key);
			if (count($parts) !== 2 || !isset($tables[$parts[0]]) || !preg_match('/^[a-z0-9_]+$/i', $parts[1])) {
				dol_syslog(__METHOD__.' data type '.$code.': invalid field '.$key, LOG_WARNING);
				continue;
			}
			$type = isset($f['type']) ? $f['type'] : 'string';
			if (!in_array($type, array('int', 'num', 'string', 'date'), true)) {
				$type = 'string';
			}
			$url = null;
			if (!empty($f['url']) && is_array($f['url']) && count($f['url']) === 2 && isset($tables[explode('.', $f['url'][1])[0]])) {
				$url = array((string) $f['url'][0], (string) $f['url'][1]);
			}
			$fields[$key] = array(
				'label' => isset($f['label']) ? $f['label'] : $parts[1],
				'type' => $type,
				'url' => $url,
				'sql' => !empty($f['sql']) ? $f['sql'] : '',
				'table' => $parts[0],
			);
		}
		if (!$fields) {
			return false;
		}

		$this->types[$code] = array(
			'code' => $code,
			'label' => isset($def['label']) ? $def['label'] : $code,
			'module' => isset($def['module']) ? $def['module'] : '',
			'entity_field' => isset($def['entity_field']) ? $def['entity_field'] : '',
			'entity_element' => isset($def['entity_element']) ? $def['entity_element'] : '',
			'main_alias' => $main,
			'tables' => $tables,
			'fields' => $fields,
			'source' => $this->currentSource,
		);

		return true;
	}

	/**
	 * Get data types
	 *
	 * @param  bool $onlyEnabled Only types whose Dolibarr module is enabled
	 * @return array<string,array>
	 */
	public function getTypes($onlyEnabled = true)
	{
		if (!$onlyEnabled) {
			return $this->types;
		}
		dol_include_once('/dashwidgets/lib/dashwidgets.lib.php');
		$out = array();
		foreach ($this->types as $code => $t) {
			if (dashwidgetsIsModEnabled($t['module'])) {
				$out[$code] = $t;
			}
		}
		return $out;
	}

	/**
	 * Get one data type
	 *
	 * @param  string $code Code
	 * @return array|null
	 */
	public function getType($code)
	{
		return isset($this->types[$code]) ? $this->types[$code] : null;
	}

	// ------------------------------------------------------------------
	// Core data types
	// ------------------------------------------------------------------

	/**
	 * Shortcut to describe a field
	 *
	 * @param  string $label Label
	 * @param  string $type  int|num|string|date
	 * @param  array  $url   array(url prefix, 'alias.column') or empty
	 * @return array
	 */
	protected static function f($label, $type = 'string', $url = array())
	{
		return array('label' => $label, 'type' => $type, 'url' => $url);
	}

	/**
	 * Register Dolibarr standard data types
	 *
	 * @return void
	 */
	protected function registerCoreTypes()
	{
		// Third parties
		$this->addType('societe', array(
			'label' => 'DashWidgetTypeThirdparties',
			'module' => 'societe',
			'entity_field' => 's.entity',
			'entity_element' => 'societe',
			'tables' => array(
				's' => array('table' => 'societe', 'main' => true, 'label' => 'ThirdParty'),
				'u' => array('table' => 'user', 'on' => 'u.rowid = s.fk_user_creat', 'label' => 'User'),
			),
			'fields' => array(
				's.rowid' => self::f('Id', 'int', array('/societe/card.php?socid=', 's.rowid')),
				's.nom' => self::f('Name', 'string', array('/societe/card.php?socid=', 's.rowid')),
				's.code_client' => self::f('CustomerCode'),
				's.code_fournisseur' => self::f('SupplierCode'),
				's.client' => self::f('Customer', 'int'),
				's.fournisseur' => self::f('Supplier', 'int'),
				's.status' => self::f('Status', 'int'),
				's.town' => self::f('Town'),
				's.zip' => self::f('Zip'),
				's.fk_pays' => self::f('Country', 'int'),
				's.email' => self::f('Email'),
				's.phone' => self::f('Phone'),
				's.datec' => self::f('DateCreation', 'date'),
				'u.login' => self::f('Login'),
			),
		));

		// Products
		$this->addType('product', array(
			'label' => 'DashWidgetTypeProducts',
			'module' => 'product',
			'entity_field' => 'p.entity',
			'entity_element' => 'product',
			'tables' => array(
				'p' => array('table' => 'product', 'main' => true, 'label' => 'Product'),
				'ps' => array('table' => 'product_stock', 'on' => 'ps.fk_product = p.rowid', 'label' => 'Stock'),
				'w' => array('table' => 'entrepot', 'on' => 'w.rowid = ps.fk_entrepot', 'requires' => array('ps'), 'label' => 'Warehouse'),
				'cp' => array('table' => 'categorie_product', 'on' => 'cp.fk_product = p.rowid', 'label' => 'Categories'),
				'cat' => array('table' => 'categorie', 'on' => 'cat.rowid = cp.fk_categorie', 'requires' => array('cp'), 'label' => 'Category'),
			),
			'fields' => array(
				'p.rowid' => self::f('Id', 'int', array('/product/card.php?id=', 'p.rowid')),
				'p.ref' => self::f('Ref', 'string', array('/product/card.php?id=', 'p.rowid')),
				'p.label' => self::f('Label', 'string', array('/product/card.php?id=', 'p.rowid')),
				'p.fk_product_type' => self::f('Type', 'int'),
				'p.price' => self::f('SellingPrice', 'num'),
				'p.price_ttc' => self::f('SellingPriceTTC', 'num'),
				'p.cost_price' => self::f('CostPrice', 'num'),
				'p.pmp' => self::f('PMPValue', 'num'),
				'p.stock' => self::f('Stock', 'num'),
				'p.tosell' => self::f('OnSell', 'int'),
				'p.tobuy' => self::f('OnBuy', 'int'),
				'p.barcode' => self::f('Barcode'),
				'p.datec' => self::f('DateCreation', 'date'),
				'ps.reel' => self::f('Stock', 'num'),
				'w.ref' => self::f('Ref'),
				'cat.label' => self::f('Label'),
			),
		));

		// Commercial documents
		$this->registerDocumentType('propal', 'DashWidgetTypeProposals', 'propal', 'propal', 'c', '/comm/propal/card.php?id=',
			array('datec' => 'DateCreation', 'datep' => 'Date', 'fin_validite' => 'DateEnd'),
			'propaldet', 'fk_propal', array('ref_client' => 'RefCustomer'));

		$this->registerDocumentType('commande', 'DashWidgetTypeOrders', 'commande', 'commande', 'c', '/commande/card.php?id=',
			array('date_creation' => 'DateCreation', 'date_commande' => 'OrderDate', 'date_livraison' => 'DeliveryDate'),
			'commandedet', 'fk_commande', array('ref_client' => 'RefCustomer'));

		$this->registerDocumentType('facture', 'DashWidgetTypeInvoices', 'facture', 'facture', 'c', '/compta/facture/card.php?id=',
			array('datec' => 'DateCreation', 'datef' => 'DateInvoice', 'date_lim_reglement' => 'DateDue'),
			'facturedet', 'fk_facture', array('paye' => 'Paid', 'type' => 'Type'));

		$this->registerDocumentType('supplier_proposal', 'DashWidgetTypeSupplierProposals', 'supplier_proposal', 'supplier_proposal', 'c', '/supplier_proposal/card.php?id=',
			array('datec' => 'DateCreation', 'date_valid' => 'DateValidation'),
			'supplier_proposaldet', 'fk_supplier_proposal', array());

		$this->registerDocumentType('commande_fournisseur', 'DashWidgetTypeSupplierOrders', 'fournisseur', 'supplier_order', 'c', '/fourn/commande/card.php?id=',
			array('date_creation' => 'DateCreation', 'date_commande' => 'OrderDate', 'date_livraison' => 'DeliveryDate'),
			'commande_fournisseurdet', 'fk_commande', array('ref_supplier' => 'RefSupplier'));

		$this->registerDocumentType('facture_fourn', 'DashWidgetTypeSupplierInvoices', 'fournisseur', 'supplier_invoice', 'c', '/fourn/facture/card.php?id=',
			array('datec' => 'DateCreation', 'datef' => 'DateInvoice', 'date_lim_reglement' => 'DateDue'),
			'facture_fourn_det', 'fk_facture_fourn', array('ref_supplier' => 'RefSupplier', 'paye' => 'Paid'));

		// Projects
		$this->addType('projet', array(
			'label' => 'DashWidgetTypeProjects',
			'module' => 'projet',
			'entity_field' => 'c.entity',
			'entity_element' => 'project',
			'tables' => array(
				'c' => array('table' => 'projet', 'main' => true, 'label' => 'Project'),
				's' => array('table' => 'societe', 'on' => 's.rowid = c.fk_soc', 'label' => 'ThirdParty'),
			),
			'fields' => array(
				'c.rowid' => self::f('Id', 'int', array('/projet/card.php?id=', 'c.rowid')),
				'c.ref' => self::f('Ref', 'string', array('/projet/card.php?id=', 'c.rowid')),
				'c.title' => self::f('Label', 'string', array('/projet/card.php?id=', 'c.rowid')),
				'c.fk_statut' => self::f('Status', 'int'),
				'c.budget_amount' => self::f('Budget', 'num'),
				'c.opp_amount' => self::f('OpportunityAmount', 'num'),
				'c.dateo' => self::f('DateStart', 'date'),
				'c.datee' => self::f('DateEnd', 'date'),
				'c.datec' => self::f('DateCreation', 'date'),
				's.rowid' => self::f('Id', 'int', array('/societe/card.php?socid=', 's.rowid')),
				's.nom' => self::f('ThirdParty', 'string', array('/societe/card.php?socid=', 's.rowid')),
			),
		));
	}

	/**
	 * Register a commercial document type (quote, order, invoice, ...) with its third party, author and lines.
	 *
	 * @param  string $code        Type code
	 * @param  string $label       Label (translation key)
	 * @param  string $module      Dolibarr module name that must be enabled
	 * @param  string $element     Element name for getEntity()
	 * @param  string $a           Main table alias
	 * @param  string $urlPrefix   Card URL prefix
	 * @param  array  $dates       column => label of the date columns
	 * @param  string $linesTable  Lines table (without prefix)
	 * @param  string $linesFk     Foreign key of the lines table towards the document
	 * @param  array  $extra       column => label of extra columns (strings, or ints for 'paye', 'type')
	 * @return void
	 */
	protected function registerDocumentType($code, $label, $module, $element, $a, $urlPrefix, array $dates, $linesTable, $linesFk, array $extra)
	{
		$tables = array(
			$a => array('table' => $code, 'main' => true, 'label' => $label),
			's' => array('table' => 'societe', 'on' => 's.rowid = '.$a.'.fk_soc', 'label' => 'ThirdParty'),
			'u' => array('table' => 'user', 'on' => 'u.rowid = '.$a.'.fk_user_author', 'label' => 'Author'),
			'l' => array('table' => $linesTable, 'on' => 'l.'.$linesFk.' = '.$a.'.rowid', 'label' => 'Lines'),
			'pr' => array('table' => 'product', 'on' => 'pr.rowid = l.fk_product', 'requires' => array('l'), 'label' => 'Product'),
		);

		$fields = array(
			$a.'.rowid' => self::f('Id', 'int', array($urlPrefix, $a.'.rowid')),
			$a.'.ref' => self::f('Ref', 'string', array($urlPrefix, $a.'.rowid')),
			$a.'.fk_statut' => self::f('Status', 'int'),
			$a.'.fk_soc' => self::f('ThirdParty', 'int'),
			$a.'.fk_projet' => self::f('Project', 'int'),
			$a.'.total_ht' => self::f('TotalHT', 'num'),
			$a.'.total_tva' => self::f('TotalVAT', 'num'),
			$a.'.total_ttc' => self::f('TotalTTC', 'num'),
		);
		foreach ($dates as $col => $lab) {
			$fields[$a.'.'.$col] = self::f($lab, 'date');
		}
		foreach ($extra as $col => $lab) {
			$fields[$a.'.'.$col] = self::f($lab, in_array($col, array('paye', 'type'), true) ? 'int' : 'string');
		}
		$priceCol = ($linesTable === 'facture_fourn_det') ? 'pu_ht' : 'subprice';
		$fields += array(
			's.rowid' => self::f('Id', 'int', array('/societe/card.php?socid=', 's.rowid')),
			's.nom' => self::f('ThirdParty', 'string', array('/societe/card.php?socid=', 's.rowid')),
			's.code_client' => self::f('CustomerCode'),
			's.code_fournisseur' => self::f('SupplierCode'),
			's.town' => self::f('Town'),
			's.zip' => self::f('Zip'),
			'u.login' => self::f('Login'),
			'l.qty' => self::f('Qty', 'num'),
			'l.'.$priceCol => self::f('UnitPrice', 'num'),
			'l.total_ht' => self::f('TotalHT', 'num'),
			'pr.rowid' => self::f('Id', 'int', array('/product/card.php?id=', 'pr.rowid')),
			'pr.ref' => self::f('Ref', 'string', array('/product/card.php?id=', 'pr.rowid')),
			'pr.label' => self::f('Label', 'string', array('/product/card.php?id=', 'pr.rowid')),
		);

		$this->addType($code, array(
			'label' => $label,
			'module' => $module,
			'entity_field' => $a.'.entity',
			'entity_element' => $element,
			'tables' => $tables,
			'fields' => $fields,
		));
	}
}
