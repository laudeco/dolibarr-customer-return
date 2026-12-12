<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    class/dashwidgetquerybuilder.class.php
 * \brief   Turns the "visual" configuration of a widget into a SELECT query.
 *
 * Nothing coming from the configuration is ever concatenated as raw SQL:
 * fields are looked up in the data type definition (whitelist), aliases are sanitized,
 * values are typed and escaped.
 *
 * Configuration format:
 *  array(
 *    'datatype' => 'commande',
 *    'columns'  => array(array('field' => 's.nom', 'alias' => 'customer', 'func' => '', 'transform' => '', 'link' => 1), ...),
 *    'filters'  => array(array('field' => 'c.fk_statut', 'op' => 'in', 'value' => '1,2'), ...),
 *    'orderby'  => 0,            // index of the column used to sort
 *    'orderdir' => 'DESC',
 *    'limit'    => 10,
 *  )
 */
class DashWidgetQueryBuilder
{
	const FUNCS = array('count', 'countdistinct', 'sum', 'avg', 'min', 'max');
	const TRANSFORMS = array('year', 'month', 'day');
	const OPS = array('eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'like', 'notlike', 'in', 'notin', 'null', 'notnull', 'lastdays', 'nextdays', 'thismonth', 'thisyear');

	/** @var DoliDB */
	protected $db;

	/** @var DashWidgetRegistry */
	protected $registry;

	/**
	 * Constructor
	 *
	 * @param DoliDB             $db       Database handler
	 * @param DashWidgetRegistry $registry Data types
	 */
	public function __construct($db, DashWidgetRegistry $registry)
	{
		global $langs;
		$this->db = $db;
		$this->registry = $registry;
		if (is_object($langs)) {
			$langs->load('dashwidgets@dashwidgets');
		}
	}

	/**
	 * Translate an error message
	 *
	 * @param  string $key  Key
	 * @param  mixed  $arg1 Parameter
	 * @return string
	 */
	protected function tr($key, $arg1 = '')
	{
		global $langs;
		return is_object($langs) ? $langs->trans($key, $arg1) : $key.' '.$arg1;
	}

	/**
	 * Build the query
	 *
	 * @param  array $config Visual configuration
	 * @return array         array('sql' => string, 'columns' => string[] output column names, 'orderby' => alias|'')
	 * @throws InvalidArgumentException If the configuration is invalid
	 */
	public function build(array $config)
	{
		$type = $this->registry->getType(isset($config['datatype']) ? (string) $config['datatype'] : '');
		if (!$type) {
			throw new InvalidArgumentException($this->tr('DashWidgetErrNoDataType'));
		}
		$cols = (isset($config['columns']) && is_array($config['columns'])) ? array_values($config['columns']) : array();
		if (!$cols) {
			throw new InvalidArgumentException($this->tr('DashWidgetErrNoColumn'));
		}

		$used = array($type['main_alias'] => true);
		$select = array();
		$plain = array();		// non aggregated expressions (GROUP BY)
		$outCols = array();
		$colAliases = array();	// index of config column => alias
		$hasAgg = false;

		foreach ($cols as $i => $col) {
			$key = isset($col['field']) ? trim((string) $col['field']) : '';
			$func = isset($col['func']) ? strtolower(trim((string) $col['func'])) : '';
			$transform = isset($col['transform']) ? strtolower(trim((string) $col['transform'])) : '';
			if ($func !== '' && !in_array($func, self::FUNCS, true)) {
				throw new InvalidArgumentException($this->tr('DashWidgetErrBadFunction', $func));
			}

			if ($key === '__count') {
				$expr = 'COUNT(*)';
				$def = null;
				$hasAgg = true;
				$base = 'nb';
				$isAgg = true;
			} else {
				if (!isset($type['fields'][$key])) {
					throw new InvalidArgumentException($this->tr('DashWidgetErrUnknownField', $key));
				}
				$def = $type['fields'][$key];
				$used[$def['table']] = true;
				$expr = $def['sql'] !== '' ? $def['sql'] : $key;
				$base = substr($key, strpos($key, '.') + 1);

				if ($transform !== '') {
					if ($def['type'] !== 'date' || !in_array($transform, self::TRANSFORMS, true)) {
						throw new InvalidArgumentException($this->tr('DashWidgetErrBadTransform', $key));
					}
					$expr = $this->dateTransform($expr, $transform);
					$base .= '_'.$transform;
				}

				$isAgg = false;
				if ($func !== '') {
					if (in_array($func, array('sum', 'avg'), true) && !in_array($def['type'], array('int', 'num'), true)) {
						throw new InvalidArgumentException($this->tr('DashWidgetErrBadFunction', $func.'('.$key.')'));
					}
					if ($func === 'count') {
						$expr = 'COUNT('.$expr.')';
					} elseif ($func === 'countdistinct') {
						$expr = 'COUNT(DISTINCT '.$expr.')';
					} else {
						$expr = strtoupper($func).'('.$expr.')';
					}
					$base = $func.'_'.$base;
					$isAgg = true;
					$hasAgg = true;
				}
			}

			$alias = $this->makeAlias(isset($col['alias']) ? (string) $col['alias'] : '', $base, $outCols);
			$colAliases[$i] = $alias;
			$select[] = $expr.' AS '.$this->q($alias);
			$outCols[] = $alias;
			if (!$isAgg) {
				$plain[] = $expr;
			}

			// Link column (<alias>_url)
			if ($def && !$isAgg && !empty($col['link']) && !empty($def['url'])) {
				$urlField = $def['url'][1];
				$urlAlias = explode('.', $urlField)[0];
				$used[$urlAlias] = true;
				$urlExpr = $this->concat($def['url'][0], $urlField);
				$urlName = $this->makeAlias($alias.'_url', $alias.'_url', $outCols);
				$select[] = $urlExpr.' AS '.$this->q($urlName);
				$outCols[] = $urlName;
				$plain[] = $urlExpr;
			}
		}

		// Filters
		$where = array();
		$filters = (isset($config['filters']) && is_array($config['filters'])) ? $config['filters'] : array();
		foreach ($filters as $flt) {
			$key = isset($flt['field']) ? trim((string) $flt['field']) : '';
			if ($key === '') {
				continue;	// empty line
			}
			if (!isset($type['fields'][$key])) {
				throw new InvalidArgumentException($this->tr('DashWidgetErrUnknownField', $key));
			}
			$def = $type['fields'][$key];
			$used[$def['table']] = true;
			$op = isset($flt['op']) ? strtolower(trim((string) $flt['op'])) : 'eq';
			$value = isset($flt['value']) ? trim((string) $flt['value']) : '';
			$expr = $def['sql'] !== '' ? $def['sql'] : $key;
			$where[] = $this->condition($expr, $def['type'], $op, $value, $key);
		}

		// Multicompany
		if ($type['entity_field'] !== '') {
			$where[] = $type['entity_field'].' IN ('.$this->entities($type['entity_element']).')';
		}

		// Tables / joins (declaration order, required tables included)
		$used = $this->closeRequirements($type, $used);
		$from = '';
		foreach ($type['tables'] as $alias => $t) {
			if (empty($used[$alias])) {
				continue;
			}
			if ($t['main']) {
				$from = MAIN_DB_PREFIX.$t['table'].' AS '.$alias.$from;
			} else {
				$from .= ' '.$t['jointype'].' JOIN '.MAIN_DB_PREFIX.$t['table'].' AS '.$alias.' ON '.$t['on'];
			}
		}

		$sql = 'SELECT '.implode(', ', $select).' FROM '.$from;
		if ($where) {
			$sql .= ' WHERE '.implode(' AND ', $where);
		}
		if ($hasAgg && $plain) {
			$sql .= ' GROUP BY '.implode(', ', array_unique($plain));
		}

		// Sort
		$orderAlias = '';
		if (isset($config['orderby']) && $config['orderby'] !== '' && isset($colAliases[(int) $config['orderby']])) {
			$orderAlias = $colAliases[(int) $config['orderby']];
			$dir = (isset($config['orderdir']) && strtoupper($config['orderdir']) === 'DESC') ? 'DESC' : 'ASC';
			$sql .= ' ORDER BY '.$this->q($orderAlias).' '.$dir;
		}
		$limit = isset($config['limit']) ? (int) $config['limit'] : 0;
		if ($limit > 0) {
			$sql .= ' LIMIT '.min($limit, 10000);
		}

		return array(
			'sql' => $sql,
			'columns' => $outCols,
			'orderby' => $orderAlias,
			'orderdir' => ($orderAlias !== '' ? $dir : ''),
		);
	}

	/**
	 * Add required tables (recursively)
	 *
	 * @param  array $type Data type
	 * @param  array $used alias => true
	 * @return array
	 */
	protected function closeRequirements(array $type, array $used)
	{
		do {
			$changed = false;
			foreach ($type['tables'] as $alias => $t) {
				if (!empty($used[$alias])) {
					foreach ($t['requires'] as $req) {
						if (isset($type['tables'][$req]) && empty($used[$req])) {
							$used[$req] = true;
							$changed = true;
						}
					}
				}
			}
		} while ($changed);
		return $used;
	}

	/**
	 * Is the database PostgreSQL ?
	 *
	 * @return bool
	 */
	protected function isPg()
	{
		return isset($this->db->type) && $this->db->type === 'pgsql';
	}

	/**
	 * Quote an identifier (alias already sanitized)
	 *
	 * @param  string $name Name
	 * @return string
	 */
	protected function q($name)
	{
		return $this->isPg() ? '"'.$name.'"' : '`'.$name.'`';
	}

	/**
	 * Build a unique, safe column alias
	 *
	 * @param  string   $wanted   Alias asked by the user ('' = automatic)
	 * @param  string   $fallback Automatic alias
	 * @param  string[] $existing Aliases already used
	 * @return string
	 */
	protected function makeAlias($wanted, $fallback, array $existing)
	{
		$alias = strtolower(preg_replace('/[^a-z0-9_]+/i', '_', trim($wanted) !== '' ? $wanted : $fallback));
		$alias = trim($alias, '_');
		if ($alias === '' || !preg_match('/^[a-z]/', $alias)) {
			$alias = 'c_'.$alias;
		}
		$alias = substr($alias, 0, 56);
		$candidate = $alias;
		$n = 2;
		while (in_array($candidate, $existing, true)) {
			$candidate = $alias.'_'.$n++;
		}
		return $candidate;
	}

	/**
	 * Date grouping
	 *
	 * @param  string $expr      SQL expression
	 * @param  string $transform year|month|day
	 * @return string
	 */
	protected function dateTransform($expr, $transform)
	{
		if ($this->isPg()) {
			switch ($transform) {
				case 'year':
					return "TO_CHAR(".$expr.", 'YYYY')";
				case 'month':
					return "TO_CHAR(".$expr.", 'YYYY-MM')";
				default:
					return "TO_CHAR(".$expr.", 'YYYY-MM-DD')";
			}
		}
		switch ($transform) {
			case 'year':
				return 'YEAR('.$expr.')';
			case 'month':
				return "DATE_FORMAT(".$expr.", '%Y-%m')";
			default:
				return 'DATE('.$expr.')';
		}
	}

	/**
	 * Concatenate a literal prefix and a column
	 *
	 * @param  string $prefix Literal text
	 * @param  string $field  alias.column
	 * @return string
	 */
	protected function concat($prefix, $field)
	{
		$lit = "'".$this->db->escape($prefix)."'";
		if ($this->isPg()) {
			return $lit.' || CAST('.$field.' AS TEXT)';
		}
		return 'CONCAT('.$lit.', CAST('.$field.' AS CHAR))';
	}

	/**
	 * Entities allowed
	 *
	 * @param  string $element Element name for getEntity()
	 * @return string          Comma separated integers
	 */
	protected function entities($element)
	{
		global $conf;
		$list = '';
		if (function_exists('getEntity') && $element !== '') {
			$list = (string) getEntity($element);
		}
		if (!preg_match('/^\s*\d+(\s*,\s*\d+)*\s*$/', $list)) {
			$list = (string) (int) (isset($conf->entity) ? $conf->entity : 1);
		}
		return $list;
	}

	/**
	 * Typed and escaped SQL literal
	 *
	 * @param  string $type  int|num|date|string
	 * @param  string $value Raw value
	 * @param  string $field Field (for error message)
	 * @return string
	 * @throws InvalidArgumentException
	 */
	protected function literal($type, $value, $field)
	{
		switch ($type) {
			case 'int':
				if (!preg_match('/^-?\d+$/', $value)) {
					throw new InvalidArgumentException($this->tr('DashWidgetErrBadValue', $field));
				}
				return (string) (int) $value;
			case 'num':
				if (!preg_match('/^-?\d+([.,]\d+)?$/', $value)) {
					throw new InvalidArgumentException($this->tr('DashWidgetErrBadValue', $field));
				}
				return str_replace(',', '.', $value);
			case 'date':
				if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value)) {
					throw new InvalidArgumentException($this->tr('DashWidgetErrBadDate', $field));
				}
				return "'".$value."'";
			default:
				return "'".$this->db->escape($value)."'";
		}
	}

	/**
	 * Build a WHERE condition
	 *
	 * @param  string $expr  SQL expression of the field
	 * @param  string $type  Field type
	 * @param  string $op    Operator code
	 * @param  string $value Raw value
	 * @param  string $field Field key (for error message)
	 * @return string
	 * @throws InvalidArgumentException
	 */
	protected function condition($expr, $type, $op, $value, $field)
	{
		if (!in_array($op, self::OPS, true)) {
			throw new InvalidArgumentException($this->tr('DashWidgetErrBadOperator', $op));
		}
		$pg = $this->isPg();
		$isDate = ($type === 'date');

		switch ($op) {
			case 'null':
				return $expr.' IS NULL';
			case 'notnull':
				return $expr.' IS NOT NULL';
			case 'thisyear':
				return $pg ? 'EXTRACT(YEAR FROM '.$expr.') = EXTRACT(YEAR FROM CURRENT_DATE)' : 'YEAR('.$expr.') = YEAR(CURDATE())';
			case 'thismonth':
				return $pg
					? "TO_CHAR(".$expr.", 'YYYY-MM') = TO_CHAR(CURRENT_DATE, 'YYYY-MM')"
					: '(YEAR('.$expr.') = YEAR(CURDATE()) AND MONTH('.$expr.') = MONTH(CURDATE()))';
			case 'lastdays':
			case 'nextdays':
				if (!preg_match('/^\d{1,5}$/', $value)) {
					throw new InvalidArgumentException($this->tr('DashWidgetErrBadValue', $field));
				}
				$n = (int) $value;
				if ($op === 'lastdays') {
					return $pg ? $expr." >= CURRENT_DATE - INTERVAL '".$n." days'" : $expr.' >= DATE_SUB(CURDATE(), INTERVAL '.$n.' DAY)';
				}
				return $pg
					? '('.$expr.' >= CURRENT_DATE AND '.$expr." <= CURRENT_DATE + INTERVAL '".$n." days')"
					: '('.$expr.' >= CURDATE() AND '.$expr.' <= DATE_ADD(CURDATE(), INTERVAL '.$n.' DAY))';
			case 'in':
			case 'notin':
				$items = array();
				foreach (explode(',', $value) as $item) {
					$item = trim($item);
					if ($item !== '') {
						$items[] = $this->literal($type, $item, $field);
					}
				}
				if (!$items) {
					throw new InvalidArgumentException($this->tr('DashWidgetErrBadValue', $field));
				}
				return $expr.($op === 'notin' ? ' NOT IN (' : ' IN (').implode(', ', $items).')';
			case 'like':
			case 'notlike':
				$v = $this->db->escape($value);
				return $expr.($op === 'notlike' ? ' NOT LIKE ' : ' LIKE ')."'%".$v."%'";
		}

		if ($value === '') {
			throw new InvalidArgumentException($this->tr('DashWidgetErrBadValue', $field));
		}
		$map = array('eq' => '=', 'ne' => '<>', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<=');
		return $expr.' '.$map[$op].' '.$this->literal($type, $value, $field);
	}
}
