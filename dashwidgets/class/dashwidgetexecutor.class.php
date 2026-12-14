<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    class/dashwidgetexecutor.class.php
 * \brief   Validation and execution of the SQL queries of the widgets, column checks per widget type.
 *
 * The SQL mode is reserved to administrators (who configure it), but the query is still restricted to
 * a single read-only SELECT, and re-validated each time it is executed.
 */
class DashWidgetExecutor
{
	/**
	 * Replace the "llx_" prefix and the substitution variables, and validate the query.
	 *
	 * Supported variables: __ENTITY__ (current entity), __USER_ID__ (current user id).
	 *
	 * @param  string $sql Raw query written by the administrator
	 * @return string      Executable query
	 * @throws InvalidArgumentException If the query is not an acceptable single SELECT
	 */
	public static function prepare($sql)
	{
		global $conf, $user, $langs;

		$sql = trim((string) $sql);
		$sql = rtrim($sql, "; \t\r\n");
		if ($sql === '') {
			throw new InvalidArgumentException($langs->trans('DashWidgetErrEmptyQuery'));
		}

		// Remove string literals and quoted identifiers before looking for forbidden syntax
		$stripped = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $sql);
		$stripped = preg_replace('/"(?:[^"\\\\]|\\\\.|"")*"/s', '""', $stripped);
		$stripped = preg_replace('/`[^`]*`/', '``', $stripped);

		if (!preg_match('/^\s*\(*\s*(select|with)\b/i', $stripped)) {
			throw new InvalidArgumentException($langs->trans('DashWidgetErrOnlySelect'));
		}
		if (strpos($stripped, ';') !== false) {
			throw new InvalidArgumentException($langs->trans('DashWidgetErrSingleStatement'));
		}
		if (preg_match('/(--|#|\/\*)/', $stripped)) {
			throw new InvalidArgumentException($langs->trans('DashWidgetErrNoComments'));
		}
		if (preg_match('/\b(into|load_file|sleep|benchmark|get_lock|release_lock|pg_sleep|pg_read_file|lo_import|dblink|procedure|for\s+update|lock\s+in\s+share)\b/i', $stripped, $m)) {
			throw new InvalidArgumentException($langs->trans('DashWidgetErrForbiddenKeyword', strtoupper($m[1])));
		}

		$entity = (int) (isset($conf->entity) ? $conf->entity : 1);
		$userId = (int) (isset($user->id) ? $user->id : 0);
		$sql = str_replace(array('__ENTITY__', '__USER_ID__'), array((string) $entity, (string) $userId), $sql);

		$prefix = defined('MAIN_DB_PREFIX') ? MAIN_DB_PREFIX : 'llx_';
		if ($prefix !== 'llx_') {
			$sql = preg_replace('/\bllx_/', $prefix, $sql);
		}

		return $sql;
	}

	/**
	 * Execute a query and return columns and rows.
	 *
	 * @param  DoliDB $db      Database handler
	 * @param  string $sql     Executable SELECT (already prepared)
	 * @param  int    $maxRows Maximum number of rows returned
	 * @return array           array('columns' => string[], 'rows' => array[], 'error' => string, 'truncated' => bool)
	 */
	public static function run($db, $sql, $maxRows = 100)
	{
		$result = array('columns' => array(), 'rows' => array(), 'error' => '', 'truncated' => false);
		$maxRows = max(1, min(10000, (int) $maxRows));

		$sql = rtrim(trim($sql), "; \t\r\n");
		if (!preg_match('/\blimit\s+\d+(\s*(,|offset)\s*\d+)?\s*$/i', $sql)) {
			$sql .= ' LIMIT '.($maxRows + 1);
		}

		$resql = $db->query($sql);
		if (!$resql) {
			$result['error'] = $db->lasterror();
			return $result;
		}

		$result['columns'] = self::getColumns($db, $resql);
		while ($row = $db->fetch_row($resql)) {
			if (count($result['rows']) >= $maxRows) {
				$result['truncated'] = true;
				break;
			}
			$result['rows'][] = $row;
		}
		$db->free($resql);

		return $result;
	}

	/**
	 * Column names of a result set (also works when there is no row)
	 *
	 * @param  DoliDB $db     Database handler
	 * @param  mixed  $resql  Result set
	 * @return string[]
	 */
	protected static function getColumns($db, $resql)
	{
		$cols = array();
		if ($resql instanceof mysqli_result) {
			foreach ($resql->fetch_fields() as $field) {
				$cols[] = $field->name;
			}
		} elseif (function_exists('pg_num_fields') && isset($db->type) && $db->type === 'pgsql') {
			$n = pg_num_fields($resql);
			for ($i = 0; $i < $n; $i++) {
				$cols[] = pg_field_name($resql, $i);
			}
		}
		return $cols;
	}

	/**
	 * Check that the columns returned by a query match the widget type.
	 *
	 * @param  string   $type    Widget type (bar, line, pie, list, table)
	 * @param  string[] $columns Columns returned by the query
	 * @param  string   $x       Column of the X axis (charts)
	 * @param  string[] $ys      Columns of the Y axis (charts)
	 * @return string[]          Error messages (empty if valid)
	 */
	public static function checkColumns($type, array $columns, $x = '', array $ys = array())
	{
		global $langs;
		$errors = array();

		if (!$columns) {
			return array($langs->trans('DashWidgetErrNoResultColumns'));
		}

		$plain = self::plainColumns($columns);

		switch ($type) {
			case 'list':
				$ok = (count($columns) === 1)
					|| (count($columns) === 2 && self::isUrlColumn($columns[1]));
				if (!$ok) {
					$errors[] = $langs->trans('DashWidgetErrListColumns');
				}
				break;

			case 'bar':
			case 'hbar':
			case 'stacked':
			case 'line':
			case 'area':
			case 'pie':
			case 'doughnut':
				if ($x === '' || !in_array($x, $columns, true)) {
					$errors[] = $langs->trans('DashWidgetErrXColumn');
				}
				if (!$ys) {
					$errors[] = $langs->trans('DashWidgetErrYColumn');
				}
				foreach ($ys as $y) {
					if (!in_array($y, $columns, true)) {
						$errors[] = $langs->trans('DashWidgetErrYColumnUnknown', $y);
					}
				}
				break;

			case 'kpi':
			case 'gauge':
			case 'counters':
				// kpi / gauge: 1st column = value (gauge: optional 2nd = target). counters: one counter per column.
				if (!$plain) {
					$errors[] = $langs->trans('DashWidgetErrNoResultColumns');
				}
				break;

			case 'kpi_trend':
				if (count($plain) < 2) {
					$errors[] = $langs->trans('DashWidgetErrTrendColumns');
				}
				break;

			case 'topn':
				if (count($plain) !== 2) {
					$errors[] = $langs->trans('DashWidgetErrTopNColumns');
				}
				break;

			case 'pivot':
				if (count($plain) !== 3) {
					$errors[] = $langs->trans('DashWidgetErrPivotColumns');
				}
				break;

			case 'table':
				break;

			default:
				$errors[] = $langs->trans('DashWidgetErrBadType');
		}

		return $errors;
	}

	/**
	 * Is it a "link" column (name ends with _url) ?
	 *
	 * @param  string $name Column name
	 * @return bool
	 */
	public static function isUrlColumn($name)
	{
		return strlen($name) > 4 && substr($name, -4) === '_url';
	}

	/**
	 * Indexes of the columns that are not the "_url" link of another column.
	 *
	 * @param  string[] $columns Column names
	 * @return int[]
	 */
	public static function plainColumns(array $columns)
	{
		$plain = array();
		foreach ($columns as $i => $name) {
			if (self::isUrlColumn($name) && array_search(substr($name, 0, -4), $columns, true) !== false) {
				continue;
			}
			$plain[] = $i;
		}
		return $plain;
	}
}
