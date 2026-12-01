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
require_once __DIR__.'/dolitalkattach.class.php';

/**
 * Messages: plain text only (no HTML stored, escaped when shown). An author changes or removes his own messages; a
 * removed message keeps its place (« message removed »), its text is emptied.
 *
 * Events of the real time service (code « talk », numbers only, the text never goes through it): msg, edit, del,
 * read, mute, to the personal topics of the members of the conversation; typing, short-lived, by the push service only.
 *
 * Inside the text (lot T4a):
 * - a mention is stored as « @{id of the user} » and shown with his name. Only users who may read the conversation
 *   can be mentioned (rights checked for the user mentioned, not for the author): its members for a direct
 *   conversation or a group; for the thread of a card, users with the right of the threads who may read the object.
 *   A user mentioned in a thread follows it (it shows in his list « Conversations »);
 * - « #reference » of an object stays as typed: DoliTalkRefs tells each reader whether he may open its card;
 * - a reply points to the message it answers (fk_reply_to), shown quoted above it.
 */
class DoliTalkMessage
{
	/** Length of a message at most, in characters */
	const MAX_LENGTH = 4000;

	/** Messages given back by one call at most */
	const PAGE = 50;

	/** A mention in a text */
	const MENTION_RE = '/@\{(\d{1,10})\}/';

	/** Mentions in one message at most */
	const MAX_MENTIONS = 20;

	/** Length of the quote of the message answered */
	const QUOTE_LENGTH = 140;

	/** @var int[] Users who may not be mentioned, after a refusal (error 'mention') */
	public $denied = array();

	/** @var DoliDB */
	protected $db;

	/** @var string Error code: empty, too_long, rate, not_found, not_yours, mention, reply, sql */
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
	 * @param object $conversation   Row of the conversation (rowid, type, elementtype, fk_element)
	 * @param string $text           Text
	 * @param int    $replyTo        Message of the same conversation it answers (0: none)
	 * @param array<int,array{name:string,tmp:string,size:int,error:int}> $files Files joined (DoliTalkFile::received())
	 * @return int                   Id of the message, < 0 on error ($this->error)
	 */
	public function post(User $user, $conversation, $text, $replyTo = 0, array $files = array())
	{
		$this->error = '';
		$this->denied = array();
		$text = self::clean($text);
		// Files alone are a message
		if ($text === '' && !$files) {
			$this->error = 'empty';
			return -1;
		}
		if (dol_strlen($text) > self::MAX_LENGTH) {
			$this->error = 'too_long';
			return -1;
		}
		$mentioned = $this->checkMentions($user, $conversation, $text);
		if ($mentioned === null) {
			return -1;
		}
		$replyTo = (int) $replyTo;
		if ($replyTo > 0 && !$this->fetchOne((int) $conversation->rowid, $replyTo)) {
			$this->error = 'reply';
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
		$sql = "INSERT INTO ".$p."talk_message (fk_conversation, fk_user, body, fk_reply_to, datec) VALUES (".$cid.", ".((int) $user->id).", '".$this->db->escape(dolitalkTextToDb($text))."', ".($replyTo > 0 ? $replyTo : "NULL").", '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			$this->error = 'sql';
			dol_syslog(__METHOD__.' '.$this->db->lasterror(), LOG_ERR);
			$this->db->rollback();
			return -1;
		}
		$mid = (int) $this->db->last_insert_id($p.'talk_message');
		if ($files) {
			$store = new DoliTalkFile($this->db);
			if ($store->store($user, $cid, $mid, $files) < 0) {
				$this->error = $store->error;
				$this->db->rollback();
				return -1;
			}
		}
		$this->db->query("UPDATE ".$p."talk_conversation SET fk_last_message = ".$mid." WHERE rowid = ".$cid);
		$conv = new DoliTalkConversation($this->db);
		// The author is a member from his first message, and has read what he wrote
		$conv->markRead($cid, (int) $user->id, $mid);
		if ($conversation->type === 'object') {
			// Thread of a card: its author and the users mentioned follow it (list « Conversations », events)
			$this->follow($cid, array_merge(array((int) $user->id), $mentioned));
		}
		$this->db->commit();

		$data = array('c' => $cid, 'm' => $mid, 'u' => (int) $user->id);
		if ($mentioned) {
			// Who is mentioned: his sound and his head even in a muted or not followed conversation
			$data['mn'] = $mentioned;
		}
		$this->ring($conversation, 'msg', $data, $user);
		// Notifications of the system of the devices (sent after the answer to the author)
		require_once __DIR__.'/dolitalkpush.class.php';
		DoliTalkPush::queue($conversation, $mid, $user, $mentioned);

		return $mid;
	}

	/**
	 * The message of a call (lot T8): no text, its call in llx_talk_call (made by DoliTalkCall::start(), in its
	 * transaction). The author has read it. Rung by ringCall() once the call is saved.
	 *
	 * @param User   $user         Author
	 * @param object $conversation Row of the conversation
	 * @return int                 Id of the message, < 0 on error
	 */
	public function postCall(User $user, $conversation)
	{
		$this->error = '';
		$p = $this->db->prefix();
		$cid = (int) $conversation->rowid;
		if (!$this->db->query("INSERT INTO ".$p."talk_message (fk_conversation, fk_user, body, datec) VALUES (".$cid.", ".((int) $user->id).", '', '".$this->db->idate(dol_now())."')")) {
			$this->error = 'sql';
			return -1;
		}
		$mid = (int) $this->db->last_insert_id($p.'talk_message');
		$this->db->query("UPDATE ".$p."talk_conversation SET fk_last_message = ".$mid." WHERE rowid = ".$cid);
		(new DoliTalkConversation($this->db))->markRead($cid, (int) $user->id, $mid);

		return $mid;
	}

	/**
	 * Ring the members of a call: event « msg » with cl = 1 (and v = 1 for a video), notifications of the system
	 *
	 * @param object $conversation Row of the conversation
	 * @param int    $messageId    Message of the call
	 * @param User   $author       Who calls
	 * @param bool   $video        Video call
	 * @return void
	 */
	public function ringCall($conversation, $messageId, User $author, $video)
	{
		$this->ring($conversation, 'msg', array('c' => (int) $conversation->rowid, 'm' => (int) $messageId, 'u' => (int) $author->id, 'cl' => 1, 'v' => $video ? 1 : 0), $author);
		require_once __DIR__.'/dolitalkpush.class.php';
		DoliTalkPush::queue($conversation, (int) $messageId, $author, array(), true);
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
		$row = $this->db->getRow("SELECT rowid, fk_conversation, fk_user, body, fk_reply_to, datec, date_edit, date_delete FROM ".$this->db->prefix()."talk_message WHERE rowid = ".((int) $messageId)." AND fk_conversation = ".((int) $conversationId));
		if (is_object($row)) {
			$row->body = dolitalkTextFromDb($row->body);
		}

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
		$this->denied = array();
		$mentioned = $this->checkMentions($user, $conversation, $text);
		if ($mentioned === null) {
			return -1;
		}
		if ($mentioned && $conversation->type === 'object') {
			$this->follow((int) $conversation->rowid, $mentioned);
		}
		if (!$this->db->query("UPDATE ".$this->db->prefix()."talk_message SET body = '".$this->db->escape(dolitalkTextToDb($text))."', date_edit = '".$this->db->idate(dol_now())."' WHERE rowid = ".((int) $m->rowid))) {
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
		// Its files and reactions go with it
		(new DoliTalkFile($this->db))->deleteForMessage((int) $conversation->rowid, (int) $m->rowid);
		(new DoliTalkReaction($this->db))->deleteForMessage((int) $m->rowid);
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
		$rows = $this->db->getRows("SELECT rowid, fk_user, body, fk_reply_to, datec, date_edit, date_delete FROM ".$this->db->prefix()."talk_message WHERE ".$where
			." ORDER BY ".$order." LIMIT ".(self::PAGE + 1));
		$rows = is_array($rows) ? $rows : array();
		$more = count($rows) > self::PAGE;
		$rows = array_slice($rows, 0, self::PAGE);
		if ($order === 'rowid DESC') {
			$rows = array_reverse($rows);
		}
		// Messages answered: a short quote (the whole text is in the conversation)
		$quoted = array();
		$ids = array();
		foreach ($rows as $r) {
			if ((int) $r->fk_reply_to > 0) {
				$ids[] = (int) $r->fk_reply_to;
			}
		}
		if ($ids) {
			$qrows = $this->db->getRows("SELECT rowid, fk_user, body, date_delete, (SELECT COUNT(f.rowid) FROM ".$this->db->prefix()."talk_file as f WHERE f.fk_message = ".$this->db->prefix()."talk_message.rowid) AS nfiles FROM ".$this->db->prefix()."talk_message WHERE fk_conversation = ".((int) $conversationId)." AND rowid IN (".implode(',', array_unique($ids)).") LIMIT ".(self::PAGE + 1));
			foreach (is_array($qrows) ? $qrows : array() as $q) {
				$gone = $q->date_delete !== null;
				$quoted[(int) $q->rowid] = array(
					'id' => (int) $q->rowid,
					'u' => (int) $q->fk_user,
					'text' => $gone ? null : dol_trunc(preg_replace('/\s+/u', ' ', dolitalkTextFromDb($q->body)), self::QUOTE_LENGTH, 'right', 'UTF-8', 1),
					'deleted' => $gone,
					'files' => $gone ? 0 : (int) $q->nfiles,
				);
			}
		}
		$mids = array();
		foreach ($rows as $r) {
			$mids[] = (int) $r->rowid;
		}
		$files = (new DoliTalkFile($this->db))->forMessages($mids);
		require_once __DIR__.'/dolitalkcall.class.php';
		$calls = (new DoliTalkCall($this->db))->forMessages($mids);
		$reactions = (new DoliTalkReaction($this->db))->forMessages($mids);
		$out = array();
		foreach ($rows as $r) {
			$deleted = $r->date_delete !== null;
			$item = array(
				'id' => (int) $r->rowid,
				'u' => (int) $r->fk_user,
				'at' => (int) $this->db->jdate($r->datec),
				'text' => $deleted ? null : dolitalkTextFromDb($r->body),
				'edited' => !$deleted && $r->date_edit !== null,
				'deleted' => $deleted,
			);
			if (!$deleted && isset($calls[(int) $r->rowid])) {
				// The message of a call (lot T8): its card with « Join » while active
				$item['call'] = $calls[(int) $r->rowid];
			}
			if (!$deleted && isset($files[(int) $r->rowid])) {
				$item['files'] = $files[(int) $r->rowid];
			}
			if (!$deleted && isset($reactions[(int) $r->rowid])) {
				$item['reactions'] = $reactions[(int) $r->rowid];
			}
			if (!$deleted && (int) $r->fk_reply_to > 0) {
				// The message answered may have been removed since: its place stays
				$item['reply'] = isset($quoted[(int) $r->fk_reply_to]) ? $quoted[(int) $r->fk_reply_to] : array('id' => (int) $r->fk_reply_to, 'u' => 0, 'text' => null, 'deleted' => true);
			}
			$out[] = $item;
		}

		return array('messages' => $out, 'more' => $more);
	}

	/**
	 * Names and photos of the authors of some messages
	 *
	 * @param array<int,array<string,mixed>> $messages Messages of listing()
	 * @return array<int,array{name:string,photo:string}> Also the users mentioned and the authors quoted
	 */
	public function authors(array $messages)
	{
		$ids = array();
		foreach ($messages as $m) {
			$ids[] = (int) $m['u'];
			// Names of the users mentioned and of the authors quoted
			$ids = array_merge($ids, self::mentionIds((string) $m['text']));
			if (!empty($m['reply'])) {
				$ids[] = (int) $m['reply']['u'];
				$ids = array_merge($ids, self::mentionIds((string) $m['reply']['text']));
			}
		}

		return self::people($this->db, array_filter($ids));
	}

	/**
	 * What a reader gets for the references of objects written in some messages (see DoliTalkRefs)
	 *
	 * @param User                           $user     Reader
	 * @param array<int,array<string,mixed>> $messages Messages of listing()
	 * @return array<string,array{e:string,url?:string}>
	 */
	public function refs(User $user, array $messages)
	{
		require_once __DIR__.'/dolitalkrefs.class.php';
		$refs = array();
		foreach ($messages as $m) {
			$refs = array_merge($refs, DoliTalkRefs::find((string) $m['text']));
		}

		return (new DoliTalkRefs($this->db))->resolve($user, $refs);
	}

	// ---------- Mentions ----------

	/**
	 * @param string $text Text of a message
	 * @return int[]       Users mentioned in it
	 */
	public static function mentionIds($text)
	{
		if (!is_string($text) || strpos($text, '@{') === false || !preg_match_all(self::MENTION_RE, $text, $m)) {
			return array();
		}

		return array_values(array_unique(array_map('intval', $m[1])));
	}

	/**
	 * The users mentioned in a text may all read the conversation (else nothing is written: the author is told who)
	 *
	 * @param User   $author       Author
	 * @param object $conversation Row of the conversation
	 * @param string $text         Text
	 * @return int[]|null          Users mentioned (the author left out), null when refused ($this->denied)
	 */
	protected function checkMentions(User $author, $conversation, $text)
	{
		$ids = array_values(array_diff(self::mentionIds($text), array((int) $author->id)));
		if (!$ids) {
			return array();
		}
		if (count($ids) > self::MAX_MENTIONS) {
			$this->error = 'mention';
			$this->denied = array_slice($ids, self::MAX_MENTIONS);
			return null;
		}
		$allowed = $this->mentionable($conversation, $ids);
		$this->denied = array_values(array_diff($ids, $allowed));
		if ($this->denied) {
			$this->error = 'mention';
			return null;
		}

		return $ids;
	}

	/**
	 * Among some users, those who may be mentioned in a conversation (rights of each of them)
	 *
	 * @param object $conversation Row of the conversation (rowid, type, elementtype, fk_element)
	 * @param int[]  $ids          Users
	 * @return int[]
	 */
	public function mentionable($conversation, array $ids)
	{
		if ($conversation->type !== 'object') {
			// Direct conversation, group: its members who may still use the messaging
			$conv = new DoliTalkConversation($this->db);
			return array_values(array_intersect($ids, $conv->receivers((int) $conversation->rowid, (string) $conversation->type)));
		}
		$out = array();
		$allowed = DoliTalkAccess::allowedUsers($this->db, $ids, 'threads');
		// Objects out of the common list: their last opening of the card (audit DTALK-002)
		$proofs = (new DoliTalkConversation($this->db))->proofs(isset($conversation->rowid) ? (int) $conversation->rowid : 0, $allowed);
		foreach ($allowed as $uid) {
			$u = new User($this->db);
			if ($u->fetch($uid) <= 0) {
				continue;
			}
			$u->getrights();
			// The object, as his own card would check it
			if (DoliTalkAccess::canReadObject($u, (string) $conversation->elementtype, (int) $conversation->fk_element, isset($proofs[$uid]) ? $proofs[$uid] : 0)) {
				$out[] = $uid;
			}
		}

		return $out;
	}

	/**
	 * Users offered after « @ » in a conversation
	 *
	 * @param User   $user         User who writes
	 * @param object $conversation Row of the conversation, or of the thread to come (type, elementtype, fk_element)
	 * @param string $search       Start of a name
	 * @param int    $limit        Users at most
	 * @return int[]
	 */
	public function mentionCandidates(User $user, $conversation, $search, $limit = 8)
	{
		$p = $this->db->prefix();
		$where = "u.rowid <> ".((int) $user->id);
		foreach (preg_split('/\s+/', trim((string) $search)) as $word) {
			if ($word === '') {
				continue;
			}
			$w = $this->db->escape($this->db->escapeforlike($word));
			$where .= " AND (u.firstname LIKE '".$w."%' OR u.lastname LIKE '".$w."%' OR u.login LIKE '".$w."%')";
		}
		if ($conversation->type !== 'object') {
			$where .= " AND u.rowid IN (SELECT m.fk_user FROM ".$p."talk_member as m WHERE m.fk_conversation = ".((int) $conversation->rowid)." AND m.date_left IS NULL)";
		}
		// A few more than asked: some may not read the object
		$rows = $this->db->getRows("SELECT u.rowid FROM ".$p."user as u WHERE ".$where." AND u.statut = 1 ORDER BY u.firstname, u.lastname LIMIT ".(max(1, (int) $limit) * 4));
		$ids = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$ids[] = (int) $r->rowid;
		}

		return array_slice($this->mentionable($conversation, $ids), 0, max(1, (int) $limit));
	}

	/**
	 * Users follow the thread of a card: it shows in their list « Conversations » and they receive its events
	 *
	 * @param int   $conversationId Thread
	 * @param int[] $ids            Users
	 * @return void
	 */
	public function follow($conversationId, array $ids)
	{
		$conv = new DoliTalkConversation($this->db);
		foreach (array_unique(array_map('intval', $ids)) as $uid) {
			if ($uid > 0 && $conv->ensureMember((int) $conversationId, $uid) > 0) {
				$this->db->query("UPDATE ".$this->db->prefix()."talk_member SET following = 1 WHERE fk_conversation = ".((int) $conversationId)." AND fk_user = ".$uid);
			}
		}
	}

	/** Types of the photos of the users served by DoliTalk (action=photo), by extension */
	const PHOTO_TYPES = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp');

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
	 * File of the photo of a user, small size (the original when Dolibarr made no small one): images only
	 *
	 * @param int    $id    User
	 * @param string $photo Name of his photo (llx_user.photo)
	 * @return string       Full path, '' when none
	 */
	public static function photoFile($id, $photo)
	{
		global $conf, $db;

		$photo = basename((string) $photo);
		if ((int) $id <= 0 || $photo === '' || empty($conf->user->dir_output) || !isset(self::PHOTO_TYPES[strtolower(pathinfo($photo, PATHINFO_EXTENSION))])) {
			return '';
		}
		// Same directory as Form::showphoto('userphoto')
		$u = new User($db);
		$u->id = (int) $id;
		$dir = $conf->user->dir_output.'/'.get_exdir(0, 0, 0, 0, $u, 'user').'photos/';
		foreach (array($dir.getImageFileNameForSize($photo, '_small'), $dir.$photo) as $path) {
			if (isset(self::PHOTO_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))]) && is_file($path)) {
				return $path;
			}
		}

		return '';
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
			// Served by DoliTalk (action=photo): a trusted device has no session for viewimage.php. No photo: his
			// initials on a colour of his own, rather than the grey silhouette
			$file = self::photoFile($u->id, $u->photo);
			$photo = $file !== ''
				? '<img alt="" class="photouserphoto dolitalk-avatar" src="'.dol_escape_htmltag(dol_buildpath('/dolitalk/ajax/talk.php', 1).'?action=photo&u='.((int) $u->id).'&v='.((int) filemtime($file))).'">'
				: self::initials($u);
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
