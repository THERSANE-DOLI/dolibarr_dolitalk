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
 * name of the user mentioned.
 */
class DoliTalkSearch
{
	/** Results at most */
	const LIMIT = 30;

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
	 * @param User   $user  User
	 * @param string $query What he typed
	 * @return array<int,array<string,mixed>> Most recent first: c, type, label, with, url, m, u, at, text (extract)
	 */
	public function search(User $user, $query)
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
		$rows = $this->db->getRows("SELECT msg.rowid, msg.fk_user, msg.body, msg.datec, c.rowid AS cid, c.type, c.elementtype, c.fk_element, c.label, m.date_proof"
			." FROM ".$p."talk_message as msg"
			." INNER JOIN ".$p."talk_conversation as c ON c.rowid = msg.fk_conversation AND c.entity = ".((int) $conf->entity)
			." INNER JOIN ".$p."talk_member as m ON m.fk_conversation = c.rowid AND m.fk_user = ".$me." AND m.date_left IS NULL"
			." WHERE msg.date_delete IS NULL AND (c.type IN ('direct', 'group') OR (c.type = 'object' AND m.following = 1))"
			." AND (msg.body LIKE '%".$this->db->escape($this->db->escapeforlike(dolitalkTextToDb($query)))."%'".($mentions ? " OR ".implode(' OR ', $mentions) : '').")"
			." ORDER BY msg.rowid DESC LIMIT ".(self::LIMIT * 2));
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
			);
			if (count($out) >= self::LIMIT) {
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
