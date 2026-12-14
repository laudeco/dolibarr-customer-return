-- Copyright (C) 2026 DashWidgets
-- Widgets displayed on the Dolibarr home dashboard (one row = one widget)

CREATE TABLE llx_dashwidgets_widget(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	label varchar(255) NOT NULL,
	type varchar(24) NOT NULL,                    -- see DashWidget::getTypes()
	active smallint DEFAULT 1 NOT NULL,
	data_mode varchar(16) DEFAULT 'visual' NOT NULL, -- visual | sql
	query_sql mediumtext,                         -- sql mode: user query. visual mode: generated query (kept for reference)
	visual_config mediumtext,                     -- visual mode: JSON configuration
	view_name varchar(64),                        -- visual mode: DB view name (without prefix)
	x_column varchar(64),
	y_column varchar(255),                        -- comma separated list of columns
	options mediumtext,                           -- JSON: refresh, unit, thresholds, table options, shortcuts...
	max_rows integer DEFAULT 100 NOT NULL,
	rank integer DEFAULT 0 NOT NULL,
	date_creation datetime,
	tms timestamp,
	fk_user_creat integer,
	fk_user_modif integer
) ENGINE=innodb;
