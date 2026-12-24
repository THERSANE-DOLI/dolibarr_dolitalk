<?php
/* Copyright (C) 2026		John BOTELLA
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file       core/modules/modDoliTalk.class.php
 * \ingroup    dolitalk
 * \brief      Descriptor of the module DoliTalk: messaging between the users of Dolibarr
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Descriptor of the module DoliTalk.
 *
 * Written to become a core module (htdocs/talk, modTalk) by a mechanical rename. Until then both can live together:
 * distinct identity (folder dolitalk, classes DoliTalk*, constant MAIN_MODULE_DOLITALK, rights dolitalk), shared
 * contract (tables llx_talk_*, settings TALK_*, JS tool Dolibarr.tools.talk and context vars talk.*, events « talk »
 * of the real time service), so that the data stay when the core takes over.
 */
class modDoliTalk extends DolibarrModules
{
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;

		$this->numero = 141936;
		$this->rights_class = 'dolitalk';
		$this->family = "interface";
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "DoliTalkDescription";
		$this->descriptionlong = "DoliTalkDescriptionLong";
		$this->editor_name = 'THERSANE';
		$this->editor_url = 'https://www.thersane.fr';
		$this->version = '1.2.1';
		// Last version published (Setup > Modules > Check the last version): techsane.fr answers the version of the
		// latest GitHub release as plain text, kept 10 minutes there
		$this->url_last_version = 'https://techsane.fr/api/download.php?module=dolitalk&version';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-comments_fas_#2a9d8f';

		$this->module_parts = array(
			'css' => array('/dolitalk/css/dolitalk.css'),
			// Groups linked to a group of users follow it (USER_MODIFY, USERGROUP_DELETE)
			'triggers' => 1,
			'hooks' => array(
				// inbox: its space in the application of the module Inbox (addInboxHtmlHeader, 0.18.0)
				'data' => array('globalcard', 'toprightmenu', 'inbox'),
				'entity' => '0',
			),
		);

		$this->dirs = array();
		$this->config_page_url = array("setup.php@dolitalk");

		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();

		$this->langfiles = array("dolitalk@dolitalk");
		$this->phpmin = array(7, 1);
		$this->need_dolibarr_version = array(18, -3);
		$this->need_javascript_ajax = 1;

		// TALK_THREADS is not written here: missing means on, and a reactivation never turns the threads back on
		$this->const = array();
		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		// Catch-up of the groups linked to a group of users: rights given or taken, users enabled again, changes made
		// while the module was off (the trigger does the rest at once)
		$this->cronjobs = array(
			0 => array(
				'label' => 'DoliTalkCronSyncGroups:dolitalk@dolitalk',
				'jobtype' => 'method',
				'class' => '/dolitalk/class/dolitalkgroup.class.php',
				'objectname' => 'DoliTalkGroup',
				'method' => 'syncAll',
				'parameters' => '',
				'comment' => 'DoliTalkCronSyncGroupsHelp',
				'frequency' => 1,
				'unitfrequency' => 3600,
				'status' => 1,
				'test' => 'isModEnabled("dolitalk")',
				'priority' => 50,
			),
			// How long messages are kept (lot T5): every night
			1 => array(
				'label' => 'DoliTalkCronRetention:dolitalk@dolitalk',
				'jobtype' => 'method',
				'class' => '/dolitalk/class/dolitalkretention.class.php',
				'objectname' => 'DoliTalkRetention',
				'method' => 'purge',
				'parameters' => '',
				'comment' => 'DoliTalkCronRetentionHelp',
				'frequency' => 1,
				'unitfrequency' => 86400,
				'status' => 1,
				'test' => 'isModEnabled("dolitalk")',
				'priority' => 50,
			),
		);

		// Permissions: none given by default, the administrator grants them by user or by group of users
		$this->rights = array();
		$r = 0;
		$this->rights[$r][0] = $this->numero.'01';
		$this->rights[$r][1] = 'Use the messaging (direct messages, groups)';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'messaging';
		$this->rights[$r][5] = 'use';
		$r++;
		$this->rights[$r][0] = $this->numero.'02';
		$this->rights[$r][1] = 'Use the threads of the cards';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'threads';
		$this->rights[$r][5] = 'use';
		$r++;
		$this->rights[$r][0] = $this->numero.'03';
		$this->rights[$r][1] = 'Create groups';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'groups';
		$this->rights[$r][5] = 'create';
		$r++;
		$this->rights[$r][0] = $this->numero.'04';
		$this->rights[$r][1] = 'Manage all the groups (without reading their messages)';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'groups';
		$this->rights[$r][5] = 'manage';

		$this->menu = array();
	}

	/**
	 * Why the module cannot be enabled here, if it cannot
	 *
	 * @return string Untranslated key of the reason, '' when it can be enabled
	 */
	public static function activationBlocker()
	{
		// The core module of the same service is there: it does the job, this one would only duplicate it
		if (isModEnabled('talk')) {
			return 'DoliTalkCoreModuleActive';
		}
		// The JS context (Dolibarr.tools, context vars) is native from Dolibarr 24, given by BackportDolContext before
		if ((int) DOL_VERSION < 24 && !isModEnabled('backportdolcontext')) {
			return 'DoliTalkNeedsJsContext';
		}

		return '';
	}

	/**
	 * Function called when module is enabled. Replayable: tables created if missing, nothing else written.
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return int<-1,1>      1 if OK, <=0 if KO
	 */
	public function init($options = '')
	{
		global $langs;

		$blocker = self::activationBlocker();
		if ($blocker !== '') {
			$langs->load('dolitalk@dolitalk');
			$this->error = $langs->trans($blocker);
			return -1;
		}

		$result = $this->_load_tables('/dolitalk/sql/');
		// _load_tables() returns 0 on an SQL failure (and 1 when the folder is missing): checked both ways
		if ($result <= 0 || !is_dir(dol_buildpath('/dolitalk/sql/', 0))) {
			return -1;
		}
		// Columns added after the first version: Dolibarr 18 does not run the update files of a module
		if ($this->addMissingColumns() < 0) {
			return -1;
		}

		// Jobs created before their label carried its lang file: renamed, not added a second time
		if ($this->renameOldCronLabels() < 0) {
			return -1;
		}
		return $this->_init(array(), $options);
	}

	/**
	 * Add the columns of later versions to tables made by an older one. Replayable.
	 *
	 * @return int 1 if OK, -1 on error
	 */
	protected function addMissingColumns()
	{
		$columns = array(
			// 0.4.0: why a member left a group (self, removed, usergroup)
			array('talk_member', 'left_reason', 'varchar(16) DEFAULT NULL'),
			// 1.2.0: last activity on a computer, apart from the phone
			array('talk_presence', 'last_active_pc', 'datetime DEFAULT NULL'),
		);
		foreach ($columns as $c) {
			list($table, $column, $type) = $c;
			// DDLDescTable(): known by every database driver of Dolibarr
			$res = $this->db->DDLDescTable($this->db->prefix().$table, $column);
			if (!$res) {
				$this->error = $this->db->lasterror();
				return -1;
			}
			if ($this->db->num_rows($res) > 0) {
				continue;
			}
			if (!$this->db->query("ALTER TABLE ".$this->db->prefix().$table." ADD COLUMN ".$column." ".$type)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}

		return 1;
	}

	/**
	 * Function called when module is disabled. Conversations and messages are kept.
	 *
	 * @param string $options Options when disabling module ('', 'noboxes')
	 * @return int<-1,1>      1 if OK, <=0 if KO
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}

	/**
	 * Scheduled jobs created before their label carried its lang file (« Key:module@module »): the list of the jobs
	 * loads only that file, so they showed their bare key. Renamed here, else _init() would add each job again (it
	 * finds a job by its exact label). Replayable: nothing left to rename on a second run.
	 *
	 * @return int<-1,1>	1 if OK, -1 if KO
	 */
	protected function renameOldCronLabels()
	{
		$table = $this->db->prefix().'cronjob';
		foreach ($this->cronjobs as $job) {
			if (!preg_match('/^([^:]+):/', (string) $job['label'], $reg)) {
				continue;
			}
			$old = $reg[1];
			$rows = $this->db->getRows("SELECT rowid, entity FROM ".$table." WHERE label = '".$this->db->escape($old)."'"
				." AND classesname = '".$this->db->escape($job['class'])."' LIMIT 100");
			foreach (is_array($rows) ? $rows : array() as $row) {
				$taken = $this->db->getRow("SELECT rowid FROM ".$table." WHERE label = '".$this->db->escape($job['label'])."'"
					." AND entity = ".((int) $row->entity));
				// The job already exists under its new label (module enabled again by an older copy): the old one goes
				$sql = $taken ? "DELETE FROM ".$table." WHERE rowid = ".((int) $row->rowid)
					: "UPDATE ".$table." SET label = '".$this->db->escape($job['label'])."' WHERE rowid = ".((int) $row->rowid);
				if (!$this->db->query($sql)) {
					$this->error = $this->db->lasterror();
					return -1;
				}
			}
		}
		return 1;
	}
}
