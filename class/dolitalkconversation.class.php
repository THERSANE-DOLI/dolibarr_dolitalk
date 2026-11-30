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
 * \file    class/dolitalkconversation.class.php
 * \ingroup dolitalk
 * \brief   Conversations of DoliTalk and their members (read state)
 */

require_once __DIR__.'/dolitalkaccess.class.php';

/**
 * A conversation: the thread of a card (type object), a direct conversation (direct, T2) or a group (group, T3).
 *
 * Thread of a card: no member row for every possible reader; a row is made at the first action of a user (read,
 * write): his read state, and he receives the events of the thread from then on.
 */
class DoliTalkConversation
{
	/** Types of conversations */
	const TYPES = array('object', 'direct', 'group');

	/** @var DoliDB */
	protected $db;

	/** @var string */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * The thread of an object in the entity
	 *
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @return object|null    Row of the conversation, null when nobody wrote yet
	 */
	public function findThread($element, $id)
	{
		global $conf;

		$row = $this->db->getRow("SELECT rowid, entity, type, elementtype, fk_element, fk_last_message, archived FROM ".$this->db->prefix()."talk_conversation WHERE entity = ".((int) $conf->entity)." AND type = 'object' AND elementtype = '".$this->db->escape($element)."' AND fk_element = ".((int) $id));

		return is_object($row) ? $row : null;
	}

	/**
	 * The thread of an object, made at the first message
	 *
	 * @param User   $user    Author of the first message
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @return int            Id of the conversation, < 0 on error
	 */
	public function threadFor(User $user, $element, $id)
	{
		global $conf;

		$found = $this->findThread($element, $id);
		if ($found) {
			return (int) $found->rowid;
		}
		$sql = "INSERT INTO ".$this->db->prefix()."talk_conversation (entity, type, elementtype, fk_element, fk_user_creat, datec) VALUES ("
			.((int) $conf->entity).", 'object', '".$this->db->escape($element)."', ".((int) $id).", ".((int) $user->id).", '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			// Made meanwhile by another user (unique key): his one is used
			$found = $this->findThread($element, $id);
			if ($found) {
				return (int) $found->rowid;
			}
			$this->error = $this->db->lasterror();
			return -1;
		}

		return (int) $this->db->last_insert_id($this->db->prefix().'talk_conversation');
	}

	/**
	 * @param int $conversationId Conversation
	 * @param int $userId         User
	 * @return object|null        Row of the member (left or not)
	 */
	public function member($conversationId, $userId)
	{
		$row = $this->db->getRow("SELECT rowid, role, date_left, fk_last_read, muted, following FROM ".$this->db->prefix()."talk_member WHERE fk_conversation = ".((int) $conversationId)." AND fk_user = ".((int) $userId));

		return is_object($row) ? $row : null;
	}

	/**
	 * Make the member row of a user if missing (thread of a card: first read or write)
	 *
	 * @param int    $conversationId Conversation
	 * @param int    $userId         User
	 * @param string $source         manual or usergroup
	 * @return int                   Id of the row, < 0 on error
	 */
	public function ensureMember($conversationId, $userId, $source = 'manual')
	{
		$m = $this->member($conversationId, $userId);
		if ($m) {
			return (int) $m->rowid;
		}
		$sql = "INSERT INTO ".$this->db->prefix()."talk_member (fk_conversation, fk_user, role, source, date_join) VALUES ("
			.((int) $conversationId).", ".((int) $userId).", 'member', '".$this->db->escape($source)."', '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			$m = $this->member($conversationId, $userId);
			if ($m) {
				return (int) $m->rowid;
			}
			$this->error = $this->db->lasterror();
			return -1;
		}

		return (int) $this->db->last_insert_id($this->db->prefix().'talk_member');
	}

	/**
	 * The user has read up to a message (never goes back)
	 *
	 * @param int $conversationId Conversation
	 * @param int $userId         User
	 * @param int $messageId      Last message read
	 * @return int                Last message read now, < 0 on error
	 */
	public function markRead($conversationId, $userId, $messageId)
	{
		$p = $this->db->prefix();
		// Only a message of this conversation counts
		$row = $this->db->getRow("SELECT MAX(rowid) AS m FROM ".$p."talk_message WHERE fk_conversation = ".((int) $conversationId)." AND rowid <= ".((int) $messageId));
		$mid = is_object($row) ? (int) $row->m : 0;
		if ($this->ensureMember($conversationId, $userId) < 0) {
			return -1;
		}
		if ($mid > 0) {
			$this->db->query("UPDATE ".$p."talk_member SET fk_last_read = ".$mid." WHERE fk_conversation = ".((int) $conversationId)." AND fk_user = ".((int) $userId)." AND fk_last_read < ".$mid);
		}
		$m = $this->member($conversationId, $userId);

		return $m ? (int) $m->fk_last_read : 0;
	}

	/**
	 * Messages of the others not read yet by a user (all when he has no member row)
	 *
	 * @param int $conversationId Conversation
	 * @param int $userId         User
	 * @return int
	 */
	public function unreadCount($conversationId, $userId)
	{
		$m = $this->member($conversationId, $userId);
		$row = $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."talk_message WHERE fk_conversation = ".((int) $conversationId)
			." AND rowid > ".($m ? (int) $m->fk_last_read : 0)." AND fk_user <> ".((int) $userId)." AND date_delete IS NULL");

		return is_object($row) ? (int) $row->n : 0;
	}

	/**
	 * Users told of the events of a conversation: its members still there, who still have the right of its type
	 *
	 * @param int    $conversationId Conversation
	 * @param string $type           Type of the conversation
	 * @return int[]
	 */
	public function receivers($conversationId, $type)
	{
		$rows = $this->db->getRows("SELECT fk_user FROM ".$this->db->prefix()."talk_member WHERE fk_conversation = ".((int) $conversationId)." AND date_left IS NULL LIMIT 10000");
		$ids = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$ids[] = (int) $r->fk_user;
		}

		return DoliTalkAccess::allowedUsers($this->db, $ids, $type === 'object' ? 'threads' : 'messaging');
	}
}
