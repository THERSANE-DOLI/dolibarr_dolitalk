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
 * \file    core/triggers/interface_99_modDoliTalk_DoliTalkTriggers.class.php
 * \ingroup dolitalk
 * \brief   Groups of DoliTalk linked to a group of users follow it
 */

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';

/**
 * - USER_MODIFY with the context newgroupid / oldgroupid (User::SetInGroup(), User::RemoveFromGroup(), Dolibarr 18
 *   and later): the user joins or leaves the groups linked to that group of users;
 * - USERGROUP_DELETE: the link of its groups is cut, their members stay.
 * Never blocks the action of Dolibarr: a failure is only logged (the planned pass catches up).
 */
class InterfaceDoliTalkTriggers extends DolibarrTriggers
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->name = preg_replace('/^Interface/i', '', get_class($this));
		$this->family = 'interface';
		$this->description = 'DoliTalk: groups linked to a group of users follow it';
		$this->version = self::VERSION_DOLIBARR;
		$this->picto = 'fa-comments';
	}

	/**
	 * @param string       $action Event
	 * @param CommonObject $object Object
	 * @param User         $user   User who did it
	 * @param Translate    $langs  Languages
	 * @param Conf         $conf   Configuration
	 * @return int                 0 (never blocks)
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if ($action !== 'USER_MODIFY' && $action !== 'USERGROUP_DELETE') {
			return 0;
		}
		require_once __DIR__.'/../../class/dolitalkgroup.class.php';
		if (!DoliTalkAccess::serving()) {
			return 0;
		}
		$groups = new DoliTalkGroup($this->db);
		if ($action === 'USERGROUP_DELETE') {
			$groups->onUserGroupDeleted((int) $object->id);
			return 0;
		}
		$context = isset($object->context) && is_array($object->context) ? $object->context : array();
		if (!empty($context['newgroupid'])) {
			$groups->onUserGroupChange($user, (int) $object->id, (int) $context['newgroupid'], true);
		} elseif (!empty($context['oldgroupid'])) {
			$groups->onUserGroupChange($user, (int) $object->id, (int) $context['oldgroupid'], false);
		}

		return 0;
	}
}
