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
 * \file    class/dolitalksearch.class.php
 * \ingroup dolitalk
 * \brief   Search in the messages of his own conversations (lot T5)
 */

require_once __DIR__.'/dolitalkconversation.class.php';
require_once __DIR__.'/../lib/dolitalk.lib.php';

/**
 * Where a user searches (John, 2026-11-30): his direct conversations, the groups he is a member of, the threads of
 * cards he follows. The threads are checked again (right of the threads, object still readable), as in the list of
 * the conversations. Plain search in the text (LIKE), removed messages left out; a mention « @{id} » is found by the
 * name of the user mentioned, a file by its name (0.20.0). In one conversation (0.20.0): the search of the open one.
 */
class DoliTalkSearch
{
	/** Results at most */
	const LIMIT = 30;

	/** Results at most in one conversation (0.20.0): its occurrences, one after the other */
	const LIMIT_ONE = 200;

	/** Letters typed at least */
	const MIN_LENGTH = 2;

	/** Length of the extract around what was found */
	const EXTRACT = 160;

	/** @var DoliDB */
	protected $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param User   $user         User
	 * @param string $query        What he typed
	 * @param int    $conversation In this conversation only (0: all of his); a card thread needs no following there
	 * @return array<int,array<string,mixed>> Most recent first: c, type, label, with, url, m, u, at, text (extract),
	 *                                        file (name of a file of the message that matches, '' when none)
	 */
	public function search(User $user, $query, $conversation = 0)
	{
		global $conf;

		$query = trim(preg_replace('/\s+/u', ' ', (string) $query));
		if (dol_strlen($query) < self::MIN_LENGTH || !DoliTalkAccess::can($user, 'messaging')) {
			return array();
		}
		$p = $this->db->prefix();
		$me = (int) $user->id;
		$like = "'%".$this->db->escape($this->db->escapeforlike($query))."%'";
		// A name typed: the mentions of the users of that name too
		$mentions = array();
		$users = $this->db->getRows("SELECT rowid FROM ".$p."user WHERE (CONCAT(COALESCE(firstname, ''), ' ', COALESCE(lastname, '')) LIKE ".$like." OR login LIKE ".$like.") LIMIT 20");
		foreach (is_array($users) ? $users : array() as $u) {
			$mentions[] = "msg.body LIKE '%@{".((int) $u->rowid)."}%'";
		}
		$conversation = (int) $conversation;
		$limit = $conversation > 0 ? self::LIMIT_ONE : self::LIMIT;
		// Text as stored: characters out of the basic plane as entities (a connection in utf8 of 3 bytes refuses them)
		$likeDb = "'%".$this->db->escape($this->db->escapeforlike(dolitalkTextToDb($query)))."%'";
		// A file sent there, by its name
		$file = "(SELECT MIN(f.filename) FROM ".$p."talk_file as f WHERE f.fk_message = msg.rowid AND f.filename LIKE ".$likeDb.")";
		$rows = $this->db->getRows("SELECT msg.rowid, msg.fk_user, msg.body, msg.datec, c.rowid AS cid, c.type, c.elementtype, c.fk_element, c.label, m.date_proof, ".$file." AS fname"
			." FROM ".$p."talk_message as msg"
			." INNER JOIN ".$p."talk_conversation as c ON c.rowid = msg.fk_conversation AND c.entity = ".((int) $conf->entity)
			." INNER JOIN ".$p."talk_member as m ON m.fk_conversation = c.rowid AND m.fk_user = ".$me." AND m.date_left IS NULL"
			." WHERE msg.date_delete IS NULL"
			.($conversation > 0 ? " AND c.rowid = ".$conversation : " AND (c.type IN ('direct', 'group') OR (c.type = 'object' AND m.following = 1))")
			." AND (msg.body LIKE ".$likeDb.($mentions ? " OR ".implode(' OR ', $mentions) : '')
			." OR EXISTS (SELECT 1 FROM ".$p."talk_file as f2 WHERE f2.fk_message = msg.rowid AND f2.filename LIKE ".$likeDb."))"
			." ORDER BY msg.rowid DESC LIMIT ".($limit * 2));
		$out = array();
		$threads = DoliTalkAccess::can($user, 'threads');
		$readable = array();
		$refs = null;
		foreach (is_array($rows) ? $rows : array() as $r) {
			$card = null;
			if ($r->type === 'object') {
				$key = $r->elementtype.'_'.$r->fk_element;
				if (!isset($readable[$key])) {
					$readable[$key] = $threads && DoliTalkAccess::canReadObject($user, (string) $r->elementtype, (int) $r->fk_element, (int) $this->db->jdate($r->date_proof));
				}
				if (!$readable[$key]) {
					continue;
				}
				if ($refs === null) {
					require_once __DIR__.'/dolitalkrefs.class.php';
					$refs = new DoliTalkRefs($this->db);
				}
				$card = $refs->card((string) $r->elementtype, (int) $r->fk_element);
			}
			$out[] = array(
				'c' => (int) $r->cid,
				'type' => (string) $r->type,
				'label' => $card ? $card['label'] : dolitalkTextFromDb($r->label),
				'with' => DoliTalkConversation::otherOf($r, $me),
				'url' => $card ? $card['url'] : '',
				'm' => (int) $r->rowid,
				'u' => (int) $r->fk_user,
				'at' => (int) $this->db->jdate($r->datec),
				'text' => self::extract(dolitalkTextFromDb($r->body), $query),
				'file' => (string) $r->fname,
			);
			if (count($out) >= $limit) {
				break;
			}
		}

		return $out;
	}

	/**
	 * The part of a text around what was found (the whole text when short)
	 *
	 * @param string $text  Text of the message
	 * @param string $query What was searched
	 * @return string
	 */
	public static function extract($text, $query)
	{
		$text = preg_replace('/\s+/u', ' ', $text);
		if (dol_strlen($text) <= self::EXTRACT) {
			return $text;
		}
		$pos = mb_stripos($text, $query, 0, 'UTF-8');
		$start = $pos === false ? 0 : max(0, $pos - (int) (self::EXTRACT / 3));
		// Never in the middle of a mention
		$open = mb_strrpos(mb_substr($text, 0, $start + 1, 'UTF-8'), '@{', 0, 'UTF-8');
		if ($open !== false && mb_strpos(mb_substr($text, $open, $start - $open + 1, 'UTF-8'), '}', 0, 'UTF-8') === false) {
			$start = $open;
		}
		$part = mb_substr($text, $start, self::EXTRACT, 'UTF-8');
		$part = preg_replace('/@\{\d*$/u', '', $part);

		return ($start > 0 ? '… ' : '').$part.($start + self::EXTRACT < dol_strlen($text) ? ' …' : '');
	}
}
