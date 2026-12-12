<?php
/**
 * Standalone tests of the pure logic (no Dolibarr, no database needed):
 *   php test/run_tests.php
 */
define('MAIN_DB_PREFIX', 'llx_');
define('DOL_URL_ROOT', '/dolibarr');
if (!defined('LOG_WARNING')) { define('LOG_WARNING', 4); }

function dol_syslog($m, $l = 0) {}
function dol_include_once($p) { require_once __DIR__.'/..'.preg_replace('#^/dashwidgets#', '', $p); return true; }
function getEntity($e) { return '1'; }
function dashwidgetsIsModEnabled_stub() {}

class FakeLangs { public function trans($k, $a = '') { return $a !== '' ? "$k($a)" : $k; } public function load($f) {} }
class FakeDb { public $type = 'mysqli'; public function escape($s) { return addslashes($s); } }
$langs = new FakeLangs();
$conf = (object) array('entity' => 1);
$user = (object) array('id' => 7);
$db = new FakeDb();

require __DIR__.'/../lib/dashwidgets.lib.php';
require __DIR__.'/../class/dashwidgetregistry.class.php';
require __DIR__.'/../class/dashwidgetquerybuilder.class.php';
require __DIR__.'/../class/dashwidgetexecutor.class.php';

$fail = 0;
function check($name, $cond, $info = '') { global $fail; echo ($cond ? 'ok   ' : 'FAIL ').$name.($cond ? '' : "  $info")."\n"; if (!$cond) $fail++; }
function throws($fn) { try { $fn(); } catch (InvalidArgumentException $e) { return $e->getMessage(); } return false; }

$reg = new DashWidgetRegistry($db);
$qb = new DashWidgetQueryBuilder($db, $reg);

check('9 core types', count($reg->getTypes(false)) === 9, count($reg->getTypes(false)));

// Aggregate + group by + join on demand + link + entity + order + limit
$r = $qb->build(array(
	'datatype' => 'commande',
	'columns' => array(
		array('field' => 's.nom', 'alias' => 'Client', 'link' => 1),
		array('field' => 'c.total_ht', 'func' => 'sum', 'alias' => 'total'),
	),
	'filters' => array(array('field' => 'c.fk_statut', 'op' => 'in', 'value' => '1,2'), array('field' => 'c.date_commande', 'op' => 'lastdays', 'value' => '30')),
	'orderby' => 1, 'orderdir' => 'DESC', 'limit' => 10,
));
echo $r['sql']."\n";
check('join societe added', strpos($r['sql'], 'LEFT JOIN llx_societe AS s ON s.rowid = c.fk_soc') !== false);
check('no unused join', strpos($r['sql'], 'llx_user') === false && strpos($r['sql'], 'commandedet') === false);
check('group by name+url', strpos($r['sql'], 'GROUP BY s.nom, CONCAT(\'/societe/card.php?socid=\', CAST(s.rowid AS CHAR))') !== false);
check('columns incl url', $r['columns'] === array('client', 'client_url', 'total'), json_encode($r['columns']));
check('entity filter', strpos($r['sql'], 'c.entity IN (1)') !== false);
check('order+limit', strpos($r['sql'], 'ORDER BY `total` DESC LIMIT 10') !== false);
check('IN ints', strpos($r['sql'], 'c.fk_statut IN (1, 2)') !== false);

// Required join chain: product through lines
$r = $qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'pr.ref'), array('field' => '__count'))));
check('requires chain', strpos($r['sql'], 'JOIN llx_commandedet AS l') !== false && strpos($r['sql'], 'JOIN llx_product AS pr') !== false && strpos($r['sql'], 'COUNT(*) AS `nb`') !== false, $r['sql']);

// Date grouping
$r = $qb->build(array('datatype' => 'facture', 'columns' => array(array('field' => 'c.datef', 'transform' => 'month', 'alias' => 'mois'), array('field' => 'c.total_ht', 'func' => 'sum'))));
check('month transform', strpos($r['sql'], "DATE_FORMAT(c.datef, '%Y-%m') AS `mois`") !== false, $r['sql']);

// Injection attempts
check('unknown field refused', throws(function () use ($qb) { $qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'c.ref; DROP TABLE x')))); }) !== false);
check('bad int refused', throws(function () use ($qb) { $qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'c.ref')), 'filters' => array(array('field' => 'c.fk_statut', 'op' => 'eq', 'value' => '1 OR 1=1')))); }) !== false);
$r = $qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'c.ref')), 'filters' => array(array('field' => 'c.ref', 'op' => 'eq', 'value' => "x' OR '1'='1"))));
check('string escaped', strpos($r['sql'], "c.ref = 'x\\' OR \\'1\\'=\\'1'") !== false, $r['sql']);
check('alias sanitized', strpos($qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'c.ref', 'alias' => 'a`; DROP--'))))['sql'], 'AS `a_drop`') !== false);
check('sum on string refused', throws(function () use ($qb) { $qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'c.ref', 'func' => 'sum')))); }) !== false);
check('bad date refused', throws(function () use ($qb) { $qb->build(array('datatype' => 'commande', 'columns' => array(array('field' => 'c.ref')), 'filters' => array(array('field' => 'c.datec', 'op' => 'gt', 'value' => "2020' OR 1=1")))); }) !== false);

// Hook-provided type
$reg->addType('mymod_thing', array('label' => 'Thing', 'tables' => array('t' => array('table' => 'mymod_thing', 'main' => true)), 'fields' => array('t.rowid' => array('type' => 'int'), 't.name' => array())));
check('custom type', strpos($qb->build(array('datatype' => 'mymod_thing', 'columns' => array(array('field' => 't.name'))))['sql'], 'FROM llx_mymod_thing AS t') !== false);
check('invalid type rejected', $reg->addType('Bad Code', array()) === false);

// SQL mode validation
$ok = DashWidgetExecutor::prepare('SELECT nom, ref FROM llx_societe WHERE entity = __ENTITY__;');
check('prepare ok', $ok === 'SELECT nom, ref FROM llx_societe WHERE entity = 1', $ok);
foreach (array(
	'DELETE FROM llx_societe', 'SELECT 1; DROP TABLE x', 'SELECT 1 -- hi', 'SELECT * FROM x INTO OUTFILE "/tmp/a"',
	'SELECT SLEEP(10)', 'SELECT 1 /* c */', 'UPDATE x SET a=1', 'SELECT * FROM x FOR UPDATE', 'SELECT 1 # x',
) as $bad) {
	check('refused: '.$bad, throws(function () use ($bad) { DashWidgetExecutor::prepare($bad); }) !== false);
}
check('semicolon in string allowed', throws(function () { DashWidgetExecutor::prepare("SELECT 'a;b -- c' AS x"); }) === false);

// Column checks per widget type
check('list 1 col', DashWidgetExecutor::checkColumns('list', array('a')) === array());
check('list 2 cols with _url', DashWidgetExecutor::checkColumns('list', array('a', 'a_url')) === array());
check('list 2 cols w/o _url refused', count(DashWidgetExecutor::checkColumns('list', array('a', 'b'))) === 1);
check('list 3 cols refused', count(DashWidgetExecutor::checkColumns('list', array('a', 'a_url', 'c'))) === 1);
check('chart needs x/y', count(DashWidgetExecutor::checkColumns('bar', array('a', 'b'), '', array())) === 2);
check('chart ok', DashWidgetExecutor::checkColumns('line', array('a', 'b'), 'a', array('b')) === array());
check('chart unknown y', count(DashWidgetExecutor::checkColumns('pie', array('a', 'b'), 'a', array('z'))) === 1);

// URLs
check('url path prefixed', dashwidgetsSafeUrl('/product/card.php?id=3') === '/dolibarr/product/card.php?id=3');
check('url not doubled', dashwidgetsSafeUrl('/dolibarr/x') === '/dolibarr/x');
check('url http ok', dashwidgetsSafeUrl('https://a.b/c') === 'https://a.b/c');
check('javascript refused', dashwidgetsSafeUrl('javascript:alert(1)') === '');
check('data refused', dashwidgetsSafeUrl('data:text/html,x') === '' && dashwidgetsSafeUrl('//evil.com') === '');

// Payloads (DashWidget class needs a few more stubs)
function GETPOST() { return ''; }
require __DIR__.'/../class/dashwidget.class.php';
$w = new DashWidget($db);
$w->type = 'table';
$p = $w->buildPayload(array('columns' => array('ref', 'ref_url', 'total', 'orphan_url'), 'rows' => array(array('C1', '/commande/card.php?id=1', '10.5', null)), 'truncated' => false));
check('table: url col hidden + linked', $p['columns'] === array('ref', 'total', 'orphan_url') && $p['rows'][0][0]['u'] === '/dolibarr/commande/card.php?id=1' && !isset($p['rows'][0][1]['u']), json_encode($p));
$w->type = 'list';
$p = $w->buildPayload(array('columns' => array('x', 'x_url'), 'rows' => array(array('A', 'javascript:1'), array('B', '/b')), 'truncated' => false));
check('list payload', $p['items'][0]['url'] === '' && $p['items'][1]['url'] === '/dolibarr/b');
$w->type = 'bar'; $w->x_column = 'm'; $w->y_column = 'a,b';
$p = $w->buildPayload(array('columns' => array('m', 'a', 'b'), 'rows' => array(array('2026-01', '5', 'x'), array('2026-02', '7.5', '3')), 'truncated' => false));
check('bar payload', $p['labels'] === array('2026-01', '2026-02') && $p['datasets'][0]['data'] === array(5.0, 7.5) && $p['datasets'][1]['data'] === array(0, 3.0), json_encode($p));
$w->type = 'pie';
$p = $w->buildPayload(array('columns' => array('m', 'a', 'b'), 'rows' => array(array('x', '1', '2')), 'truncated' => false));
check('pie single dataset', count($p['datasets']) === 1);

echo $fail ? "\n$fail FAILED\n" : "\nAll tests passed\n";
exit($fail ? 1 : 0);
