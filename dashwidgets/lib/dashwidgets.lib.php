<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    lib/dashwidgets.lib.php
 * \brief   Helpers of the DashWidgets module
 */

/**
 * Tabs of the admin pages
 *
 * @return array Tabs definition
 */
function dashwidgetsAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load('dashwidgets@dashwidgets');

	$h = 0;
	$head = array();

	$head[$h][0] = dol_buildpath('/dashwidgets/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('DashWidgetsWidgets');
	$head[$h][2] = 'widgets';
	$h++;

	complete_head_from_modules($conf, $langs, null, $head, $h, 'dashwidgets@dashwidgets');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'dashwidgets@dashwidgets', 'remove');

	return $head;
}

/**
 * Can the user see the widgets on the dashboard ?
 *
 * @param  User $user User
 * @return bool
 */
function dashwidgetsUserCanRead($user)
{
	if (!empty($user->admin)) {
		return true;
	}
	if (method_exists($user, 'hasRight')) {
		return (bool) $user->hasRight('dashwidgets', 'read');
	}
	return !empty($user->rights->dashwidgets->read);
}

/**
 * Is a Dolibarr module enabled ? (compatible with old and recent versions)
 *
 * @param  string $module Module name (e.g. 'commande')
 * @return bool
 */
function dashwidgetsIsModEnabled($module)
{
	global $conf;

	if ($module === '' || $module === null) {
		return true;
	}
	if (function_exists('isModEnabled')) {
		return (bool) isModEnabled($module);
	}
	return !empty($conf->$module->enabled);
}

/**
 * Make a URL returned by a widget query safe: only http(s) URLs or paths relative to Dolibarr root.
 *
 * @param  mixed  $url Raw value
 * @return string      Safe URL or ''
 */
function dashwidgetsSafeUrl($url)
{
	$url = trim((string) $url);
	if ($url === '') {
		return '';
	}
	if (preg_match('#^https?://#i', $url)) {
		return $url;
	}
	if (strpos($url, '//') === 0 || preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url)) {
		return '';	// protocol-relative, javascript:, data:, ...
	}
	$root = defined('DOL_URL_ROOT') ? DOL_URL_ROOT : '';
	if ($root !== '' && strpos($url, $root.'/') === 0) {
		return $url;
	}
	return $root.'/'.ltrim($url, '/');
}
