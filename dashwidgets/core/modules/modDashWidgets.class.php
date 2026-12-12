<?php
/* Copyright (C) 2026 DashWidgets
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       core/modules/modDashWidgets.class.php
 * \ingroup    dashwidgets
 * \brief      Module descriptor of DashWidgets
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Module DashWidgets: configurable widgets (charts, lists, tables) for the home dashboard.
 */
class modDashWidgets extends DolibarrModules
{
	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $langs, $conf;

		$this->db = $db;

		$this->numero = 500100;
		$this->rights_class = 'dashwidgets';
		$this->family = 'technic';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'Configurable dashboard widgets (bar, line, pie, list, table)';
		$this->descriptionlong = 'Let administrators build widgets (charts, lists, tables) from a visual query builder or a SQL query, and display them asynchronously on the home dashboard.';
		$this->editor_name = 'DashWidgets';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-chart-bar';

		$this->module_parts = array(
			'triggers' => 0,
			'hooks' => array(),
		);

		$this->dirs = array();
		$this->config_page_url = array('setup.php@dashwidgets');

		$this->hidden = false;
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('dashwidgets@dashwidgets');
		$this->phpmin = array(7, 0);
		$this->need_dolibarr_version = array(13, 0);

		$this->const = array();

		// Boxes are NOT declared here: one box per widget is registered dynamically
		// (llx_boxes_def, file box_dashwidgets.php@dashwidgets, note widget_<id>)
		// when a widget is saved / activated. See DashWidget::syncBox().
		$this->boxes = array();

		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero + 1;
		$this->rights[$r][1] = 'See the widgets on the dashboard';
		$this->rights[$r][4] = 'read';
		$this->rights[$r][5] = '';
		$r++;

		$this->menu = array();
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param  string $options Options when enabling module ('', 'noboxes')
	 * @return int             1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		global $conf, $langs;

		$result = $this->_load_tables('/dashwidgets/sql/');
		if ($result < 0) {
			return -1;
		}

		// Do not call $this->remove() here: it would drop the dynamic boxes.
		$this->_remove(array(), $options);

		$ret = $this->_init(array(), $options);

		// Re-create DB views and dashboard boxes of existing active widgets
		if ($ret > 0) {
			dol_include_once('/dashwidgets/class/dashwidget.class.php');
			DashWidget::syncAll($this->db);
		}

		return $ret;
	}

	/**
	 * Function called when module is disabled.
	 * Widgets, their configuration and DB views are kept: they are restored on re-activation.
	 *
	 * @param  string $options Options when disabling module
	 * @return int             1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		dol_include_once('/dashwidgets/class/dashwidget.class.php');
		DashWidget::removeAllBoxes($this->db);

		return $this->_remove(array(), $options);
	}
}
