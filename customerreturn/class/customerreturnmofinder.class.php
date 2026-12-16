<?php
/* Copyright (C) 2026 CustomerReturn - GPL v3 or later */

/**
 * \file    class/customerreturnmofinder.class.php
 * \ingroup customerreturn
 * \brief   Finds the manufacturing orders (MO) behind a sales order, an invoice, a credit note or a shipment.
 *
 * A MO is related to a document when:
 *  - it is linked to the document (or to its sales order) in "Linked objects" (llx_element_element), or
 *  - one of the lots shipped for the sales order was produced by this MO (llx_mrp_production, role "produced").
 *    This is the usual case for kits made through a BOM: the kit lot is produced by a MO, then shipped.
 */
class CustomerReturnMoFinder
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Column of llx_expeditiondet that points to the order line (renamed in Dolibarr 20).
	 *
	 * @return string
	 */
	public static function shipmentLineColumn()
	{
		return (defined('DOL_VERSION') && version_compare(DOL_VERSION, '20.0', '<')) ? 'fk_origin_line' : 'fk_elementdet';
	}

	/**
	 * Ids of the objects of type $type linked to ($element, $id), whatever the direction of the link.
	 *
	 * @param  string $element Element of the known object (commande, facture, shipping, inventory, mo...)
	 * @param  int    $id      Id of the known object
	 * @param  string $type    Element of the wanted objects
	 * @return int[]
	 */
	public function getLinkedIds($element, $id, $type)
	{
		$ids = array();
		$sql = "SELECT fk_target as id FROM ".MAIN_DB_PREFIX."element_element";
		$sql .= " WHERE sourcetype = '".$this->db->escape($element)."' AND fk_source = ".((int) $id);
		$sql .= " AND targettype = '".$this->db->escape($type)."'";
		$sql .= " UNION SELECT fk_source as id FROM ".MAIN_DB_PREFIX."element_element";
		$sql .= " WHERE targettype = '".$this->db->escape($element)."' AND fk_target = ".((int) $id);
		$sql .= " AND sourcetype = '".$this->db->escape($type)."'";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$ids[(int) $obj->id] = (int) $obj->id;
			}
			$this->db->free($resql);
		} else {
			$this->error = $this->db->lasterror();
		}
		return array_values($ids);
	}

	/**
	 * Sales orders behind a document.
	 *
	 * @param  string $element commande, facture or shipping
	 * @param  int    $id      Id of the document
	 * @return int[]
	 */
	public function getOrderIds($element, $id)
	{
		if ($element === 'commande') {
			return array((int) $id);
		}
		$orders = $this->getLinkedIds($element, $id, 'commande');
		if ($element === 'facture') {
			// Credit note: also the orders of the invoice it corrects
			$sql = "SELECT fk_facture_source FROM ".MAIN_DB_PREFIX."facture WHERE rowid = ".((int) $id);
			$resql = $this->db->query($sql);
			if ($resql && ($obj = $this->db->fetch_object($resql)) && $obj->fk_facture_source > 0) {
				$orders = array_merge($orders, $this->getLinkedIds('facture', (int) $obj->fk_facture_source, 'commande'));
			}
		}
		return array_values(array_unique(array_map('intval', $orders)));
	}

	/**
	 * Shipments (validated or closed) behind a document.
	 *
	 * @param  string $element commande, facture or shipping
	 * @param  int    $id      Id of the document
	 * @return int[]
	 */
	public function getShipmentIds($element, $id)
	{
		if ($element === 'shipping') {
			return array((int) $id);
		}
		$ids = array();
		foreach ($this->getOrderIds($element, $id) as $orderid) {
			$ids = array_merge($ids, $this->getLinkedIds('commande', $orderid, 'shipping'));
		}
		if (empty($ids)) {
			return array();
		}
		$valid = array();
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."expedition WHERE rowid IN (".implode(',', array_map('intval', $ids)).") AND fk_statut > 0";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$valid[] = (int) $obj->rowid;
			}
		}
		return $valid;
	}

	/**
	 * Quantities shipped, per product and per lot ('' when the product has no lot).
	 *
	 * @param  int[] $shipmentIds Shipments
	 * @return array<int,array<string,float>> fk_product => batch => qty
	 */
	public function getShippedQuantities(array $shipmentIds)
	{
		$res = array();
		if (empty($shipmentIds)) {
			return $res;
		}
		$col = self::shipmentLineColumn();
		$in = implode(',', array_map('intval', $shipmentIds));

		// Lines with lots
		$sql = "SELECT cd.fk_product, edb.batch, SUM(edb.qty) as qty";
		$sql .= " FROM ".MAIN_DB_PREFIX."expeditiondet as ed";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."commandedet as cd ON cd.rowid = ed.".$col;
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."expeditiondet_batch as edb ON edb.fk_expeditiondet = ed.rowid";
		$sql .= " WHERE ed.fk_expedition IN (".$in.") AND cd.fk_product > 0";
		$sql .= " GROUP BY cd.fk_product, edb.batch";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$res[(int) $obj->fk_product][(string) $obj->batch] = (float) $obj->qty;
			}
		} else {
			$this->error = $this->db->lasterror();
		}

		// Lines without lot
		$sql = "SELECT cd.fk_product, SUM(ed.qty) as qty";
		$sql .= " FROM ".MAIN_DB_PREFIX."expeditiondet as ed";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."commandedet as cd ON cd.rowid = ed.".$col;
		$sql .= " WHERE ed.fk_expedition IN (".$in.") AND cd.fk_product > 0";
		$sql .= " AND NOT EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."expeditiondet_batch as edb WHERE edb.fk_expeditiondet = ed.rowid)";
		$sql .= " GROUP BY cd.fk_product";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				if (!isset($res[(int) $obj->fk_product][''])) {
					$res[(int) $obj->fk_product][''] = 0;
				}
				$res[(int) $obj->fk_product][''] += (float) $obj->qty;
			}
		} else {
			$this->error = $this->db->lasterror();
		}

		return $res;
	}

	/**
	 * Production of the given lots: which MO produced how much of each (product, lot).
	 *
	 * @param  array<int,array<string,float>> $shipped fk_product => batch => qty
	 * @return array<int,array<string,array<int,float>>> fk_product => batch => fk_mo => qty produced
	 */
	public function getProducersOfLots(array $shipped)
	{
		$res = array();
		$conds = array();
		foreach ($shipped as $fk_product => $batches) {
			foreach ($batches as $batch => $qty) {
				if ($batch !== '') {
					$conds[] = "(mp.fk_product = ".((int) $fk_product)." AND mp.batch = '".$this->db->escape($batch)."')";
				}
			}
		}
		if (empty($conds)) {
			return $res;
		}
		$sql = "SELECT mp.fk_mo, mp.fk_product, mp.batch, SUM(mp.qty) as qty";
		$sql .= " FROM ".MAIN_DB_PREFIX."mrp_production as mp";
		$sql .= " INNER JOIN ".MAIN_DB_PREFIX."mrp_mo as m ON m.rowid = mp.fk_mo";
		$sql .= " WHERE mp.role = 'produced' AND m.entity IN (".getEntity('mo').")";
		$sql .= " AND (".implode(' OR ', $conds).")";
		$sql .= " GROUP BY mp.fk_mo, mp.fk_product, mp.batch";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$res[(int) $obj->fk_product][(string) $obj->batch][(int) $obj->fk_mo] = (float) $obj->qty;
			}
		} else {
			$this->error = $this->db->lasterror();
		}
		return $res;
	}

	/**
	 * Share of each MO that went to the document, from the shipped lots.
	 * Pure function (no database).
	 *
	 * Example: MO-1 produced 10 kits of lot L1, 4 kits of L1 were shipped -> MO-1 => 0.4
	 * When a lot was produced by several MOs, the shipped quantity is split proportionally.
	 *
	 * @param  array<int,array<string,float>>             $shipped   fk_product => batch => qty shipped
	 * @param  array<int,array<string,array<int,float>>>  $producers fk_product => batch => fk_mo => qty produced
	 * @param  array<int,float>                           $moProduced fk_mo => total qty produced by the MO (all lots)
	 * @return array<int,float> fk_mo => share (0..1)
	 */
	public static function computeMoShares(array $shipped, array $producers, array $moProduced)
	{
		$shares = array();
		foreach ($producers as $fk_product => $batches) {
			foreach ($batches as $batch => $mos) {
				$qtyShipped = isset($shipped[$fk_product][$batch]) ? (float) $shipped[$fk_product][$batch] : 0;
				$totalLot = array_sum($mos);
				if ($qtyShipped <= 0 || $totalLot <= 0) {
					continue;
				}
				foreach ($mos as $fk_mo => $qtyMoLot) {
					$totalMo = !empty($moProduced[$fk_mo]) ? (float) $moProduced[$fk_mo] : (float) $qtyMoLot;
					if ($totalMo <= 0) {
						continue;
					}
					$shippedFromMo = $qtyShipped * $qtyMoLot / $totalLot;
					if (!isset($shares[$fk_mo])) {
						$shares[$fk_mo] = 0;
					}
					$shares[$fk_mo] += $shippedFromMo / $totalMo;
				}
			}
		}
		foreach ($shares as $k => $v) {
			$shares[$k] = min(1, $v);
		}
		return $shares;
	}

	/**
	 * All the MOs related to a document, with how they are related.
	 *
	 * @param  string $element commande, facture or shipping
	 * @param  int    $id      Id of the document
	 * @return array<int,array{linked:bool,lots:array<int,string>,share:float|null}> fk_mo => info
	 */
	public function findMos($element, $id)
	{
		$mos = array();

		// 1. Linked objects (on the document itself and on its orders)
		$sources = array(array($element, (int) $id));
		foreach ($this->getOrderIds($element, $id) as $orderid) {
			if (!($element === 'commande' && $orderid == $id)) {
				$sources[] = array('commande', $orderid);
			}
		}
		foreach ($sources as $src) {
			foreach ($this->getLinkedIds($src[0], $src[1], 'mo') as $fk_mo) {
				$mos[$fk_mo] = array('linked' => true, 'lots' => array(), 'share' => null);
			}
		}

		// 2. Lots shipped that were produced by a MO
		$shipped = $this->getShippedQuantities($this->getShipmentIds($element, $id));
		$producers = $this->getProducersOfLots($shipped);
		$moProduced = array();
		foreach ($producers as $fk_product => $batches) {
			foreach ($batches as $batch => $list) {
				foreach ($list as $fk_mo => $qty) {
					if (!isset($mos[$fk_mo])) {
						$mos[$fk_mo] = array('linked' => false, 'lots' => array(), 'share' => null);
					}
					$mos[$fk_mo]['lots'][] = $batch;
					$moProduced[$fk_mo] = 0;
				}
			}
		}
		if (!empty($moProduced)) {
			$sql = "SELECT fk_mo, SUM(qty) as qty FROM ".MAIN_DB_PREFIX."mrp_production";
			$sql .= " WHERE role = 'produced' AND fk_mo IN (".implode(',', array_keys($moProduced)).") GROUP BY fk_mo";
			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$moProduced[(int) $obj->fk_mo] = (float) $obj->qty;
				}
			}
			foreach (self::computeMoShares($shipped, $producers, $moProduced) as $fk_mo => $share) {
				$mos[$fk_mo]['share'] = $share;
			}
		}

		ksort($mos);
		return $mos;
	}

	/**
	 * Components delivered with a sales order: products shipped without MO + components consumed by the MOs,
	 * prorated by the share of each MO that was shipped. Products made by a MO (kits) are replaced by their components.
	 *
	 * @param  int $orderid Sales order
	 * @return array<int,float> fk_product => qty delivered
	 */
	public function getDeliveredComponents($orderid)
	{
		$shipped = $this->getShippedQuantities($this->getShipmentIds('commande', $orderid));
		$producers = $this->getProducersOfLots($shipped);
		$mos = $this->findMos('commande', $orderid);

		$delivered = array();
		foreach ($shipped as $fk_product => $batches) {
			foreach ($batches as $batch => $qty) {
				if (!empty($producers[$fk_product][$batch])) {
					continue; // made by a MO: counted through its components
				}
				$delivered[$fk_product] = (isset($delivered[$fk_product]) ? $delivered[$fk_product] : 0) + $qty;
			}
		}

		$shares = array();
		foreach ($mos as $fk_mo => $info) {
			if ($info['share'] !== null) {
				$shares[$fk_mo] = $info['share'];
			}
		}
		if (!empty($shares)) {
			$sql = "SELECT fk_mo, fk_product, SUM(qty) as qty FROM ".MAIN_DB_PREFIX."mrp_production";
			$sql .= " WHERE role = 'consumed' AND fk_mo IN (".implode(',', array_map('intval', array_keys($shares))).")";
			$sql .= " GROUP BY fk_mo, fk_product";
			$resql = $this->db->query($sql);
			if ($resql) {
				while ($obj = $this->db->fetch_object($resql)) {
					$p = (int) $obj->fk_product;
					$delivered[$p] = (isset($delivered[$p]) ? $delivered[$p] : 0) + (float) $obj->qty * $shares[(int) $obj->fk_mo];
				}
			}
		}

		return $delivered;
	}
}
