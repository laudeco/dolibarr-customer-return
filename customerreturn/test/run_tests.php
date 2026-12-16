<?php
/**
 * Standalone tests (no Dolibarr needed): pure logic + the SQL of the finder on an in-memory SQLite
 * database holding the Dolibarr columns used by the module.
 *   php test/run_tests.php
 */
define('MAIN_DB_PREFIX', 'llx_');
define('DOL_VERSION', '22.0.0');

function getEntity($e) { return '1'; }
function dol_include_once($p) { require_once __DIR__.'/..'.preg_replace('#^/customerreturn#', '', $p); return true; }
function price2num($v, $m = '') { return round((float) $v, 2); }

/** Minimal DoliDB on top of PDO SQLite */
class FakeDb
{
	public $pdo;
	public function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
	public function query($sql) { return $this->pdo->query($sql); }
	public function fetch_object($st) { return $st->fetch(PDO::FETCH_OBJ); }
	public function free($st) { $st->closeCursor(); }
	public function escape($s) { return str_replace("'", "''", $s); }
	public function lasterror() { return implode(' ', $this->pdo->errorInfo()); }
}

require __DIR__.'/../class/customerreturnmofinder.class.php';
require __DIR__.'/../class/customerreturncreditnote.class.php';

$fail = 0;
function check($name, $cond, $info = '') { global $fail; echo ($cond ? 'ok   ' : 'FAIL ').$name.($cond ? '' : '  '.json_encode($info))."\n"; if (!$cond) { $fail++; } }
function near($a, $b) { return abs($a - $b) < 0.0001; }

// ---------- Pure functions ----------
$shares = CustomerReturnMoFinder::computeMoShares(
	array(10 => array('L1' => 4)),
	array(10 => array('L1' => array(1 => 10))),
	array(1 => 10)
);
check('share: 4 of 10 shipped', near($shares[1], 0.4), $shares);

$shares = CustomerReturnMoFinder::computeMoShares(
	array(10 => array('L1' => 6)),
	array(10 => array('L1' => array(1 => 5, 2 => 15))),
	array(1 => 5, 2 => 15)
);
check('share: lot made by 2 MOs split proportionally', near($shares[1], 0.3) && near($shares[2], 0.3), $shares);

$shares = CustomerReturnMoFinder::computeMoShares(array(10 => array('L1' => 50)), array(10 => array('L1' => array(1 => 10))), array(1 => 10));
check('share: capped at 100%', near($shares[1], 1), $shares);

$ret = CustomerReturnCreditNote::computeReturned(array(
	array('fk_product' => 30, 'batch' => 'A1', 'qty_stock' => 0, 'qty_view' => 2),
	array('fk_product' => 30, 'batch' => 'A2', 'qty_stock' => 1, 'qty_view' => 2.5),
	array('fk_product' => 31, 'batch' => '', 'qty_stock' => 0, 'qty_view' => 3),
	array('fk_product' => 32, 'batch' => '', 'qty_stock' => 0, 'qty_view' => null),
	array('fk_product' => 33, 'batch' => '', 'qty_stock' => 5, 'qty_view' => 4),
));
check('returned: delta per lot summed', near($ret[30]['qty'], 3.5) && near($ret[30]['batches']['A2'], 1.5), $ret);
check('returned: product without lot', near($ret[31]['qty'], 3) && empty($ret[31]['batches']), $ret);
check('returned: uncounted and negative lines ignored', !isset($ret[32]) && !isset($ret[33]), $ret);
check('batches text', CustomerReturnCreditNote::formatBatches(array('B' => 1, 'A' => 2.5)) === 'Lots : A (2.5), B (1)', CustomerReturnCreditNote::formatBatches(array('B' => 1, 'A' => 2.5)));

// ---------- SQL on SQLite ----------
$db = new FakeDb();
foreach (array(
	"CREATE TABLE llx_element_element (rowid INTEGER PRIMARY KEY, fk_source INT, sourcetype TEXT, fk_target INT, targettype TEXT)",
	"CREATE TABLE llx_facture (rowid INTEGER PRIMARY KEY, type INT, fk_statut INT, fk_facture_source INT, datef TEXT)",
	"CREATE TABLE llx_commande (rowid INTEGER PRIMARY KEY, ref TEXT, entity INT)",
	"CREATE TABLE llx_commandedet (rowid INTEGER PRIMARY KEY, fk_commande INT, fk_product INT, qty REAL)",
	"CREATE TABLE llx_expedition (rowid INTEGER PRIMARY KEY, fk_statut INT)",
	"CREATE TABLE llx_expeditiondet (rowid INTEGER PRIMARY KEY, fk_expedition INT, fk_elementdet INT, qty REAL)",
	"CREATE TABLE llx_expeditiondet_batch (rowid INTEGER PRIMARY KEY, fk_expeditiondet INT, batch TEXT, qty REAL)",
	"CREATE TABLE llx_mrp_mo (rowid INTEGER PRIMARY KEY, entity INT)",
	"CREATE TABLE llx_mrp_production (rowid INTEGER PRIMARY KEY, fk_mo INT, fk_product INT, batch TEXT, qty REAL, role TEXT)",
	"CREATE TABLE llx_inventorydet (rowid INTEGER PRIMARY KEY, fk_inventory INT, fk_product INT, batch TEXT, qty_stock REAL, qty_view REAL)",
	// Order 1 (CO1): kit 10 x4 + product 20 x2 sold alone
	"INSERT INTO llx_commande VALUES (1, 'CO1', 1)",
	"INSERT INTO llx_commandedet VALUES (11, 1, 10, 4), (12, 1, 20, 2)",
	// Shipment 5 validated, shipment 6 draft (ignored)
	"INSERT INTO llx_expedition VALUES (5, 1), (6, 0)",
	"INSERT INTO llx_element_element (fk_source, sourcetype, fk_target, targettype) VALUES (1, 'commande', 5, 'shipping'), (1, 'commande', 6, 'shipping')",
	"INSERT INTO llx_expeditiondet VALUES (51, 5, 11, 4), (52, 5, 12, 2), (61, 6, 11, 1)",
	"INSERT INTO llx_expeditiondet_batch VALUES (1, 51, 'L1', 4), (2, 61, 'L1', 1)",
	// MO 1 produced 10 kits lot L1, consumed 10 x A(30) lot A1 and 20 x B(31)
	"INSERT INTO llx_mrp_mo VALUES (1, 1), (2, 1), (3, 1)",
	"INSERT INTO llx_mrp_production (fk_mo, fk_product, batch, qty, role) VALUES (1, 10, 'L1', 10, 'produced'), (1, 30, 'A1', 10, 'consumed'), (1, 31, NULL, 20, 'consumed'), (1, 30, NULL, 10, 'toconsume')",
	// MO 2 produced another lot (not shipped), MO 3 linked by hand to the order
	"INSERT INTO llx_mrp_production (fk_mo, fk_product, batch, qty, role) VALUES (2, 10, 'L2', 5, 'produced')",
	"INSERT INTO llx_element_element (fk_source, sourcetype, fk_target, targettype) VALUES (3, 'mo', 1, 'commande')",
	// Invoice 7 for the order, credit note 8 on invoice 7 (not linked to the order)
	"INSERT INTO llx_facture VALUES (7, 0, 1, NULL, '2026-12-01'), (8, 2, 0, 7, '2026-12-10')",
	"INSERT INTO llx_element_element (fk_source, sourcetype, fk_target, targettype) VALUES (1, 'commande', 7, 'facture')",
	// Return inventory 9, label = CO1
	"INSERT INTO llx_inventorydet (fk_inventory, fk_product, batch, qty_stock, qty_view) VALUES (9, 30, 'A1', 0, 2), (9, 31, '', 0, 3)",
) as $sql) {
	$db->pdo->exec($sql);
}

$finder = new CustomerReturnMoFinder($db);
check('order of credit note through its source invoice', $finder->getOrderIds('facture', 8) === array(1), $finder->getOrderIds('facture', 8));
check('only validated shipments', $finder->getShipmentIds('commande', 1) === array(5), $finder->getShipmentIds('commande', 1));

$shipped = $finder->getShippedQuantities(array(5));
check('shipped per product and lot', near($shipped[10]['L1'], 4) && near($shipped[20][''], 2), $shipped);

$mos = $finder->findMos('commande', 1);
check('MOs: linked one + producer of shipped lot, not the other', array_keys($mos) === array(1, 3), array_keys($mos));
check('MO 1 found by lot, share 40%', !$mos[1]['linked'] && $mos[1]['lots'] === array('L1') && near($mos[1]['share'], 0.4), $mos[1]);
check('MO 3 found by link', $mos[3]['linked'] && $mos[3]['share'] === null, $mos[3]);
check('MOs also on the credit note', array_keys($finder->findMos('facture', 8)) === array(1, 3));

$delivered = $finder->getDeliveredComponents(1);
ksort($delivered);
check('delivered components: kit replaced by prorated components', near($delivered[30], 4) && near($delivered[31], 8) && near($delivered[20], 2) && !isset($delivered[10]), $delivered);

$cn = new CustomerReturnCreditNote($db);
$inv = (object) array('id' => 9, 'title' => 'CO1');
check('order found from inventory label', $cn->findOrderId($inv) === 1);
check('link inventory to order', $cn->linkInventoryToOrder($inv, 1) > 0 && $finder->getLinkedIds('inventory', 9, 'commande') === array(1));
check('link is not duplicated', $cn->linkInventoryToOrder($inv, 1) > 0 && count($finder->getLinkedIds('commande', 1, 'inventory')) === 1);
check('source invoice of the order', $cn->findSourceInvoiceId(1) === 7);
$ret = CustomerReturnCreditNote::computeReturned($cn->fetchInventoryRows(9));
check('returned from inventory rows', near($ret[30]['qty'], 2) && near($ret[31]['qty'], 3), $ret);
check('no credit note yet', $cn->getCreditNoteIds(9) === array());
$db->pdo->exec("INSERT INTO llx_element_element (fk_source, sourcetype, fk_target, targettype) VALUES (8, 'facture', 9, 'inventory')");
check('credit note found for inventory', $cn->getCreditNoteIds(9) === array(8));

echo $fail ? "\n$fail test(s) FAILED\n" : "\nAll tests passed\n";
exit($fail ? 1 : 0);
