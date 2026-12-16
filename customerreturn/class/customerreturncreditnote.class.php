<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    class/customerreturncreditnote.class.php
 * \ingroup customerreturn
 * \brief   Customer return: inventory of the returned goods -> draft credit note.
 *
 * Rules:
 *  - returned quantity of an inventory line = counted qty - expected qty (qty_view - qty_stock), only when positive.
 *    For an inventory of an empty "returns" warehouse, this is the counted quantity.
 *  - unit price: the line of the sales order for this product (price, discount, VAT) when there is one,
 *    otherwise the selling price of the product for the customer (components of a kit are not on the order).
 *  - the credit note is a draft, for the customer of the order, on the project of the order, and corrects
 *    the last validated invoice of the order (or is standalone if INVOICE_CREDIT_NOTE_STANDALONE is on).
 *  - links: order <-> inventory, order <-> credit note, inventory <-> credit note. One credit note per inventory.
 */
class CustomerReturnCreditNote
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Returned quantities from inventory lines. Pure function (no database).
	 *
	 * @param  array<int,array{fk_product:int,batch:?string,qty_stock:?float,qty_view:?float}> $rows Inventory lines
	 * @return array<int,array{qty:float,batches:array<string,float>}> fk_product => returned qty and qty per lot
	 */
	public static function computeReturned(array $rows)
	{
		$res = array();
		foreach ($rows as $row) {
			$row = (array) $row;
			if (empty($row['fk_product']) || $row['qty_view'] === null || $row['qty_view'] === '') {
				continue; // not counted
			}
			$qty = (float) $row['qty_view'] - (float) $row['qty_stock'];
			if ($qty <= 0) {
				continue;
			}
			$p = (int) $row['fk_product'];
			if (!isset($res[$p])) {
				$res[$p] = array('qty' => 0.0, 'batches' => array());
			}
			$res[$p]['qty'] += $qty;
			$batch = (string) $row['batch'];
			if ($batch !== '') {
				$res[$p]['batches'][$batch] = (isset($res[$p]['batches'][$batch]) ? $res[$p]['batches'][$batch] : 0) + $qty;
			}
		}
		return $res;
	}

	/**
	 * Text of the lots for the description of a credit note line. Pure function.
	 *
	 * @param  array<string,float> $batches batch => qty
	 * @param  string              $label   Translated label ("Lots")
	 * @return string
	 */
	public static function formatBatches(array $batches, $label = 'Lots')
	{
		if (empty($batches)) {
			return '';
		}
		ksort($batches);
		$parts = array();
		foreach ($batches as $batch => $qty) {
			$parts[] = $batch.' ('.rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.').')';
		}
		return $label.' : '.implode(', ', $parts);
	}

	/**
	 * Lines of an inventory, as arrays.
	 *
	 * @param  int $inventoryId Inventory
	 * @return array
	 */
	public function fetchInventoryRows($inventoryId)
	{
		$rows = array();
		$sql = "SELECT fk_product, batch, qty_stock, qty_view FROM ".MAIN_DB_PREFIX."inventorydet";
		$sql .= " WHERE fk_inventory = ".((int) $inventoryId);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return $rows;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$rows[] = array('fk_product' => (int) $obj->fk_product, 'batch' => $obj->batch, 'qty_stock' => $obj->qty_stock, 'qty_view' => $obj->qty_view);
		}
		return $rows;
	}

	/**
	 * Sales order of a return inventory: the linked one, otherwise the order whose ref is the label of the inventory.
	 *
	 * @param  Inventory $inventory Inventory
	 * @return int                  Order id or 0
	 */
	public function findOrderId($inventory)
	{
		dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
		$finder = new CustomerReturnMoFinder($this->db);
		$ids = $finder->getLinkedIds('inventory', $inventory->id, 'commande');
		if (!empty($ids)) {
			return (int) max($ids);
		}
		$title = trim((string) $inventory->title);
		if ($title === '') {
			return 0;
		}
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."commande WHERE ref = '".$this->db->escape($title)."'";
		$sql .= " AND entity IN (".getEntity('commande').")";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return (int) $obj->rowid;
		}
		return 0;
	}

	/**
	 * Credit notes already generated from an inventory.
	 *
	 * @param  int $inventoryId Inventory
	 * @return int[]
	 */
	public function getCreditNoteIds($inventoryId)
	{
		dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
		$finder = new CustomerReturnMoFinder($this->db);
		$ids = $finder->getLinkedIds('inventory', $inventoryId, 'facture');
		if (empty($ids)) {
			return array();
		}
		$res = array();
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE type = 2 AND rowid IN (".implode(',', array_map('intval', $ids)).")";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$res[] = (int) $obj->rowid;
			}
		}
		return $res;
	}

	/**
	 * Last validated (or paid) standard invoice of the order, to be corrected by the credit note.
	 *
	 * @param  int $orderId Order
	 * @return int          Invoice id or 0
	 */
	public function findSourceInvoiceId($orderId)
	{
		dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
		$finder = new CustomerReturnMoFinder($this->db);
		$ids = $finder->getLinkedIds('commande', $orderId, 'facture');
		if (empty($ids)) {
			return 0;
		}
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE type = 0 AND fk_statut IN (1, 2)";
		$sql .= " AND rowid IN (".implode(',', array_map('intval', $ids)).") ORDER BY datef DESC, rowid DESC";
		$resql = $this->db->query($sql);
		if ($resql && ($obj = $this->db->fetch_object($resql))) {
			return (int) $obj->rowid;
		}
		return 0;
	}

	/**
	 * Price to credit for a product.
	 *
	 * @param  int      $fk_product Product
	 * @param  Commande $order      Sales order (lines loaded, thirdparty fetched)
	 * @return array{source:string,subprice:float,remise_percent:float,tva_tx:string,localtax1_tx:float,localtax2_tx:float,pa_ht:float,fk_unit:mixed}
	 */
	public function resolvePrice($fk_product, $order)
	{
		global $mysoc;

		foreach ($order->lines as $line) {
			if ((int) $line->fk_product === (int) $fk_product) {
				$tva = (string) $line->tva_tx;
				if (!empty($line->vat_src_code) && strpos($tva, '(') === false) {
					$tva .= ' ('.$line->vat_src_code.')';
				}
				return array(
					'source' => 'order',
					'subprice' => (float) $line->subprice,
					'remise_percent' => (float) $line->remise_percent,
					'tva_tx' => $tva,
					'localtax1_tx' => (float) $line->localtax1_tx,
					'localtax2_tx' => (float) $line->localtax2_tx,
					'pa_ht' => (float) $line->pa_ht,
					'fk_unit' => $line->fk_unit,
				);
			}
		}

		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
		$product = new Product($this->db);
		$product->fetch($fk_product);
		$price = (float) $product->price;
		$tva = (string) $product->tva_tx;
		if (method_exists($product, 'getSellPrice') && !empty($order->thirdparty)) {
			$sp = $product->getSellPrice($mysoc, $order->thirdparty);
			if (is_array($sp) && isset($sp['pu_ht'])) {
				$price = (float) $sp['pu_ht'];
				$tva = (string) $sp['tva_tx'];
			}
		}
		return array(
			'source' => 'product',
			'subprice' => $price,
			'remise_percent' => 0.0,
			'tva_tx' => $tva,
			'localtax1_tx' => 0.0,
			'localtax2_tx' => 0.0,
			'pa_ht' => (float) $product->cost_price,
			'fk_unit' => $product->fk_unit,
		);
	}

	/**
	 * Lines of the future credit note.
	 *
	 * @param  Inventory $inventory Inventory
	 * @param  Commande  $order     Sales order
	 * @return array<int,array> One entry per product: fk_product, product, qty, batches, desc, price info, total_ht
	 */
	public function preview($inventory, $order)
	{
		global $langs;
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

		if (empty($order->lines)) {
			$order->fetch_lines();
		}
		if (empty($order->thirdparty)) {
			$order->fetch_thirdparty();
		}

		$lines = array();
		foreach (self::computeReturned($this->fetchInventoryRows($inventory->id)) as $fk_product => $ret) {
			$product = new Product($this->db);
			$product->fetch($fk_product);
			$price = $this->resolvePrice($fk_product, $order);
			$lines[] = array_merge($price, array(
				'fk_product' => $fk_product,
				'product' => $product,
				'qty' => $ret['qty'],
				'batches' => $ret['batches'],
				'desc' => self::formatBatches($ret['batches'], $langs->transnoentitiesnoconv('Batch')),
				'total_ht' => price2num($ret['qty'] * $price['subprice'] * (1 - $price['remise_percent'] / 100), 'MT'),
			));
		}
		return $lines;
	}

	/**
	 * Link the inventory to the order (once).
	 *
	 * @param  Inventory $inventory Inventory
	 * @param  int       $orderId   Order
	 * @return int                  >0 OK, <0 KO
	 */
	public function linkInventoryToOrder($inventory, $orderId)
	{
		dol_include_once('/customerreturn/class/customerreturnmofinder.class.php');
		$finder = new CustomerReturnMoFinder($this->db);
		if (in_array((int) $orderId, $finder->getLinkedIds('inventory', $inventory->id, 'commande'), true)) {
			return 1;
		}
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."element_element (fk_source, sourcetype, fk_target, targettype)";
		$sql .= " VALUES (".((int) $orderId).", 'commande', ".((int) $inventory->id).", 'inventory')";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * Create the draft credit note.
	 *
	 * @param  User      $user      User
	 * @param  Inventory $inventory Inventory (validated or recorded)
	 * @param  Commande  $order     Sales order
	 * @return int                  Id of the credit note, <0 if KO
	 */
	public function create($user, $inventory, $order)
	{
		global $langs, $conf;

		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$langs->loadLangs(array('bills', 'customerreturn@customerreturn'));

		if (!in_array((int) $inventory->status, array(1, 2), true)) {
			$this->error = $langs->trans('CustomerReturnErrorInventoryStatus');
			return -1;
		}
		if (count($this->getCreditNoteIds($inventory->id)) > 0) {
			$this->error = $langs->trans('CustomerReturnErrorAlreadyDone');
			return -2;
		}
		$lines = $this->preview($inventory, $order);
		if (empty($lines)) {
			$this->error = $langs->trans('CustomerReturnErrorNothingReturned');
			return -3;
		}
		$sourceId = $this->findSourceInvoiceId($order->id);
		if (!$sourceId && !getDolGlobalString('INVOICE_CREDIT_NOTE_STANDALONE')) {
			$this->error = $langs->trans('CustomerReturnErrorNoSourceInvoice');
			return -4;
		}

		$this->db->begin();

		$cn = new Facture($this->db);
		$cn->socid = $order->socid;
		$cn->type = Facture::TYPE_CREDIT_NOTE;
		$cn->date = dol_now();
		$cn->fk_project = $order->fk_project;
		$cn->fk_facture_source = $sourceId ?: null;
		$cn->ref_client = $order->ref_client;
		$cn->ref_customer = $order->ref_client;
		$cn->cond_reglement_id = $order->cond_reglement_id;
		$cn->mode_reglement_id = $order->mode_reglement_id;
		$cn->fk_account = $order->fk_account;
		$cn->note_private = $langs->transnoentitiesnoconv('CustomerReturnCreditNoteNote', $inventory->ref, $order->ref);
		if (!empty($order->multicurrency_code)) {
			$cn->multicurrency_code = $order->multicurrency_code;
			$cn->multicurrency_tx = $order->multicurrency_tx;
		}

		$id = $cn->create($user);
		if ($id <= 0) {
			$this->error = $cn->error;
			$this->errors = $cn->errors;
			$this->db->rollback();
			return -5;
		}

		foreach ($lines as $l) {
			$r = $cn->addline(
				$l['desc'],
				$l['subprice'],
				$l['qty'],
				$l['tva_tx'],
				$l['localtax1_tx'],
				$l['localtax2_tx'],
				$l['fk_product'],
				$l['remise_percent'],
				'',
				'',
				0,
				0,
				0,
				'HT',
				0,
				(int) $l['product']->type,
				-1,
				0,
				'',
				0,
				0,
				null,
				$l['pa_ht'],
				'',
				array(),
				100,
				0,
				$l['fk_unit']
			);
			if ($r <= 0) {
				$this->error = $cn->error;
				$this->errors = $cn->errors;
				$this->db->rollback();
				return -6;
			}
		}

		$ok = $cn->add_object_linked('commande', $order->id) > 0
			&& $cn->add_object_linked('inventory', $inventory->id) > 0
			&& $this->linkInventoryToOrder($inventory, $order->id) > 0;
		if (!$ok) {
			$this->error = $cn->error ?: $this->error;
			$this->db->rollback();
			return -7;
		}

		$this->db->commit();
		return $id;
	}
}
