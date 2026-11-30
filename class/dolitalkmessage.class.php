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
 * \file    class/dolitalkmessage.class.php
 * \ingroup dolitalk
 * \brief   Messages of DoliTalk: write, change, remove, read, and the events of the real time service
 */

require_once __DIR__.'/dolitalkconversation.class.php';
require_once __DIR__.'/../lib/dolitalk.lib.php';

/**
 * Messages: plain text only (no HTML stored, escaped when shown). An author changes or removes his own messages; a
 * removed message keeps its place (« message removed »), its text is emptied.
 *
 * Events of the real time service (code « talk », numbers only, the text never goes through it): msg, edit, del,
 * read, mute, to the personal topics of the members of the conversation; typing, short-lived, by the push service only.
 */
class DoliTalkMessage
{
	/** Length of a message at most, in characters */
	const MAX_LENGTH = 4000;

	/** Messages given back by one call at most */
	const PAGE = 50;

	/** @var DoliDB */
	protected $db;

	/** @var string Error code: empty, too_long, rate, not_found, not_yours, sql */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Text of a message as stored: control characters removed (new lines and tabs kept), spaces around trimmed
	 *
	 * @param string $text Text typed
	 * @return string
	 */
	public static function clean($text)
	{
		$text = str_replace(array("\r\n", "\r"), "\n", (string) $text);
		$text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

		return trim($text);
	}

	/**
	 * @return int Messages a user may send per minute (TALK_SEND_PER_MINUTE, 20 by default)
	 */
	public static function sendLimit()
	{
		return max(1, getDolGlobalInt('TALK_SEND_PER_MINUTE', 20));
	}

	/**
	 * Write a message
	 *
	 * @param User   $user           Author
	 * @param object $conversation   Row of the conversation (rowid, type)
	 * @param string $text           Text
	 * @return int                   Id of the message, < 0 on error ($this->error)
	 */
	public function post(User $user, $conversation, $text)
	{
		$this->error = '';
		$text = self::clean($text);
		if ($text === '') {
			$this->error = 'empty';
			return -1;
		}
		if (dol_strlen($text) > self::MAX_LENGTH) {
			$this->error = 'too_long';
			return -1;
		}
		$p = $this->db->prefix();
		$row = $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$p."talk_message WHERE fk_user = ".((int) $user->id)." AND datec > '".$this->db->idate(dol_now() - 60)."'");
		if (is_object($row) && (int) $row->n >= self::sendLimit()) {
			$this->error = 'rate';
			return -1;
		}
		$cid = (int) $conversation->rowid;
		$this->db->begin();
		$sql = "INSERT INTO ".$p."talk_message (fk_conversation, fk_user, body, datec) VALUES (".$cid.", ".((int) $user->id).", '".$this->db->escape($text)."', '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			$this->error = 'sql';
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			$this->db->rollback();
			return -1;
		}
		$mid = (int) $this->db->last_insert_id($p.'talk_message');
		$this->db->query("UPDATE ".$p."talk_conversation SET fk_last_message = ".$mid." WHERE rowid = ".$cid);
		$conv = new DoliTalkConversation($this->db);
		// The author is a member from his first message, and has read what he wrote
		$conv->markRead($cid, (int) $user->id, $mid);
		$this->db->commit();

		$this->ring($conversation, 'msg', array('c' => $cid, 'm' => $mid, 'u' => (int) $user->id), $user);

		return $mid;
	}

	/**
	 * A message of a conversation
	 *
	 * @param int $conversationId Conversation
	 * @param int $messageId      Message
	 * @return object|null
	 */
	public function fetchOne($conversationId, $messageId)
	{
		$row = $this->db->getRow("SELECT rowid, fk_conversation, fk_user, body, datec, date_edit, date_delete FROM ".$this->db->prefix()."talk_message WHERE rowid = ".((int) $messageId)." AND fk_conversation = ".((int) $conversationId));

		return is_object($row) ? $row : null;
	}

	/**
	 * Change the text of his own message
	 *
	 * @param User   $user         Author
	 * @param object $conversation Row of the conversation
	 * @param int    $messageId    Message
	 * @param string $text         New text
	 * @return int                 1 if changed, < 0 on error ($this->error)
	 */
	public function change(User $user, $conversation, $messageId, $text)
	{
		$this->error = '';
		$m = $this->fetchOne((int) $conversation->rowid, $messageId);
		if (!$m || $m->date_delete !== null) {
			$this->error = 'not_found';
			return -1;
		}
		if ((int) $m->fk_user !== (int) $user->id) {
			$this->error = 'not_yours';
			return -1;
		}
		$text = self::clean($text);
		if ($text === '') {
			$this->error = 'empty';
			return -1;
		}
		if (dol_strlen($text) > self::MAX_LENGTH) {
			$this->error = 'too_long';
			return -1;
		}
		if (!$this->db->query("UPDATE ".$this->db->prefix()."talk_message SET body = '".$this->db->escape($text)."', date_edit = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $m->rowid))) {
			$this->error = 'sql';
			return -1;
		}
		$this->ring($conversation, 'edit', array('c' => (int) $conversation->rowid, 'm' => (int) $m->rowid), $user);

		return 1;
	}

	/**
	 * Remove his own message: its place stays, its text is emptied
	 *
	 * @param User   $user         Author
	 * @param object $conversation Row of the conversation
	 * @param int    $messageId    Message
	 * @return int                 1 if removed, < 0 on error ($this->error)
	 */
	public function erase(User $user, $conversation, $messageId)
	{
		$this->error = '';
		$m = $this->fetchOne((int) $conversation->rowid, $messageId);
		if (!$m || $m->date_delete !== null) {
			$this->error = 'not_found';
			return -1;
		}
		if ((int) $m->fk_user !== (int) $user->id) {
			$this->error = 'not_yours';
			return -1;
		}
		if (!$this->db->query("UPDATE ".$this->db->prefix()."talk_message SET body = NULL, date_delete = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $m->rowid))) {
			$this->error = 'sql';
			return -1;
		}
		$this->ring($conversation, 'del', array('c' => (int) $conversation->rowid, 'm' => (int) $m->rowid), $user);

		return 1;
	}

	/**
	 * Messages of a conversation, oldest first: the last ones, the ones before a message, or the ones after
	 *
	 * @param int $conversationId Conversation
	 * @param int $before         Messages before this one (0: the last ones)
	 * @param int $after          Messages after this one (0: not used)
	 * @param int $ids            Only this message (0: not used)
	 * @return array{messages:array<int,array<string,mixed>>,more:bool}
	 */
	public function listing($conversationId, $before = 0, $after = 0, $ids = 0)
	{
		$where = "fk_conversation = ".((int) $conversationId);
		$order = "rowid DESC";
		if ((int) $ids > 0) {
			$where .= " AND rowid = ".((int) $ids);
		} elseif ((int) $after > 0) {
			$where .= " AND rowid > ".((int) $after);
			$order = "rowid ASC";
		} elseif ((int) $before > 0) {
			$where .= " AND rowid < ".((int) $before);
		}
		$rows = $this->db->getRows("SELECT rowid, fk_user, body, datec, date_edit, date_delete FROM ".$this->db->prefix()."talk_message WHERE ".$where
			." ORDER BY ".$order." LIMIT ".(self::PAGE + 1));
		$rows = is_array($rows) ? $rows : array();
		$more = count($rows) > self::PAGE;
		$rows = array_slice($rows, 0, self::PAGE);
		if ($order === 'rowid DESC') {
			$rows = array_reverse($rows);
		}
		$out = array();
		foreach ($rows as $r) {
			$deleted = $r->date_delete !== null;
			$out[] = array(
				'id' => (int) $r->rowid,
				'u' => (int) $r->fk_user,
				'at' => (int) $this->db->jdate($r->datec),
				'text' => $deleted ? null : (string) $r->body,
				'edited' => !$deleted && $r->date_edit !== null,
				'deleted' => $deleted,
			);
		}

		return array('messages' => $out, 'more' => $more);
	}

	/**
	 * Names and photos of the authors of some messages
	 *
	 * @param array<int,array<string,mixed>> $messages Messages of listing()
	 * @return array<int,array{name:string,photo:string}>
	 */
	public function authors(array $messages)
	{
		$ids = array();
		foreach ($messages as $m) {
			$ids[] = (int) $m['u'];
		}

		return self::people($this->db, $ids);
	}

	/** Colours of the initials: white text readable on each (contrast 4.5:1 at least) */
	const INITIALS_COLOURS = array('#1f6f8b', '#a93226', '#6c3483', '#1d7a46', '#9a4a00', '#2e4053', '#8e2a5c', '#0f6b62');

	/**
	 * Avatar made of the initials of a user (first name and last name, else his login), always the same colour for him
	 *
	 * @param User $u User
	 * @return string HTML
	 */
	public static function initials(User $u)
	{
		$first = trim((string) $u->firstname);
		$last = trim((string) $u->lastname);
		if ($first !== '' && $last !== '') {
			$letters = dol_substr($first, 0, 1, 'UTF-8').dol_substr($last, 0, 1, 'UTF-8');
		} else {
			$letters = dol_substr($first !== '' ? $first : ($last !== '' ? $last : (string) $u->login), 0, 2, 'UTF-8');
		}
		$letters = dol_strtoupper($letters);
		$colour = self::INITIALS_COLOURS[((int) $u->id) % count(self::INITIALS_COLOURS)];

		return '<span class="dolitalk-avatar dolitalk-initials" style="background-color: '.$colour.'">'.dol_escape_htmltag($letters).'</span>';
	}

	/**
	 * Names and photos of some users (or of rows of users already read)
	 *
	 * @param DoliDB            $db   Database handler
	 * @param array<int|object> $ids  Ids of users, or rows rowid, firstname, lastname, login, photo, gender, email, statut
	 * @return array<int,array{name:string,photo:string}>
	 */
	public static function people($db, array $ids)
	{
		global $langs;

		$rows = array();
		$want = array();
		foreach ($ids as $i) {
			if (is_object($i)) {
				$rows[] = $i;
			} elseif ((int) $i > 0) {
				$want[(int) $i] = true;
			}
		}
		if ($want) {
			$more = $db->getRows("SELECT rowid, firstname, lastname, login, photo, gender, email, statut FROM ".$db->prefix()."user WHERE rowid IN (".implode(',', array_keys($want)).") LIMIT 1000");
			$rows = array_merge($rows, is_array($more) ? $more : array());
		}
		if (!$rows) {
			return array();
		}
		if (!class_exists('Form')) {
			include_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';
		}
		$out = array();
		foreach ($rows as $r) {
			$u = new User($db);
			$u->id = (int) $r->rowid;
			$u->firstname = (string) $r->firstname;
			$u->lastname = (string) $r->lastname;
			$u->login = (string) $r->login;
			$u->photo = (string) $r->photo;
			$u->gender = (string) $r->gender;
			$u->email = (string) $r->email;
			$u->statut = (int) $r->statut;
			$name = trim($u->getFullName($langs));
			// No photo: his initials on a colour of his own, rather than the grey silhouette
			$photo = $u->photo !== '' ? Form::showphoto('userphoto', $u, 0, 0, 0, 'dolitalk-avatar', 'small', 0, 1) : self::initials($u);
			$out[$u->id] = array('name' => $name !== '' ? $name : $u->login, 'photo' => $photo);
		}

		return $out;
	}

	/**
	 * Tell the members of a conversation by the real time service (when it listens). Numbers only.
	 *
	 * @param object              $conversation Row of the conversation (rowid, type)
	 * @param string              $type         msg, edit, del, read
	 * @param array<string,mixed> $data         Numbers
	 * @param User                $author       User who did it
	 * @return int                              Rows written by the service
	 */
	public function ring($conversation, $type, array $data, User $author)
	{
		if (!dolitalkRealtimeActive()) {
			return 0;
		}
		$conv = new DoliTalkConversation($this->db);
		$topics = array();
		foreach ($conv->receivers((int) $conversation->rowid, (string) $conversation->type) as $uid) {
			$topics[] = 'user/'.$uid;
		}
		if (!$topics) {
			return 0;
		}
		// Kind of the conversation (object, direct, group): the browser picks its sound without asking
		$data['k'] = (string) $conversation->type;

		return max(0, (int) realtimePublish('talk', $topics, $type, $data, $author));
	}

	/**
	 * « Is writing »: short-lived, to the other members, delivered by the push service only (lost without one)
	 *
	 * @param object $conversation Row of the conversation (rowid, type)
	 * @param User   $author       User who writes
	 * @return bool                False when nothing was sent
	 */
	public function typing($conversation, User $author)
	{
		if (!dolitalkRealtimeActive() || !function_exists('realtimeSignal')) {
			return false;
		}
		$conv = new DoliTalkConversation($this->db);
		$topics = array();
		foreach ($conv->receivers((int) $conversation->rowid, (string) $conversation->type) as $uid) {
			if ($uid !== (int) $author->id) {
				$topics[] = 'user/'.$uid;
			}
		}
		if (!$topics) {
			return false;
		}
		realtimeSignal('talk', $topics, 'typing', array('c' => (int) $conversation->rowid, 'u' => (int) $author->id));

		return true;
	}
}
