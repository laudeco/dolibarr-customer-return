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


// ---- New widget types
$mk = function ($type, array $opts = array(), $x = '', $y = '') use ($db) {
	$w = new DashWidget($db);
	$w->type = $type; $w->options = $opts; $w->x_column = $x; $w->y_column = $y;
	return $w;
};
$res = function (array $cols, array $rows) { return array('columns' => $cols, 'rows' => $rows, 'truncated' => false, 'error' => ''); };

check('type groups cover 16 types', count(DashWidget::getTypes()) === 16);

$p = $mk('kpi', array('thr_warn' => '100', 'thr_crit' => '50', 'unit' => 'EUR'))->buildPayload($res(array('ca', 'ca_url'), array(array('120.5', '/x'))));
check('kpi value/status/url/unit', $p['value'] === 120.5 && $p['status'] === 'ok' && $p['url'] === '/dolibarr/x' && $p['unit'] === 'EUR', json_encode($p));
check('kpi warn', $mk('kpi', array('thr_warn' => '100', 'thr_crit' => '50'))->buildPayload($res(array('a'), array(array('70'))))['status'] === 'warn');
check('kpi crit', $mk('kpi', array('thr_warn' => '100', 'thr_crit' => '50'))->buildPayload($res(array('a'), array(array('10'))))['status'] === 'crit');
check('kpi lower is better', $mk('kpi', array('thr_dir' => 'lower', 'thr_warn' => '5', 'thr_crit' => '10'))->buildPayload($res(array('a'), array(array('12'))))['status'] === 'crit');
check('kpi no thresholds => neutral', $mk('kpi')->buildPayload($res(array('a'), array(array('12'))))['status'] === '');
check('kpi no row => null', $mk('kpi')->buildPayload($res(array('a'), array()))['value'] === null);

$p = $mk('kpi_trend')->buildPayload($res(array('cur', 'prev'), array(array('150', '100'))));
check('trend +50%', abs($p['delta'] - 50) < 1e-9 && $p['status'] === 'ok');
check('trend previous 0', $mk('kpi_trend')->buildPayload($res(array('c', 'p'), array(array('5', '0'))))['delta'] === null);
check('trend lower better', $mk('kpi_trend', array('thr_dir' => 'lower'))->buildPayload($res(array('c', 'p'), array(array('150', '100'))))['status'] === 'crit');

$p = $mk('gauge', array('thr_warn' => '80', 'thr_crit' => '50'))->buildPayload($res(array('v', 't'), array(array('40', '100'))));
check('gauge pct + crit', $p['pct'] == 40 && $p['status'] === 'crit' && $p['target'] === 100.0);
$p = $mk('gauge', array('target' => '200'))->buildPayload($res(array('v'), array(array('50'))));
check('gauge fixed target', $p['pct'] == 25 && $p['target'] === 200.0);

$p = $mk('counters')->buildPayload($res(array('open', 'open_url', 'late'), array(array('4', '/o', '2'))));
check('counters', count($p['items']) === 2 && $p['items'][0]['label'] === 'open' && $p['items'][0]['url'] === '/dolibarr/o' && $p['items'][1]['value'] === 2.0, json_encode($p));

$p = $mk('topn')->buildPayload($res(array('customer', 'customer_url', 'total'), array(array('A', '/a', '30'), array('B', '', '10'))));
check('topn', $p['max'] === 30.0 && $p['items'][0]['url'] === '/dolibarr/a' && $p['items'][1]['value'] === 10.0, json_encode($p));

$p = $mk('pivot')->buildPayload($res(array('cust', 'month', 'amount'), array(array('A', '01', '10'), array('A', '02', '5'), array('B', '01', '7'), array('A', '01', '1'))));
check('pivot sums + totals', $p['columns'] === array('01', '02') && $p['rows'][0]['cells'] === array(11.0, 5.0) && $p['rows'][1]['cells'] === array(7.0, null) && $p['totals'] === array(18.0, 5.0) && $p['grand'] == 23, json_encode($p));

$p = $mk('table', array('rules' => array(array('col' => 'total', 'op' => 'gt', 'val' => '10', 'color' => 'red')), 'searchable' => 0))->buildPayload($res(array('a', 'total'), array(array('x', '12'))));
check('table options', $p['searchable'] === 0 && $p['sortable'] === 1 && $p['rules'][0]['color'] === 'red');

$p = $mk('hbar', array(), 'm', 'a')->buildPayload($res(array('m', 'a'), array(array('x', '3'))));
check('hbar/stacked/area share chart payload', $p['labels'] === array('x') && $p['datasets'][0]['data'] === array(3.0));
$p = $mk('doughnut', array(), 'm', 'a,b')->buildPayload($res(array('m', 'a', 'b'), array(array('x', '3', '4'))));
check('doughnut single series', count($p['datasets']) === 1);

$w = $mk('shortcuts', array('links' => array(array('label' => 'New order', 'url' => '/commande/card.php?action=create'), array('label' => 'Bad', 'url' => 'javascript:alert(1)'))));
$p = $w->buildShortcutsPayload();
check('shortcuts filtered', count($p['links']) === 1 && $p['links'][0]['url'] === '/dolibarr/commande/card.php?action=create' && !$w->needsQuery());

$p = $mk('refresh_probe', array('refresh' => 30))->buildPayload($res(array('a'), array()));
check('refresh in payload / bad type error', isset($p['ok']) && $p['ok'] === false);
$p = $mk('kpi', array('refresh' => 30))->buildPayload($res(array('a'), array(array('1'))));
check('refresh in payload', $p['refresh'] === 30);

// Column checks of new types
check('kpi needs a column', count(DashWidgetExecutor::checkColumns('kpi', array())) === 1);
check('trend needs 2', count(DashWidgetExecutor::checkColumns('kpi_trend', array('a'))) === 1 && DashWidgetExecutor::checkColumns('kpi_trend', array('a', 'b')) === array());
check('topn 2 cols (+url)', DashWidgetExecutor::checkColumns('topn', array('a', 'a_url', 'b')) === array() && count(DashWidgetExecutor::checkColumns('topn', array('a', 'b', 'c'))) === 1);
check('pivot 3 cols', DashWidgetExecutor::checkColumns('pivot', array('a', 'b', 'c')) === array() && count(DashWidgetExecutor::checkColumns('pivot', array('a', 'b'))) === 1);
check('stacked needs x/y', count(DashWidgetExecutor::checkColumns('stacked', array('a', 'b'), '', array())) === 2);

echo $fail ? "\n$fail FAILED\n" : "\nAll tests passed\n";
exit($fail ? 1 : 0);
