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
require_once __DIR__.'/../lib/dolitalk.lib.php';

/**
 * A conversation: the thread of a card (type object), a direct conversation (direct) or a group (group, see
 * DoliTalkGroup).
 *
 * Thread of a card: no member row for every possible reader; a row is made at the first action of a user (read,
 * write): his read state, and he receives the events of the thread from then on.
 *
 * Direct conversation: one per pair of users and per entity, made at the first message with both members. Its
 * column elementtype holds the pair (« users_<smaller id>_<larger id> », fk_element 0): the unique key of the table
 * then forbids a second one, even when both users write their first message at the same time.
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

	// ---------- Direct conversations ----------

	/**
	 * @param int $a User
	 * @param int $b Other user
	 * @return string Value of elementtype of their direct conversation
	 */
	public static function pairKey($a, $b)
	{
		return 'users_'.min((int) $a, (int) $b).'_'.max((int) $a, (int) $b);
	}

	/**
	 * The direct conversation of two users in the entity
	 *
	 * @param int $a User
	 * @param int $b Other user
	 * @return object|null Row of the conversation, null when they never wrote to each other
	 */
	public function findDirect($a, $b)
	{
		global $conf;

		if ((int) $a <= 0 || (int) $b <= 0 || (int) $a === (int) $b) {
			return null;
		}
		$row = $this->db->getRow("SELECT rowid, entity, type, elementtype, fk_element, fk_last_message, archived FROM ".$this->db->prefix()."talk_conversation WHERE entity = ".((int) $conf->entity)." AND type = 'direct' AND elementtype = '".$this->db->escape(self::pairKey($a, $b))."' AND fk_element = 0");

		return is_object($row) ? $row : null;
	}

	/**
	 * The direct conversation of two users, made with its two members at the first message
	 *
	 * @param User $user    Author of the first message
	 * @param int  $otherId Other user
	 * @return int          Id of the conversation, < 0 on error
	 */
	public function directFor(User $user, $otherId)
	{
		global $conf;

		$found = $this->findDirect((int) $user->id, (int) $otherId);
		if (!$found) {
			$sql = "INSERT INTO ".$this->db->prefix()."talk_conversation (entity, type, elementtype, fk_element, fk_user_creat, datec) VALUES ("
				.((int) $conf->entity).", 'direct', '".$this->db->escape(self::pairKey((int) $user->id, (int) $otherId))."', 0, ".((int) $user->id).", '".$this->db->idate(dol_now())."')";
			// Made meanwhile by the other user (unique key): his one is used
			$this->db->query($sql);
			$found = $this->findDirect((int) $user->id, (int) $otherId);
			if (!$found) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}
		$cid = (int) $found->rowid;
		if ($this->ensureMember($cid, (int) $user->id) < 0 || $this->ensureMember($cid, (int) $otherId) < 0) {
			return -1;
		}

		return $cid;
	}

	/**
	 * A direct conversation or a group the user may read now: right to use the messaging, member who did not leave,
	 * same entity. The thread of a card is never reached this way (its key and the object are checked instead).
	 *
	 * @param User $user           User
	 * @param int  $conversationId Conversation
	 * @return object|null         Row of the conversation
	 */
	public function forUser(User $user, $conversationId)
	{
		global $conf;

		if ((int) $conversationId <= 0 || !DoliTalkAccess::can($user, 'messaging')) {
			return null;
		}
		$p = $this->db->prefix();
		$row = $this->db->getRow("SELECT c.rowid, c.entity, c.type, c.elementtype, c.fk_element, c.label, c.fk_last_message, c.archived FROM ".$p."talk_conversation as c"
			." INNER JOIN ".$p."talk_member as m ON m.fk_conversation = c.rowid AND m.fk_user = ".((int) $user->id)." AND m.date_left IS NULL"
			." WHERE c.rowid = ".((int) $conversationId)." AND c.entity = ".((int) $conf->entity)." AND c.type IN ('direct', 'group')");
		if (is_object($row)) {
			$row->label = $row->label !== null ? dolitalkTextFromDb($row->label) : null;
		}

		return is_object($row) ? $row : null;
	}

	/**
	 * The other member of a direct conversation
	 *
	 * @param object $conversation Row of the conversation (elementtype)
	 * @param int    $me           User
	 * @return int                 0 when not a direct conversation of this user
	 */
	public static function otherOf($conversation, $me)
	{
		if (!is_object($conversation) || $conversation->type !== 'direct' || !preg_match('/^users_(\d+)_(\d+)$/', (string) $conversation->elementtype, $m)) {
			return 0;
		}
		if ((int) $m[1] === (int) $me) {
			return (int) $m[2];
		}

		return (int) $m[2] === (int) $me ? (int) $m[1] : 0;
	}

	/**
	 * The conversations of the tab « Conversations »: direct conversations of the user with at least one message, his
	 * groups (archived or left by himself included), the threads of cards he follows and may still read, the last
	 * message, the unread count
	 *
	 * @param User $user  User
	 * @param int  $limit Conversations at most
	 * @return array<int,array<string,mixed>> Most recent first
	 */
	public function summary(User $user, $limit = 100)
	{
		global $conf;

		$p = $this->db->prefix();
		$me = (int) $user->id;
		// Groups are listed from their creation (even without a message), archived ones and the ones he left by himself
		// too (read only, « Join » for the latter)
		$rows = $this->db->getRows("SELECT c.rowid, c.type, c.elementtype, c.fk_element, c.label, c.archived, c.datec, c.fk_last_message, m.fk_last_read, m.muted, m.date_left, m.role, m.date_proof, lm.fk_user AS last_user, lm.body AS last_body, lm.datec AS last_date, lm.date_delete AS last_deleted,"
			." (SELECT COUNT(x.rowid) FROM ".$p."talk_message as x WHERE x.fk_conversation = c.rowid AND x.rowid > m.fk_last_read AND x.fk_user <> ".$me." AND x.date_delete IS NULL) AS unread,"
			." (SELECT COUNT(f.rowid) FROM ".$p."talk_file as f WHERE f.fk_message = c.fk_last_message) AS last_files,"
			." (SELECT COUNT(k.rowid) FROM ".$p."talk_call as k WHERE k.fk_message = c.fk_last_message) AS last_call"
			." FROM ".$p."talk_member as m INNER JOIN ".$p."talk_conversation as c ON c.rowid = m.fk_conversation"
			." LEFT JOIN ".$p."talk_message as lm ON lm.rowid = c.fk_last_message"
			." WHERE m.fk_user = ".$me." AND c.entity = ".((int) $conf->entity)
			." AND ((c.type = 'direct' AND m.date_left IS NULL AND c.fk_last_message > 0) OR (c.type = 'group' AND (m.date_left IS NULL OR m.left_reason = 'self'))"
			// Threads of cards he follows (he wrote in them or was mentioned): their card is opened from the list
			." OR (c.type = 'object' AND m.following = 1 AND m.date_left IS NULL AND c.fk_last_message > 0))"
			// A group he left: sorted at his departure, its later activity is not his any more (audit DTALK-003)
			." ORDER BY COALESCE(m.date_left, lm.datec, c.datec) DESC LIMIT ".max(1, min(500, (int) $limit)));
		$out = array();
		$others = array();
		$threads = DoliTalkAccess::can($user, 'threads');
		$refs = null;
		foreach (is_array($rows) ? $rows : array() as $r) {
			$card = null;
			if ($r->type === 'object') {
				// The right to read the object is checked again: a thread he may no longer read is left out
				if (!$threads || !DoliTalkAccess::canReadObject($user, (string) $r->elementtype, (int) $r->fk_element, (int) $this->db->jdate($r->date_proof))) {
					continue;
				}
				if ($refs === null) {
					require_once __DIR__.'/dolitalkrefs.class.php';
					$refs = new DoliTalkRefs($this->db);
				}
				$card = $refs->card((string) $r->elementtype, (int) $r->fk_element);
			}
			$with = self::otherOf($r, $me);
			if ($with) {
				$others[] = $with;
			}
			$left = $r->date_left !== null;
			if ($left) {
				// A group he left: the last message written before he left, never the ones after (audit DTALK-003)
				$before = $this->db->getRow("SELECT rowid, fk_user, body, datec, date_delete FROM ".$p."talk_message WHERE fk_conversation = ".((int) $r->rowid)
					// Strictly before: a message of the same second may be the first one after (the safe side)
					." AND datec < '".$this->db->idate($this->db->jdate($r->date_left))."' ORDER BY rowid DESC");
				$r->fk_last_message = is_object($before) ? (int) $before->rowid : 0;
				$r->last_user = is_object($before) ? (int) $before->fk_user : 0;
				$r->last_body = is_object($before) ? $before->body : null;
				$r->last_date = is_object($before) ? $before->datec : null;
				$r->last_deleted = is_object($before) ? $before->date_delete : null;
				$r->last_files = 0;
				$r->last_call = 0;
			}
			$deleted = $r->last_deleted !== null;
			$text = $deleted ? '' : dolitalkTextFromDb($r->last_body);
			$out[] = array(
				'id' => (int) $r->rowid,
				'type' => (string) $r->type,
				'label' => $card ? $card['label'] : dolitalkTextFromDb($r->label),
				// Thread of a card: the card where it is read (its key is given there)
				'url' => $card ? $card['url'] : '',
				'with' => $with,
				// Nothing new is counted in a group he left
				'unread' => $left ? 0 : (int) $r->unread,
				'muted' => (int) $r->muted > 0,
				'archived' => (int) $r->archived > 0,
				'left' => $left,
				'admin' => !$left && $r->role === 'admin',
				'last' => array(
					'id' => (int) $r->fk_last_message,
					'u' => (int) $r->last_user,
					// A group without a message yet: its creation
					'at' => (int) $this->db->jdate($r->last_date !== null ? $r->last_date : $r->datec),
					// A preview: the message itself is read when the conversation opens
					'text' => dol_trunc(preg_replace('/\s+/u', ' ', $text), 120, 'right', 'UTF-8', 1),
					'deleted' => $deleted,
					// Files of the last message (a message may be files only)
					'files' => $deleted ? 0 : (int) $r->last_files,
					// The last message is a call (lot T8)
					'call' => !$deleted && (int) $r->last_call > 0,
				),
			);
		}
		// A colleague who lost his access stays in the list, read only
		$allowed = array_flip(DoliTalkAccess::allowedUsers($this->db, $others, 'messaging'));
		foreach ($out as $i => $c) {
			$out[$i]['gone'] = $c['with'] > 0 && !isset($allowed[$c['with']]);
		}

		return $out;
	}

	/**
	 * Mute a conversation for a user (no sound, no head), or not
	 *
	 * @param int  $conversationId Conversation
	 * @param int  $userId         User
	 * @param bool $muted          Muted
	 * @return bool
	 */
	public function setMuted($conversationId, $userId, $muted)
	{
		return (bool) $this->db->query("UPDATE ".$this->db->prefix()."talk_member SET muted = ".($muted ? 1 : 0)." WHERE fk_conversation = ".((int) $conversationId)." AND fk_user = ".((int) $userId)." AND date_left IS NULL");
	}

	/**
	 * Follow the thread of a card (in the list « Conversations ») or not
	 *
	 * @param int  $conversationId Thread
	 * @param int  $userId         User
	 * @param bool $on             Followed
	 * @return bool
	 */
	public function setFollowing($conversationId, $userId, $on)
	{
		if ($this->ensureMember($conversationId, $userId) < 0) {
			return false;
		}

		return (bool) $this->db->query("UPDATE ".$this->db->prefix()."talk_member SET following = ".($on ? 1 : 0)." WHERE fk_conversation = ".((int) $conversationId)." AND fk_user = ".((int) $userId));
	}

	// ---------- Members ----------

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
	 * « Mark all as read » (0.22.0): each conversation of his list with unread messages, up to its last message known
	 * by the list (one arrived meanwhile stays unread), muted ones too
	 *
	 * @param User $user User
	 * @return array<int,object> Conversations whose reading moved: id => row of the conversation, last_read set (to tell
	 *                           the others as action=read does)
	 */
	public function markAllRead(User $user)
	{
		$out = array();
		foreach ($this->summary($user, 500) as $c) {
			if (empty($c['unread']) || empty($c['last']['id'])) {
				continue;
			}
			$row = $this->forUser($user, (int) $c['id']);
			if (!$row) {
				continue;
			}
			$before = $this->member((int) $row->rowid, (int) $user->id);
			$last = $this->markRead((int) $row->rowid, (int) $user->id, (int) $c['last']['id']);
			if ($last > 0 && (!$before || (int) $before->fk_last_read !== $last)) {
				$row->last_read = $last;
				$out[(int) $row->rowid] = $row;
			}
		}

		return $out;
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
	 * Messages of a conversation not deleted (the head of the thread of a card tells how many)
	 *
	 * @param int $conversationId Conversation
	 * @return int                Number of messages
	 */
	public function messageCount($conversationId)
	{
		$row = $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."talk_message WHERE fk_conversation = ".((int) $conversationId)." AND date_delete IS NULL");

		return is_object($row) ? (int) $row->n : 0;
	}

	/**
	 * He opened the card of the thread with a valid key: the proof of the objects out of the common list (audit
	 * DTALK-002). Written once an hour at most (the panel of a card asks every 20 s).
	 *
	 * @param int $conversationId Thread of a card
	 * @param int $userId         User
	 * @return void
	 */
	public function proveAccess($conversationId, $userId)
	{
		$now = dol_now();
		$this->db->query("UPDATE ".$this->db->prefix()."talk_member SET date_proof = '".$this->db->idate($now)."' WHERE fk_conversation = ".((int) $conversationId)
			." AND fk_user = ".((int) $userId)." AND (date_proof IS NULL OR date_proof < '".$this->db->idate($now - 3600)."')");
	}

	/**
	 * Last proofs of the members of a thread (proveAccess())
	 *
	 * @param int   $conversationId Thread of a card
	 * @param int[] $userIds        Users
	 * @return array<int,int>       User => timestamp (0: never)
	 */
	public function proofs($conversationId, array $userIds)
	{
		$out = array_fill_keys(array_map('intval', $userIds), 0);
		if (!$out || (int) $conversationId <= 0) {
			return $out;
		}
		$rows = $this->db->getRows("SELECT fk_user, date_proof FROM ".$this->db->prefix()."talk_member WHERE fk_conversation = ".((int) $conversationId)
			." AND fk_user IN (".implode(',', array_keys($out)).") LIMIT 10000");
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[(int) $r->fk_user] = $r->date_proof !== null ? (int) $this->db->jdate($r->date_proof) : 0;
		}

		return $out;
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
