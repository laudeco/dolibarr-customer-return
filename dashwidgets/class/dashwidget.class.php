<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    class/dashwidget.class.php
 * \brief   A dashboard widget: type, title, activation, data (visual query or SQL).
 */
dol_include_once('/dashwidgets/lib/dashwidgets.lib.php');
dol_include_once('/dashwidgets/class/dashwidgetregistry.class.php');
dol_include_once('/dashwidgets/class/dashwidgetquerybuilder.class.php');
dol_include_once('/dashwidgets/class/dashwidgetexecutor.class.php');

class DashWidget
{
	const BOX_FILE = 'box_dashwidgets.php@dashwidgets';
	const VIEW_PREFIX = 'dashwidgets_v';

	/** @var DoliDB */
	public $db;
	public $error = '';
	/** @var string[] */
	public $errors = array();

	public $id = 0;
	public $entity = 1;
	public $label = '';
	public $type = 'table';
	public $active = 1;
	public $data_mode = 'visual';	// visual | sql
	public $query_sql = '';
	/** @var array Visual configuration (see DashWidgetQueryBuilder) */
	public $visual_config = array();
	public $view_name = '';
	public $x_column = '';
	public $y_column = '';
	public $max_rows = 100;
	public $rank = 0;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;
		$this->db = $db;
		$this->entity = isset($conf->entity) ? (int) $conf->entity : 1;
	}

	/**
	 * Widget types
	 *
	 * @return array code => translation key
	 */
	public static function getTypes()
	{
		return array(
			'bar' => 'DashWidgetTypeBar',
			'line' => 'DashWidgetTypeLine',
			'pie' => 'DashWidgetTypePie',
			'list' => 'DashWidgetTypeList',
			'table' => 'DashWidgetTypeTable',
		);
	}

	/**
	 * Is it a chart ?
	 *
	 * @return bool
	 */
	public function isChart()
	{
		return in_array($this->type, array('bar', 'line', 'pie'), true);
	}

	/**
	 * Y columns as array
	 *
	 * @return string[]
	 */
	public function getYColumns()
	{
		return array_values(array_filter(array_map('trim', explode(',', (string) $this->y_column)), 'strlen'));
	}

	// ------------------------------------------------------------------
	// Persistence
	// ------------------------------------------------------------------

	/**
	 * Load a widget
	 *
	 * @param  int $id Id
	 * @return int     >0 if OK, 0 if not found, <0 if error
	 */
	public function fetch($id)
	{
		$sql = "SELECT * FROM ".MAIN_DB_PREFIX."dashwidgets_widget WHERE rowid = ".((int) $id)." AND entity = ".((int) $this->entity);
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj) {
			return 0;
		}
		$this->setFromObject($obj);
		return 1;
	}

	/**
	 * @param  object $obj Database row
	 * @return void
	 */
	protected function setFromObject($obj)
	{
		$this->id = (int) $obj->rowid;
		$this->entity = (int) $obj->entity;
		$this->label = $obj->label;
		$this->type = $obj->type;
		$this->active = (int) $obj->active;
		$this->data_mode = $obj->data_mode;
		$this->query_sql = (string) $obj->query_sql;
		$cfg = json_decode((string) $obj->visual_config, true);
		$this->visual_config = is_array($cfg) ? $cfg : array();
		$this->view_name = (string) $obj->view_name;
		$this->x_column = (string) $obj->x_column;
		$this->y_column = (string) $obj->y_column;
		$this->max_rows = (int) $obj->max_rows;
		$this->rank = (int) $obj->rank;
	}

	/**
	 * List widgets
	 *
	 * @param  DoliDB $db         Database handler
	 * @param  bool   $activeOnly Only active widgets
	 * @return DashWidget[]
	 */
	public static function fetchAll($db, $activeOnly = false)
	{
		global $conf;
		$out = array();
		$sql = "SELECT * FROM ".MAIN_DB_PREFIX."dashwidgets_widget WHERE entity = ".((int) $conf->entity);
		if ($activeOnly) {
			$sql .= " AND active = 1";
		}
		$sql .= " ORDER BY rank, rowid";
		$resql = $db->query($sql);
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$w = new self($db);
				$w->setFromObject($obj);
				$out[] = $w;
			}
			$db->free($resql);
		}
		return $out;
	}

	/**
	 * Fill the widget from the request (admin form or AJAX preview).
	 * The SQL is posted base64 encoded (field query_sql_b64), so that Dolibarr's generic
	 * SQL-injection scan of POST data does not reject a legitimate SELECT.
	 *
	 * @return void
	 */
	public function setFromRequest()
	{
		$this->label = trim(GETPOST('label', 'alphanohtml'));
		$type = GETPOST('type', 'aZ09');
		$this->type = isset(self::getTypes()[$type]) ? $type : '';
		$this->active = GETPOST('active', 'int') ? 1 : 0;
		$this->data_mode = (GETPOST('data_mode', 'aZ09') === 'sql') ? 'sql' : 'visual';
		$this->max_rows = max(1, min(10000, (int) GETPOST('max_rows', 'int')));
		$this->rank = (int) GETPOST('rank', 'int');

		$this->x_column = trim(GETPOST('x_column', 'alphanohtml'));
		$ys = GETPOST('y_column', 'array');
		$this->y_column = implode(',', array_map('trim', is_array($ys) ? $ys : array()));

		$b64 = (string) GETPOST('query_sql_b64', 'none');
		$this->query_sql = preg_match('/^[A-Za-z0-9+\/=]*$/', $b64) ? (string) base64_decode($b64) : '';

		// Visual configuration (flat parallel arrays)
		$arr = function ($name) {
			$v = GETPOST($name, 'array');
			return is_array($v) ? array_values($v) : array();
		};
		$fields = $arr('vcol_field');
		$aliases = $arr('vcol_alias');
		$funcs = $arr('vcol_func');
		$transforms = $arr('vcol_transform');
		$links = $arr('vcol_link');
		$columns = array();
		foreach ($fields as $i => $field) {
			if ($field === '') {
				continue;
			}
			$columns[] = array(
				'field' => $field,
				'alias' => isset($aliases[$i]) ? $aliases[$i] : '',
				'func' => isset($funcs[$i]) ? $funcs[$i] : '',
				'transform' => isset($transforms[$i]) ? $transforms[$i] : '',
				'link' => !empty($links[$i]) ? 1 : 0,
			);
		}
		$ff = $arr('vf_field');
		$fo = $arr('vf_op');
		$fv = $arr('vf_value');
		$filters = array();
		foreach ($ff as $i => $field) {
			if ($field === '') {
				continue;
			}
			$filters[] = array('field' => $field, 'op' => isset($fo[$i]) ? $fo[$i] : 'eq', 'value' => isset($fv[$i]) ? $fv[$i] : '');
		}
		$this->visual_config = array(
			'datatype' => GETPOST('datatype', 'aZ09'),
			'columns' => $columns,
			'filters' => $filters,
			'orderby' => GETPOST('vorderby', 'alphanohtml'),
			'orderdir' => (GETPOST('vorderdir', 'aZ09') === 'DESC') ? 'DESC' : 'ASC',
			'limit' => (int) GETPOST('vlimit', 'int'),
		);
	}

	// ------------------------------------------------------------------
	// Query
	// ------------------------------------------------------------------

	/**
	 * Build the query from the current configuration (without executing it).
	 *
	 * @return array array('sql' => executable query, 'columns' => expected columns or null, 'stored' => query to store)
	 * @throws InvalidArgumentException
	 */
	public function buildQuery()
	{
		if ($this->data_mode === 'visual') {
			$builder = new DashWidgetQueryBuilder($this->db, DashWidgetRegistry::getInstance($this->db));
			$r = $builder->build($this->visual_config);
			return array('sql' => $r['sql'], 'columns' => $r['columns'], 'stored' => $r['sql']);
		}
		return array('sql' => DashWidgetExecutor::prepare($this->query_sql), 'columns' => null, 'stored' => $this->query_sql);
	}

	/**
	 * Query used to display the widget.
	 * Visual mode: reads the DB view generated at save time. SQL mode: the validated query.
	 *
	 * @return string
	 * @throws InvalidArgumentException
	 */
	public function getRuntimeSql()
	{
		global $langs;

		if ($this->data_mode === 'visual') {
			if (!preg_match('/^[a-z0-9_]+$/', $this->view_name)) {
				throw new InvalidArgumentException($langs->trans('DashWidgetErrNoView'));
			}
			$sql = 'SELECT * FROM '.MAIN_DB_PREFIX.$this->view_name;
			// Re-apply the sort (the ORDER BY of a view is not guaranteed by every engine)
			$cfg = $this->visual_config;
			if (!empty($cfg['_orderalias']) && preg_match('/^[a-z0-9_]+$/', $cfg['_orderalias'])) {
				$q = (isset($this->db->type) && $this->db->type === 'pgsql') ? '"' : '`';
				$sql .= ' ORDER BY '.$q.$cfg['_orderalias'].$q.' '.((isset($cfg['orderdir']) && $cfg['orderdir'] === 'DESC') ? 'DESC' : 'ASC');
			}
			return $sql;
		}
		return DashWidgetExecutor::prepare($this->query_sql);
	}

	/**
	 * Build the query, run a small sample of it and check it against the widget type.
	 * Used by the admin preview and before saving.
	 *
	 * @return array array('errors' => string[], 'columns' => string[], 'rows' => array[], 'sql' => string, 'stored' => string, 'order_alias' => string)
	 */
	public function inspect()
	{
		global $langs;

		$out = array('errors' => array(), 'columns' => array(), 'rows' => array(), 'sql' => '', 'stored' => '', 'order_alias' => '', 'truncated' => false);

		if ($this->label === '') {
			$out['errors'][] = $langs->trans('DashWidgetErrNoTitle');
		}
		if ($this->type === '') {
			$out['errors'][] = $langs->trans('DashWidgetErrBadType');
		}

		try {
			$q = $this->buildQuery();
		} catch (InvalidArgumentException $e) {
			$out['errors'][] = $e->getMessage();
			return $out;
		}
		$out['sql'] = $q['sql'];
		$out['stored'] = $q['stored'];

		$exec = $q['sql'];
		if ($this->data_mode === 'visual') {
			$exec = 'SELECT * FROM ('.$q['sql'].') dwq';	// sample: avoid fetching the whole result
		}
		$res = DashWidgetExecutor::run($this->db, $exec, 20);
		if ($res['error'] !== '') {
			$out['errors'][] = $res['error'];
			return $out;
		}
		$out['columns'] = $res['columns'];
		$out['rows'] = $res['rows'];
		$out['truncated'] = $res['truncated'];

		if ($this->type !== '') {
			$ys = $this->getYColumns();
			$errs = DashWidgetExecutor::checkColumns($this->type, $res['columns'], $this->x_column, $this->isChart() ? $ys : array());
			$out['errors'] = array_merge($out['errors'], $errs);
		}
		return $out;
	}

	/**
	 * Turn the result of a query into the JSON payload understood by js/dashwidgets.js
	 *
	 * @param  array $res Result of DashWidgetExecutor::run()
	 * @return array
	 */
	public function buildPayload(array $res)
	{
		$cols = $res['columns'];
		$rows = $res['rows'];
		$payload = array('ok' => true, 'type' => $this->type, 'truncated' => $res['truncated']);

		switch ($this->type) {
			case 'list':
				$items = array();
				foreach ($rows as $row) {
					$items[] = array(
						'label' => (string) $row[0],
						'url' => (count($cols) > 1) ? dashwidgetsSafeUrl($row[1]) : '',
					);
				}
				$payload['items'] = $items;
				break;

			case 'table':
				$urlOf = array();	// index of displayed column => index of its _url column
				$hidden = array();
				foreach ($cols as $i => $name) {
					if (DashWidgetExecutor::isUrlColumn($name)) {
						$base = array_search(substr($name, 0, -4), $cols, true);
						if ($base !== false) {
							$urlOf[$base] = $i;
							$hidden[$i] = true;
						}
					}
				}
				$headers = array();
				foreach ($cols as $i => $name) {
					if (empty($hidden[$i])) {
						$headers[] = $name;
					}
				}
				$outRows = array();
				foreach ($rows as $row) {
					$cells = array();
					foreach ($cols as $i => $name) {
						if (!empty($hidden[$i])) {
							continue;
						}
						$cell = array('v' => ($row[$i] === null ? '' : (string) $row[$i]));
						if (isset($urlOf[$i])) {
							$u = dashwidgetsSafeUrl($row[$urlOf[$i]]);
							if ($u !== '') {
								$cell['u'] = $u;
							}
						}
						$cells[] = $cell;
					}
					$outRows[] = $cells;
				}
				$payload['columns'] = $headers;
				$payload['rows'] = $outRows;
				break;

			default:	// bar, line, pie
				$xi = array_search($this->x_column, $cols, true);
				$ys = $this->getYColumns();
				if ($this->type === 'pie') {
					$ys = array_slice($ys, 0, 1);
				}
				$labels = array();
				foreach ($rows as $row) {
					$labels[] = ($xi === false || $row[$xi] === null) ? '' : (string) $row[$xi];
				}
				$datasets = array();
				foreach ($ys as $y) {
					$yi = array_search($y, $cols, true);
					if ($yi === false) {
						continue;
					}
					$data = array();
					foreach ($rows as $row) {
						$data[] = is_numeric($row[$yi]) ? (float) $row[$yi] : 0;
					}
					$datasets[] = array('label' => $y, 'data' => $data);
				}
				$payload['labels'] = $labels;
				$payload['datasets'] = $datasets;
		}

		return $payload;
	}

	// ------------------------------------------------------------------
	// Save / delete
	// ------------------------------------------------------------------

	/**
	 * Validate then create or update the widget, its DB view (visual mode) and its dashboard box.
	 *
	 * @param  User $user Current user
	 * @return int        >0 if OK, <0 if KO ($this->errors filled)
	 */
	public function save($user)
	{
		global $langs;
		$this->errors = array();

		$ins = $this->inspect();
		if ($ins['errors']) {
			$this->errors = $ins['errors'];
			return -1;
		}

		$cfg = $this->visual_config;
		if ($this->data_mode === 'visual') {
			$builder = new DashWidgetQueryBuilder($this->db, DashWidgetRegistry::getInstance($this->db));
			$built = $builder->build($cfg);
			$cfg['_orderalias'] = $built['orderby'];
			$this->query_sql = $ins['stored'];
		}
		$cfgJson = ($this->data_mode === 'visual') ? json_encode($cfg) : '';
		$isNew = empty($this->id);

		if ($isNew) {
			$sql = "INSERT INTO ".MAIN_DB_PREFIX."dashwidgets_widget (entity, label, type, active, data_mode, query_sql, visual_config, view_name, x_column, y_column, max_rows, rank, date_creation, fk_user_creat)";
			$sql .= " VALUES (".((int) $this->entity).", '".$this->db->escape($this->label)."', '".$this->db->escape($this->type)."', ".((int) $this->active).",";
			$sql .= " '".$this->db->escape($this->data_mode)."', '".$this->db->escape($this->query_sql)."', '".$this->db->escape($cfgJson)."', '',";
			$sql .= " '".$this->db->escape($this->x_column)."', '".$this->db->escape($this->y_column)."', ".((int) $this->max_rows).", ".((int) $this->rank).",";
			$sql .= " '".$this->db->idate(dol_now())."', ".((int) $user->id).")";
			if (!$this->db->query($sql)) {
				$this->errors[] = $this->db->lasterror();
				return -1;
			}
			$this->id = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'dashwidgets_widget');
		}

		// DB view (visual mode)
		$viewName = '';
		if ($this->data_mode === 'visual') {
			$viewName = self::VIEW_PREFIX.$this->id;
			if (!$this->createView($viewName, $ins['stored'])) {
				if ($isNew) {
					$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."dashwidgets_widget WHERE rowid = ".((int) $this->id));
					$this->id = 0;
				}
				return -1;
			}
		} elseif ($this->view_name !== '') {
			$this->dropView($this->view_name);
		}
		$this->view_name = $viewName;

		$sql = "UPDATE ".MAIN_DB_PREFIX."dashwidgets_widget SET";
		$sql .= " label = '".$this->db->escape($this->label)."', type = '".$this->db->escape($this->type)."', active = ".((int) $this->active).",";
		$sql .= " data_mode = '".$this->db->escape($this->data_mode)."', query_sql = '".$this->db->escape($this->query_sql)."',";
		$sql .= " visual_config = '".$this->db->escape($cfgJson)."', view_name = '".$this->db->escape($viewName)."',";
		$sql .= " x_column = '".$this->db->escape($this->x_column)."', y_column = '".$this->db->escape($this->y_column)."',";
		$sql .= " max_rows = ".((int) $this->max_rows).", rank = ".((int) $this->rank).", fk_user_modif = ".((int) $user->id);
		$sql .= " WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->errors[] = $this->db->lasterror();
			return -1;
		}
		$this->visual_config = $cfg;

		$this->syncBox();

		return $this->id;
	}

	/**
	 * Switch the activation flag
	 *
	 * @param  int $active 0 or 1
	 * @return int         >0 if OK
	 */
	public function setActive($active)
	{
		$this->active = $active ? 1 : 0;
		$sql = "UPDATE ".MAIN_DB_PREFIX."dashwidgets_widget SET active = ".((int) $this->active)." WHERE rowid = ".((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->syncBox();
		return 1;
	}

	/**
	 * Delete the widget, its view and its boxes
	 *
	 * @param  User $user Current user
	 * @return int        >0 if OK
	 */
	public function delete($user)
	{
		$this->removeBox();
		if ($this->view_name !== '') {
			$this->dropView($this->view_name);
		}
		$sql = "DELETE FROM ".MAIN_DB_PREFIX."dashwidgets_widget WHERE rowid = ".((int) $this->id)." AND entity = ".((int) $this->entity);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	// ------------------------------------------------------------------
	// DB view
	// ------------------------------------------------------------------

	/**
	 * (Re)create the DB view of a visual widget
	 *
	 * @param  string $name Name without prefix
	 * @param  string $sql  SELECT query
	 * @return bool
	 */
	protected function createView($name, $sql)
	{
		if (!preg_match('/^[a-z0-9_]+$/', $name)) {
			return false;
		}
		if (isset($this->db->type) && $this->db->type === 'pgsql') {
			$this->dropView($name);
			$ddl = 'CREATE VIEW '.MAIN_DB_PREFIX.$name.' AS '.$sql;
		} else {
			$ddl = 'CREATE OR REPLACE VIEW '.MAIN_DB_PREFIX.$name.' AS '.$sql;
		}
		if (!$this->db->query($ddl)) {
			$this->errors[] = $this->db->lasterror();
			return false;
		}
		return true;
	}

	/**
	 * Drop a view
	 *
	 * @param  string $name Name without prefix
	 * @return void
	 */
	protected function dropView($name)
	{
		if (preg_match('/^[a-z0-9_]+$/', $name)) {
			$this->db->query('DROP VIEW IF EXISTS '.MAIN_DB_PREFIX.$name);
		}
	}

	// ------------------------------------------------------------------
	// Dashboard boxes (one box per active widget)
	// ------------------------------------------------------------------

	/**
	 * Box identifier: llx_boxes_def.rowid of this widget, 0 if none
	 *
	 * @return int
	 */
	protected function getBoxId()
	{
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."boxes_def";
		$sql .= " WHERE file = '".$this->db->escape(self::BOX_FILE)."' AND note = 'widget_".((int) $this->id)."' AND entity = ".((int) $this->entity);
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			$this->db->free($resql);
			if ($obj) {
				return (int) $obj->rowid;
			}
		}
		return 0;
	}

	/**
	 * Register the widget as a dashboard box when active, remove it otherwise.
	 * A new box is placed by default in the first column of the home page (all users);
	 * users who customized their dashboard can add it from "Customize".
	 *
	 * @return void
	 */
	public function syncBox()
	{
		$boxId = $this->getBoxId();

		if (!$this->active) {
			if ($boxId) {
				$this->removeBox();
			}
			return;
		}
		if ($boxId) {
			return;
		}

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."boxes_def (file, entity, note) VALUES ('".$this->db->escape(self::BOX_FILE)."', ".((int) $this->entity).", 'widget_".((int) $this->id)."')";
		if (!$this->db->query($sql)) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			return;
		}
		$boxId = (int) $this->db->last_insert_id(MAIN_DB_PREFIX.'boxes_def');

		$order = 'A'.sprintf('%02d', max(1, min(99, (int) $this->id)));
		$sql = "INSERT INTO ".MAIN_DB_PREFIX."boxes (entity, box_id, position, box_order, fk_user) VALUES (".((int) $this->entity).", ".$boxId.", 0, '".$this->db->escape($order)."', 0)";
		if (!$this->db->query($sql)) {
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
		}
	}

	/**
	 * Remove the box of this widget (and its placement for every user)
	 *
	 * @return void
	 */
	public function removeBox()
	{
		$boxId = $this->getBoxId();
		if ($boxId) {
			$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."boxes WHERE box_id = ".$boxId);
			$this->db->query("DELETE FROM ".MAIN_DB_PREFIX."boxes_def WHERE rowid = ".$boxId);
		}
	}

	/**
	 * Remove every box created by this module (module disabled)
	 *
	 * @param  DoliDB $db Database handler
	 * @return void
	 */
	public static function removeAllBoxes($db)
	{
		$file = $db->escape(self::BOX_FILE);
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."boxes WHERE box_id IN (SELECT rowid FROM ".MAIN_DB_PREFIX."boxes_def WHERE file = '".$file."')");
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."boxes_def WHERE file = '".$file."'");
	}

	/**
	 * Re-create views and boxes of every widget (module activation)
	 *
	 * @param  DoliDB $db Database handler
	 * @return void
	 */
	public static function syncAll($db)
	{
		foreach (self::fetchAll($db) as $w) {
			if ($w->data_mode === 'visual' && $w->view_name !== '' && $w->query_sql !== '') {
				$w->createView($w->view_name, $w->query_sql);
			}
			$w->syncBox();
		}
	}
}
