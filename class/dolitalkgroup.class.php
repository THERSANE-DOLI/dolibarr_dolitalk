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
 * \file    class/dolitalkgroup.class.php
 * \ingroup dolitalk
 * \brief   Groups of DoliTalk: creation, members, roles, archive, link with a group of users of Dolibarr
 */

require_once __DIR__.'/dolitalkconversation.class.php';
require_once __DIR__.'/../lib/dolitalk.lib.php';

/**
 * A group is a conversation of type « group » with a name and members, made in two ways (§3.6 of the analysis):
 * - by picking colleagues: its members are fixed, its administrators add or remove people later;
 * - from a group of users of Dolibarr (fk_usergroup): it follows that group. A user put in the group of users joins,
 *   a user taken out of it leaves (trigger USER_MODIFY, then a planned pass for the rest: right given, user enabled
 *   again). Leaving by himself is remembered: the link never brings him back, only his own « Join » does.
 *
 * Who does what:
 * - every member reads, writes, leaves;
 * - an administrator of the group (role admin) renames it, adds and removes members, names other administrators,
 *   archives it;
 * - a user with the right « Manage all the groups » does the same on every group of the entity, without reading its
 *   messages when he is not a member.
 *
 * Why a member left (left_reason): self (he left, may join again), removed (by an administrator), usergroup (taken out
 * of the linked group of users, back when he is put in again).
 */
class DoliTalkGroup
{
	/** Length of a name at most */
	const LABEL_MAX = 100;

	/** Members of a group at most (a group of users is cut there too) */
	const MEMBERS_MAX = 500;

	/** @var DoliDB */
	protected $db;

	/** @var string Code of the last error */
	public $error = '';

	/** @var string Output of the planned job */
	public $output = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param string $label Name typed
	 * @return string       Name kept: one line, spaces tidied, cut to LABEL_MAX
	 */
	public static function cleanLabel($label)
	{
		$label = trim(preg_replace('/\s+/u', ' ', (string) $label));

		// The column holds 255 characters once the emojis are encoded
		return dolitalkTextFit(dol_substr($label, 0, self::LABEL_MAX, 'UTF-8'), 255);
	}

	/**
	 * A group of the current entity
	 *
	 * @param int $conversationId Conversation
	 * @return object|null        Row (rowid, type, label, fk_usergroup, archived, fk_user_creat, datec)
	 */
	public function fetchGroup($conversationId)
	{
		global $conf;

		if ((int) $conversationId <= 0) {
			return null;
		}
		$row = $this->db->getRow("SELECT rowid, entity, type, label, fk_usergroup, archived, fk_user_creat, fk_last_message, datec FROM ".$this->db->prefix()."talk_conversation"
			." WHERE rowid = ".((int) $conversationId)." AND entity = ".((int) $conf->entity)." AND type = 'group'");
		if (is_object($row)) {
			$row->label = dolitalkTextFromDb($row->label);
		}

		return is_object($row) ? $row : null;
	}

	/**
	 * @param int $conversationId Conversation
	 * @return array<int,object>  Member rows by user (left or not)
	 */
	public function memberRows($conversationId)
	{
		$rows = $this->db->getRows("SELECT rowid, fk_user, role, source, date_join, date_left, left_reason FROM ".$this->db->prefix()."talk_member"
			." WHERE fk_conversation = ".((int) $conversationId)." ORDER BY date_join, rowid LIMIT ".(self::MEMBERS_MAX * 4));
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[(int) $r->fk_user] = $r;
		}

		return $out;
	}

	/**
	 * What a user may do on a group
	 *
	 * @param User        $user  User
	 * @param object|null $group Row of the group
	 * @return array{member:bool,admin:bool,manage:bool,manager:bool,left:string} member: active member; admin:
	 *              administrator of the group; manage: may change it (admin or manager); manager: right « Manage all the
	 *              groups »; left: why he left ('' when he did not)
	 */
	public function rightsOf(User $user, $group)
	{
		$out = array('member' => false, 'admin' => false, 'manage' => false, 'manager' => false, 'left' => '');
		if (!$group || !DoliTalkAccess::can($user, 'messaging')) {
			return $out;
		}
		$m = $this->db->getRow("SELECT role, date_left, left_reason FROM ".$this->db->prefix()."talk_member WHERE fk_conversation = ".((int) $group->rowid)." AND fk_user = ".((int) $user->id));
		if (is_object($m)) {
			$out['member'] = $m->date_left === null;
			$out['admin'] = $out['member'] && $m->role === 'admin';
			$out['left'] = $m->date_left === null ? '' : (string) $m->left_reason;
		}
		$out['manager'] = DoliTalkAccess::can($user, 'groups_manage');
		$out['manage'] = $out['admin'] || $out['manager'];

		return $out;
	}

	/**
	 * Groups of users of the entity, with the number of their users who may use the messaging
	 *
	 * @return array<int,array{id:int,label:string,count:int}>
	 */
	public function userGroups()
	{
		global $conf;

		$p = $this->db->prefix();
		$rows = $this->db->getRows("SELECT g.rowid, g.nom FROM ".$p."usergroup as g WHERE g.entity IN (".getEntity('usergroup').") ORDER BY g.nom LIMIT 500");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $g) {
			$out[] = array('id' => (int) $g->rowid, 'label' => (string) $g->nom, 'count' => count($this->userGroupMembers((int) $g->rowid, true)));
		}

		return $out;
	}

	/**
	 * Users of a group of users in the current entity
	 *
	 * @param int  $usergroupId Group of users
	 * @param bool $allowed     Only those who may use the messaging now
	 * @return int[]
	 */
	public function userGroupMembers($usergroupId, $allowed)
	{
		global $conf;

		$rows = $this->db->getRows("SELECT ugu.fk_user FROM ".$this->db->prefix()."usergroup_user as ugu WHERE ugu.fk_usergroup = ".((int) $usergroupId)." AND ugu.entity = ".((int) $conf->entity)." LIMIT ".self::MEMBERS_MAX);
		$ids = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$ids[] = (int) $r->fk_user;
		}

		return $allowed ? DoliTalkAccess::allowedUsers($this->db, $ids, 'messaging') : $ids;
	}

	/**
	 * @param int $usergroupId Group of users
	 * @return object|null     Row (rowid, nom) when it is a group of users of the entity
	 */
	protected function fetchUserGroup($usergroupId)
	{
		if ((int) $usergroupId <= 0) {
			return null;
		}
		$row = $this->db->getRow("SELECT rowid, nom FROM ".$this->db->prefix()."usergroup WHERE rowid = ".((int) $usergroupId)." AND entity IN (".getEntity('usergroup').")");

		return is_object($row) ? $row : null;
	}

	// ---------- Creation ----------

	/**
	 * Make a group: the user is its first administrator
	 *
	 * @param User   $user        User (right « Create groups »)
	 * @param string $label       Name
	 * @param int[]  $userIds     Colleagues picked (way 1)
	 * @param int    $usergroupId Group of users followed (way 2), 0 for none
	 * @return int                Id of the conversation, < 0 on error ($this->error)
	 */
	public function create(User $user, $label, array $userIds, $usergroupId = 0)
	{
		global $conf;

		$this->error = '';
		if (!DoliTalkAccess::can($user, 'messaging') || !DoliTalkAccess::can($user, 'groups_create')) {
			$this->error = 'forbidden';
			return -1;
		}
		$label = self::cleanLabel($label);
		if ($label === '') {
			$this->error = 'label';
			return -1;
		}
		$linked = null;
		if ((int) $usergroupId > 0) {
			$linked = $this->fetchUserGroup($usergroupId);
			if (!$linked) {
				$this->error = 'usergroup';
				return -1;
			}
			$members = $this->userGroupMembers((int) $linked->rowid, true);
			$source = 'usergroup';
		} else {
			$members = DoliTalkAccess::allowedUsers($this->db, array_slice($userIds, 0, self::MEMBERS_MAX), 'messaging');
			$source = 'manual';
		}
		$members = array_values(array_diff($members, array((int) $user->id)));
		if (!$members) {
			$this->error = 'no_member';
			return -1;
		}

		$p = $this->db->prefix();
		$this->db->begin();
		$sql = "INSERT INTO ".$p."talk_conversation (entity, type, elementtype, fk_element, label, fk_usergroup, fk_user_creat, datec) VALUES ("
			.((int) $conf->entity).", 'group', NULL, NULL, '".$this->db->escape(dolitalkTextToDb($label))."', ".($linked ? (int) $linked->rowid : "NULL").", ".((int) $user->id).", '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			return $this->sqlError();
		}
		$cid = (int) $this->db->last_insert_id($p.'talk_conversation');
		// The creator: administrator; in the group of users or not, he was not brought by the link
		$ok = $this->addRow($cid, (int) $user->id, 'manual', 'admin');
		foreach ($members as $uid) {
			$ok = $ok && $this->addRow($cid, $uid, $source, 'member');
		}
		if (!$ok) {
			return $this->sqlError();
		}
		$this->db->commit();
		$this->ring($cid, array_merge(array((int) $user->id), $members), $user);

		return $cid;
	}

	// ---------- Changes ----------

	/**
	 * Rename a group
	 *
	 * @param User   $user           User (admin of the group or manager)
	 * @param int    $conversationId Group
	 * @param string $label          New name
	 * @return int                   1, < 0 on error
	 */
	public function rename(User $user, $conversationId, $label)
	{
		$group = $this->changeable($user, $conversationId);
		if (!$group) {
			return -1;
		}
		$label = self::cleanLabel($label);
		if ($label === '') {
			$this->error = 'label';
			return -1;
		}
		if (!$this->db->query("UPDATE ".$this->db->prefix()."talk_conversation SET label = '".$this->db->escape(dolitalkTextToDb($label))."' WHERE rowid = ".((int) $group->rowid))) {
			return $this->sqlError(false);
		}
		$this->ring((int) $group->rowid, array(), $user);

		return 1;
	}

	/**
	 * Archive a group (read only, out of the list of the active ones) or bring it back
	 *
	 * @param User $user           User (admin of the group or manager)
	 * @param int  $conversationId Group
	 * @param bool $on             Archived
	 * @return int                 1, < 0 on error
	 */
	public function archive(User $user, $conversationId, $on)
	{
		$group = $this->changeable($user, $conversationId);
		if (!$group) {
			return -1;
		}
		if (!$this->db->query("UPDATE ".$this->db->prefix()."talk_conversation SET archived = ".($on ? 1 : 0)." WHERE rowid = ".((int) $group->rowid))) {
			return $this->sqlError(false);
		}
		$this->ring((int) $group->rowid, array(), $user);

		return 1;
	}

	/**
	 * Add colleagues to a group (also those who left: an administrator brings them back)
	 *
	 * @param User  $user           User (admin of the group or manager)
	 * @param int   $conversationId Group
	 * @param int[] $userIds        Colleagues
	 * @return int                  Members added, < 0 on error
	 */
	public function addMembers(User $user, $conversationId, array $userIds)
	{
		$group = $this->changeable($user, $conversationId);
		if (!$group) {
			return -1;
		}
		$rows = $this->memberRows((int) $group->rowid);
		$active = 0;
		foreach ($rows as $r) {
			$active += $r->date_left === null ? 1 : 0;
		}
		$ids = DoliTalkAccess::allowedUsers($this->db, $userIds, 'messaging');
		// « Manage all the groups » administers a group, never reads it: a manager who is not a member does not add
		// himself (an administrator of the group does it) (John, 2026-12-01, audit DTALK-005)
		if (!isset($rows[(int) $user->id]) || $rows[(int) $user->id]->date_left !== null) {
			$ids = array_values(array_diff($ids, array((int) $user->id)));
		}
		$added = array();
		$this->db->begin();
		foreach ($ids as $uid) {
			if (isset($rows[$uid]) && $rows[$uid]->date_left === null) {
				continue;
			}
			if ($active >= self::MEMBERS_MAX) {
				break;
			}
			// Added by hand: manual, even when he is also in the linked group of users
			if (!$this->addRow((int) $group->rowid, $uid, 'manual', 'member')) {
				return $this->sqlError();
			}
			$added[] = $uid;
			$active++;
		}
		$this->db->commit();
		if ($added) {
			$this->ring((int) $group->rowid, array(), $user);
		}

		return count($added);
	}

	/**
	 * Take a member out of a group (he may not join again by himself)
	 *
	 * @param User $user           User (admin of the group or manager)
	 * @param int  $conversationId Group
	 * @param int  $memberId       Member
	 * @return int                 1, < 0 on error
	 */
	public function removeMember(User $user, $conversationId, $memberId)
	{
		$group = $this->changeable($user, $conversationId);
		if (!$group) {
			return -1;
		}
		if ((int) $memberId === (int) $user->id) {
			// Himself: he leaves
			$this->error = 'self';
			return -1;
		}
		if (!$this->leaveRow((int) $group->rowid, (int) $memberId, 'removed')) {
			$this->error = $this->error ?: 'not_member';
			return -1;
		}
		$this->ensureAdmin((int) $group->rowid);
		$this->ring((int) $group->rowid, array((int) $memberId), $user);

		return 1;
	}

	/**
	 * Name a member administrator of the group, or a simple member again (one administrator at least stays)
	 *
	 * @param User   $user           User (admin of the group or manager)
	 * @param int    $conversationId Group
	 * @param int    $memberId       Member
	 * @param string $role           admin or member
	 * @return int                   1, < 0 on error
	 */
	public function setRole(User $user, $conversationId, $memberId, $role)
	{
		$group = $this->changeable($user, $conversationId);
		if (!$group) {
			return -1;
		}
		if (!in_array($role, array('admin', 'member'), true)) {
			$this->error = 'bad_value';
			return -1;
		}
		$rows = $this->memberRows((int) $group->rowid);
		if (!isset($rows[(int) $memberId]) || $rows[(int) $memberId]->date_left !== null) {
			$this->error = 'not_member';
			return -1;
		}
		if ($role === 'member' && $rows[(int) $memberId]->role === 'admin' && count($this->activeAdmins($rows)) < 2) {
			$this->error = 'last_admin';
			return -1;
		}
		if (!$this->db->query("UPDATE ".$this->db->prefix()."talk_member SET role = '".$this->db->escape($role)."' WHERE rowid = ".((int) $rows[(int) $memberId]->rowid))) {
			return $this->sqlError(false);
		}
		$this->ring((int) $group->rowid, array(), $user);

		return 1;
	}

	/**
	 * The user leaves a group (remembered: a linked group of users never brings him back)
	 *
	 * @param User $user           User
	 * @param int  $conversationId Group
	 * @return int                 1, < 0 on error
	 */
	public function leave(User $user, $conversationId)
	{
		$this->error = '';
		$group = $this->fetchGroup($conversationId);
		if (!$group || !$this->leaveRow((int) $group->rowid, (int) $user->id, 'self')) {
			$this->error = $this->error ?: 'not_member';
			return -1;
		}
		$this->ensureAdmin((int) $group->rowid);
		$this->ring((int) $group->rowid, array((int) $user->id), $user);

		return 1;
	}

	/**
	 * The user joins again a group he left himself
	 *
	 * @param User $user           User
	 * @param int  $conversationId Group
	 * @return int                 1, < 0 on error
	 */
	public function rejoin(User $user, $conversationId)
	{
		$this->error = '';
		$group = $this->fetchGroup($conversationId);
		$rights = $this->rightsOf($user, $group);
		if (!$group || $rights['left'] !== 'self') {
			$this->error = 'forbidden';
			return -1;
		}
		if ((int) $group->archived) {
			$this->error = 'archived';
			return -1;
		}
		if (!$this->addRow((int) $group->rowid, (int) $user->id, null, 'member')) {
			return $this->sqlError(false);
		}
		$this->ring((int) $group->rowid, array(), $user);

		return 1;
	}

	// ---------- Reading ----------

	/**
	 * What the screen of a group shows: name, link, members, what the user may do. Never its messages.
	 *
	 * @param User $user           User (member, or manager)
	 * @param int  $conversationId Group
	 * @return array<string,mixed>|null Null when he may not see it
	 */
	public function info(User $user, $conversationId)
	{
		$group = $this->fetchGroup($conversationId);
		$rights = $this->rightsOf($user, $group);
		if (!$group || (!$rights['member'] && !$rights['manager'])) {
			return null;
		}
		$rows = $this->memberRows((int) $group->rowid);
		$active = array();
		foreach ($rows as $uid => $r) {
			if ($r->date_left === null) {
				$active[] = $uid;
			}
		}
		$allowed = array_flip(DoliTalkAccess::allowedUsers($this->db, $active, 'messaging'));
		$members = array();
		foreach ($active as $uid) {
			$members[] = array(
				'id' => $uid,
				'role' => (string) $rows[$uid]->role,
				'source' => (string) $rows[$uid]->source,
				// Lost his access: still listed, greyed, receives nothing
				'gone' => !isset($allowed[$uid]),
			);
		}
		// Administrators first, then by name in the browser
		usort($members, function ($a, $b) {
			return ($a['role'] === 'admin' ? 0 : 1) - ($b['role'] === 'admin' ? 0 : 1);
		});
		$linked = $group->fk_usergroup ? $this->fetchUserGroup((int) $group->fk_usergroup) : null;

		return array(
			'id' => (int) $group->rowid,
			'label' => (string) $group->label,
			'archived' => (int) $group->archived > 0,
			'usergroup' => $linked ? array('id' => (int) $linked->rowid, 'label' => (string) $linked->nom) : null,
			'members' => $members,
			'me' => $rights,
		);
	}

	/**
	 * Every group of the entity, for a user with the right « Manage all the groups » (names and counts only)
	 *
	 * @param User $user User
	 * @return array<int,array<string,mixed>>|null Null without the right
	 */
	public function allGroups(User $user)
	{
		global $conf;

		if (!DoliTalkAccess::can($user, 'messaging') || !DoliTalkAccess::can($user, 'groups_manage')) {
			return null;
		}
		$p = $this->db->prefix();
		$rows = $this->db->getRows("SELECT c.rowid, c.label, c.archived, c.fk_usergroup, g.nom AS usergroup_label,"
			." (SELECT COUNT(m.rowid) FROM ".$p."talk_member as m WHERE m.fk_conversation = c.rowid AND m.date_left IS NULL) AS members,"
			." (SELECT COUNT(x.rowid) FROM ".$p."talk_member as x WHERE x.fk_conversation = c.rowid AND x.fk_user = ".((int) $user->id)." AND x.date_left IS NULL) AS mine"
			." FROM ".$p."talk_conversation as c LEFT JOIN ".$p."usergroup as g ON g.rowid = c.fk_usergroup"
			." WHERE c.entity = ".((int) $conf->entity)." AND c.type = 'group' ORDER BY c.archived, c.label LIMIT 1000");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[] = array(
				'id' => (int) $r->rowid,
				'label' => dolitalkTextFromDb($r->label),
				'archived' => (int) $r->archived > 0,
				'usergroup' => $r->usergroup_label !== null ? (string) $r->usergroup_label : '',
				'members' => (int) $r->members,
				'mine' => (int) $r->mine > 0,
			);
		}

		return $out;
	}

	// ---------- Link with the groups of users ----------

	/**
	 * A user was put in a group of users or taken out of it (trigger USER_MODIFY): the linked groups follow
	 *
	 * @param User $author      User who did it
	 * @param int  $userId      User moved
	 * @param int  $usergroupId Group of users
	 * @param bool $added       Put in (true) or taken out (false)
	 * @return int              Changes made
	 */
	public function onUserGroupChange(User $author, $userId, $usergroupId, $added)
	{
		global $conf;

		$rows = $this->db->getRows("SELECT rowid FROM ".$this->db->prefix()."talk_conversation WHERE entity = ".((int) $conf->entity)." AND type = 'group' AND archived = 0 AND fk_usergroup = ".((int) $usergroupId)." LIMIT 1000");
		$n = 0;
		foreach (is_array($rows) ? $rows : array() as $r) {
			$n += $this->syncGroup($author, (int) $r->rowid, (int) $userId);
		}

		return $n;
	}

	/**
	 * A group of users was removed: its discussions stay with their members, the link is cut
	 *
	 * @param int $usergroupId Group of users
	 * @return bool
	 */
	public function onUserGroupDeleted($usergroupId)
	{
		return (bool) $this->db->query("UPDATE ".$this->db->prefix()."talk_conversation SET fk_usergroup = NULL WHERE type = 'group' AND fk_usergroup = ".((int) $usergroupId));
	}

	/**
	 * Planned pass: every linked group of the entity follows its group of users (rights given or taken, users enabled
	 * again, changes made while the module was off). Method of a planned job of Dolibarr.
	 *
	 * @return int 0 when done (planned job), < 0 on error
	 */
	public function syncAll()
	{
		global $conf, $user;

		$this->output = '';
		if (!DoliTalkAccess::serving()) {
			return 0;
		}
		$rows = $this->db->getRows("SELECT c.rowid, c.fk_usergroup FROM ".$this->db->prefix()."talk_conversation as c WHERE c.entity = ".((int) $conf->entity)." AND c.type = 'group' AND c.archived = 0 AND c.fk_usergroup IS NOT NULL AND c.fk_usergroup > 0 LIMIT 5000");
		$groups = 0;
		$changes = 0;
		foreach (is_array($rows) ? $rows : array() as $r) {
			if (!$this->fetchUserGroup((int) $r->fk_usergroup)) {
				// Removed while the module was off
				$this->onUserGroupDeleted((int) $r->fk_usergroup);
				continue;
			}
			$changes += $this->syncGroup($user, (int) $r->rowid);
			$groups++;
		}
		$this->output = $groups.' linked group(s), '.$changes.' change(s)';

		return 0;
	}

	/**
	 * One linked group follows its group of users
	 *
	 * - in the group of users with the right, not a member: joins (unless he left by himself or was removed);
	 * - brought by the link, no longer in the group of users: leaves (back when put in again).
	 * A user in the group of users who lost the right stays a member: he receives nothing (DoliTalkAccess) and comes
	 * back as he was when the right is given again.
	 *
	 * @param User $author Who did it (for the real time service)
	 * @param int  $cid    Group
	 * @param int  $only   Only this user (0: all)
	 * @return int         Changes made
	 */
	public function syncGroup($author, $cid, $only = 0)
	{
		$group = $this->fetchGroup($cid);
		if (!$group || !$group->fk_usergroup || (int) $group->archived) {
			return 0;
		}
		$inGroup = array_flip($this->userGroupMembers((int) $group->fk_usergroup, false));
		$wanted = array_flip(DoliTalkAccess::allowedUsers($this->db, array_keys($inGroup), 'messaging'));
		$rows = $this->memberRows($cid);
		$touched = array();
		$this->db->begin();
		foreach (array_keys($wanted) as $uid) {
			if ($only && $uid !== (int) $only) {
				continue;
			}
			$r = isset($rows[$uid]) ? $rows[$uid] : null;
			if ($r && ($r->date_left === null || in_array($r->left_reason, array('self', 'removed'), true))) {
				continue;
			}
			if (!$this->addRow($cid, $uid, 'usergroup', 'member')) {
				$this->db->rollback();
				return 0;
			}
			$touched[] = $uid;
		}
		foreach ($rows as $uid => $r) {
			if (($only && $uid !== (int) $only) || $r->date_left !== null || $r->source !== 'usergroup' || isset($inGroup[$uid])) {
				continue;
			}
			$this->leaveRow($cid, $uid, 'usergroup');
			$touched[] = $uid;
		}
		$this->db->commit();
		if ($touched) {
			$this->ensureAdmin($cid);
			if ($author instanceof User) {
				$this->ring($cid, $touched, $author);
			}
		}

		return count($touched);
	}

	// ---------- Inside ----------

	/**
	 * The group, when the user may change it
	 *
	 * @param User $user           User
	 * @param int  $conversationId Group
	 * @return object|null
	 */
	protected function changeable(User $user, $conversationId)
	{
		$this->error = '';
		$group = $this->fetchGroup($conversationId);
		if (!$group) {
			$this->error = 'not_found';
			return null;
		}
		$rights = $this->rightsOf($user, $group);
		if (!$rights['manage']) {
			$this->error = 'forbidden';
			return null;
		}

		return $group;
	}

	/**
	 * Make the member row of a user, or bring back the one of a user who left
	 *
	 * @param int         $cid    Group
	 * @param int         $userId User
	 * @param string|null $source manual, usergroup; null keeps the one of the row
	 * @param string      $role   admin, member
	 * @return bool
	 */
	protected function addRow($cid, $userId, $source, $role)
	{
		$p = $this->db->prefix();
		$now = "'".$this->db->idate(dol_now())."'";
		$row = $this->db->getRow("SELECT rowid FROM ".$p."talk_member WHERE fk_conversation = ".((int) $cid)." AND fk_user = ".((int) $userId));
		if (is_object($row)) {
			// Back in the group: what happened while he was away is not unread
			$last = $this->db->getRow("SELECT fk_last_message FROM ".$p."talk_conversation WHERE rowid = ".((int) $cid));
			return (bool) $this->db->query("UPDATE ".$p."talk_member SET date_left = NULL, left_reason = NULL, role = '".$this->db->escape($role)."', date_join = ".$now
				.($source !== null ? ", source = '".$this->db->escape($source)."'" : '')
				.", fk_last_read = ".(is_object($last) ? (int) $last->fk_last_message : 0)." WHERE rowid = ".((int) $row->rowid));
		}
		// A new member reads what is written from now on, the history stays to scroll
		$last = $this->db->getRow("SELECT fk_last_message FROM ".$p."talk_conversation WHERE rowid = ".((int) $cid));

		return (bool) $this->db->query("INSERT INTO ".$p."talk_member (fk_conversation, fk_user, role, source, date_join, fk_last_read) VALUES ("
			.((int) $cid).", ".((int) $userId).", '".$this->db->escape($role)."', '".$this->db->escape($source !== null ? $source : 'manual')."', ".$now.", ".(is_object($last) ? (int) $last->fk_last_message : 0).")");
	}

	/**
	 * A member leaves
	 *
	 * @param int    $cid    Group
	 * @param int    $userId User
	 * @param string $reason self, removed, usergroup
	 * @return bool          False when he was not a member
	 */
	protected function leaveRow($cid, $userId, $reason)
	{
		$sql = "UPDATE ".$this->db->prefix()."talk_member SET date_left = '".$this->db->idate(dol_now())."', left_reason = '".$this->db->escape($reason)."', role = 'member'"
			." WHERE fk_conversation = ".((int) $cid)." AND fk_user = ".((int) $userId)." AND date_left IS NULL";
		$res = $this->db->query($sql);

		return $res && $this->db->affected_rows($res) > 0;
	}

	/**
	 * @param array<int,object> $rows Member rows
	 * @return int[]                  Active administrators
	 */
	protected function activeAdmins(array $rows)
	{
		$out = array();
		foreach ($rows as $uid => $r) {
			if ($r->date_left === null && $r->role === 'admin') {
				$out[] = $uid;
			}
		}

		return $out;
	}

	/**
	 * A group keeps an administrator: when the last one left, the oldest member who may still use the messaging
	 * becomes one
	 *
	 * @param int $cid Group
	 * @return void
	 */
	protected function ensureAdmin($cid)
	{
		$rows = $this->memberRows($cid);
		$active = array();
		foreach ($rows as $uid => $r) {
			if ($r->date_left === null) {
				$active[] = $uid;
			}
		}
		$allowed = DoliTalkAccess::allowedUsers($this->db, $active, 'messaging');
		if (!$allowed || array_intersect($this->activeAdmins($rows), $allowed)) {
			return;
		}
		// memberRows() is ordered by date of joining
		foreach ($rows as $uid => $r) {
			if ($r->date_left === null && in_array($uid, $allowed, true)) {
				$this->db->query("UPDATE ".$this->db->prefix()."talk_member SET role = 'admin' WHERE rowid = ".((int) $r->rowid));
				return;
			}
		}
	}

	/**
	 * Tell the members (and those who just left) that the group changed: event « member », numbers only
	 *
	 * @param int   $cid    Group
	 * @param int[] $also   Users told too (left or removed)
	 * @param User  $author Who did it
	 * @return void
	 */
	protected function ring($cid, array $also, User $author)
	{
		if (!dolitalkRealtimeActive()) {
			return;
		}
		$conv = new DoliTalkConversation($this->db);
		$ids = array_unique(array_merge($conv->receivers($cid, 'group'), array_map('intval', $also)));
		$topics = array();
		foreach ($ids as $uid) {
			$topics[] = 'user/'.((int) $uid);
		}
		if ($topics) {
			realtimePublish('talk', $topics, 'member', array('c' => (int) $cid, 'k' => 'group'), $author);
		}
	}

	/**
	 * @param bool $rollback Roll back the transaction begun
	 * @return int           -1
	 */
	protected function sqlError($rollback = true)
	{
		$this->error = 'sql';
		dol_syslog(__CLASS__.' '.$this->db->lasterror(), LOG_ERR);
		if ($rollback) {
			$this->db->rollback();
		}

		return -1;
	}
}
