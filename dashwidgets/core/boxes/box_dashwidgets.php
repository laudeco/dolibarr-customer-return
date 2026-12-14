<?php
/* Copyright (C) 2026 DashWidgets - GPL v3 or later */

/**
 * \file    core/boxes/box_dashwidgets.php
 * \brief   Generic dashboard box: one instance per widget (llx_boxes_def.note = "widget_<id>").
 *          The box only outputs a placeholder; the data is loaded asynchronously (ajax/widget_data.php).
 */
include_once DOL_DOCUMENT_ROOT.'/core/boxes/modules_boxes.php';
dol_include_once('/dashwidgets/class/dashwidget.class.php');

class box_dashwidgets extends ModeleBoxes
{
	public $boxcode = 'dashwidgets';
	public $boximg = 'generic';
	public $boxlabel = 'DashWidgetsBox';
	public $depends = array('dashwidgets');

	/** @var DoliDB */
	public $db;
	public $param;
	/** @var DashWidget|null */
	protected $widget = null;

	public $info_box_head = array();
	public $info_box_contents = array();

	/**
	 * Constructor
	 *
	 * @param DoliDB $db    Database handler
	 * @param string $param "widget_<id>"
	 */
	public function __construct($db, $param = '')
	{
		global $user, $langs;

		$langs->load('dashwidgets@dashwidgets');
		$this->db = $db;
		$this->param = $param;

		if (preg_match('/^widget_(\d+)$/', (string) $param, $m)) {
			$w = new DashWidget($db);
			if ($w->fetch((int) $m[1]) > 0) {
				$this->widget = $w;
				$this->boxlabel = $w->label;
			}
		}

		$this->hidden = !$this->widget || !dashwidgetsUserCanRead($user);
	}

	/**
	 * Load data into info_box_contents
	 *
	 * @param  int $max Maximum number of records (unused: the widget has its own limit)
	 * @return void
	 */
	public function loadBox($max = 5)
	{
		global $langs;

		$this->max = $max;
		$title = $this->widget ? $this->widget->label : $langs->trans('DashWidgetsBox');
		$this->info_box_head = array('text' => $title, 'limit' => dol_strlen($title));

		if (!$this->widget) {
			$this->info_box_contents[0][0] = array('td' => 'class="center opacitymedium"', 'text' => $langs->trans('DashWidgetNotFound'));
			return;
		}

		$id = (int) $this->widget->id;
		$base = dol_buildpath('/dashwidgets', 1);
		$url = dol_escape_htmltag($base.'/ajax/widget_data.php');

		$html = '<div class="dashwidgets-container" data-widget-id="'.$id.'" data-type="'.dol_escape_htmltag($this->widget->type).'" data-url="'.$url.'" data-refresh="'.((int) $this->widget->getOption('refresh', 0)).'" data-root="'.dol_escape_htmltag(DOL_URL_ROOT).'" data-error="'.dol_escape_htmltag($langs->trans('DashWidgetLoadError')).'" data-search="'.dol_escape_htmltag($langs->trans('Search')).'" data-empty="'.dol_escape_htmltag($langs->trans('DashWidgetNoData')).'">';
		$html .= '<div class="dashwidgets-loading opacitymedium center">'.dol_escape_htmltag($langs->trans('Loading')).'...</div>';
		$html .= '</div>';
		// One-shot loader of the front script (no change needed in the page header)
		$html .= '<script>(function(){var b='.json_encode($base).';'
			.'function go(){if(window.DashWidgets){window.DashWidgets.initAll();}}'
			.'if(window.DashWidgets){go();return;}'
			.'if(window.__dashwidgetsQueue){window.__dashwidgetsQueue.push(go);return;}'
			.'window.__dashwidgetsQueue=[go];'
			.'var l=document.createElement("link");l.rel="stylesheet";l.href=b+"/css/dashwidgets.css";document.head.appendChild(l);'
			.'var s=document.createElement("script");s.src=b+"/js/dashwidgets.js";'
			.'s.onload=function(){var q=window.__dashwidgetsQueue;window.__dashwidgetsQueue=null;q.forEach(function(f){f();});};'
			.'document.head.appendChild(s);})();</script>';

		$this->info_box_contents[0][0] = array('tr' => 'class="nohover"', 'td' => 'class="nopadding"', 'text' => $html, 'asis' => 1);
	}

	/**
	 * Display the box
	 *
	 * @param  array $head       Unused
	 * @param  array $contents   Unused
	 * @param  int   $nooutput   No print, return string
	 * @return string
	 */
	public function showBox($head = null, $contents = null, $nooutput = 0)
	{
		return parent::showBox($this->info_box_head, $this->info_box_contents, $nooutput);
	}
}
