<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    ajax/admin_preview.php
 * \brief   Admin only: build + test the query of the widget form (columns, 20 first rows, validation errors).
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

$langs->loadLangs(array('dashwidgets@dashwidgets'));

header('Content-Type: application/json; charset=UTF-8');

if (empty($user->admin)) {
	http_response_code(403);
	echo json_encode(array('errors' => array($langs->trans('NotEnoughPermissions'))));
	exit;
}

$widget = new DashWidget($db);
$widget->setFromRequest();
$r = $widget->inspect();

$rows = array();
foreach ($r['rows'] as $row) {
	$rows[] = array_map(function ($v) {
		return $v === null ? '' : (string) $v;
	}, $row);
}

$flags = JSON_PARTIAL_OUTPUT_ON_ERROR;
if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
	$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
}
echo json_encode(array(
	'errors' => $r['errors'],
	'columns' => $r['columns'],
	'rows' => $rows,
	'sql' => $r['stored'],
), $flags);
$db->close();
