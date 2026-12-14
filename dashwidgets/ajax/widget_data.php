<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    ajax/widget_data.php
 * \brief   JSON data of one widget (called asynchronously by the dashboard).
 */
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}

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
if (!$res && file_exists('../../main.inc.php')) {
	$res = @include '../../main.inc.php';
}
if (!$res && file_exists('../../../main.inc.php')) {
	$res = @include '../../../main.inc.php';
}
if (!$res) {
	die('Include of main fails');
}

require_once __DIR__.'/../class/dashwidget.class.php';

/**
 * Output JSON and stop
 *
 * @param array $data   Data
 * @param int   $status HTTP status
 * @return void
 */
function dashwidgetsJson(array $data, $status = 200)
{
	global $db;
	http_response_code($status);
	header('Content-Type: application/json; charset=UTF-8');
	$flags = JSON_PARTIAL_OUTPUT_ON_ERROR;
	if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
		$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
	}
	echo json_encode($data, $flags);
	if (is_object($db)) {
		$db->close();
	}
	exit;
}

$langs->loadLangs(array('dashwidgets@dashwidgets'));

if (!dashwidgetsUserCanRead($user)) {
	dashwidgetsJson(array('ok' => false, 'error' => $langs->trans('NotEnoughPermissions')), 403);
}

$id = GETPOST('id', 'int');
$widget = new DashWidget($db);
if ($widget->fetch($id) <= 0 || !$widget->active) {
	dashwidgetsJson(array('ok' => false, 'error' => $langs->trans('DashWidgetNotFound')), 404);
}

if (!$widget->needsQuery()) {
	dashwidgetsJson($widget->buildShortcutsPayload());
}

try {
	$sql = $widget->getRuntimeSql();
} catch (InvalidArgumentException $e) {
	dashwidgetsJson(array('ok' => false, 'error' => !empty($user->admin) ? $e->getMessage() : $langs->trans('DashWidgetLoadError')), 500);
}

$result = DashWidgetExecutor::run($db, $sql, $widget->max_rows);
if ($result['error'] !== '') {
	dol_syslog('dashwidgets widget '.$widget->id.': '.$result['error'], LOG_ERR);
	dashwidgetsJson(array('ok' => false, 'error' => !empty($user->admin) ? $result['error'] : $langs->trans('DashWidgetLoadError')), 500);
}

$payload = $widget->buildPayload($result);
dashwidgetsJson($payload, !empty($payload['ok']) ? 200 : 500);
