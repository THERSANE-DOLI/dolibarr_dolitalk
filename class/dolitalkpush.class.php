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
 * \file    class/dolitalkpush.class.php
 * \ingroup dolitalk
 * \brief   Notifications of the system for a new message, DoliTalk being closed (lot T6b, Web Push of the brick)
 */

require_once __DIR__.'/dolitalkconversation.class.php';
require_once __DIR__.'/../lib/dolitalk.lib.php';

/**
 * Who is notified of a new message, on the devices he subscribed (code « talk » of the brick):
 * - the members told of the conversation (DoliTalkConversation::receivers(): rights checked), the author left out;
 * - not when he muted the conversation, unless he is mentioned;
 * - not while he is busy or on leave (Q27);
 * - not while he is active in Dolibarr on a computer (a tab told it less than 2 minutes ago): he sees it there already.
 *   His activity on a phone does not count: once it is locked, the phone has to ring.
 *
 * What a device shows, its own choice (params « content » of its subscription, John 2026-11-30):
 * - full (by default): who, and the start of the text;
 * - who: who wrote, without the text;
 * - count: « New message » only.
 * In the language of each user. Sent after the answer to the author (DoliTalkPush::flush()).
 */
class DoliTalkPush
{
	/** Content levels a device may choose */
	const LEVELS = array('full', 'who', 'count');

	/** Seconds since the last activity on a computer that hold the notifications back */
	const ACTIVE_SECONDS = 120;

	/** Length of the start of the text */
	const EXCERPT = 140;

	/** @var array<int,array{c:object,m:int,author:User,mentioned:int[],call:bool}> Messages waiting for the end of the call */
	protected static $queue = array();

	/** @var DoliDB */
	protected $db;

	/** @var array<string,Translate> Translations by language */
	protected $langsBy = array();

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * A new message: notified at the end of the call
	 *
	 * @param object $conversation Row of the conversation (rowid, type, label, elementtype, fk_element)
	 * @param int    $messageId    Message
	 * @param User   $author       Author
	 * @param int[]  $mentioned    Users mentioned in it
	 * @param bool   $call         The message of a call (lot T8)
	 * @return void
	 */
	public static function queue($conversation, $messageId, User $author, array $mentioned, $call = false)
	{
		if (!dolitalkWebPushActive()) {
			return;
		}
		self::$queue[] = array('c' => $conversation, 'm' => (int) $messageId, 'author' => $author, 'mentioned' => array_map('intval', $mentioned), 'call' => (bool) $call);
	}

	/**
	 * @return bool Some messages wait
	 */
	public static function pending()
	{
		return !empty(self::$queue);
	}

	/**
	 * Send what waits (after the answer has gone back to the author)
	 *
	 * @param DoliDB $db Database handler
	 * @return int       Notifications accepted by the push services
	 */
	public static function flush($db)
	{
		$list = self::$queue;
		self::$queue = array();
		$push = new self($db);
		$n = 0;
		foreach ($list as $q) {
			$n += max(0, $push->notify($q['c'], $q['m'], $q['author'], $q['mentioned'], !empty($q['call'])));
		}

		return $n;
	}

	/**
	 * Users to notify of a message (rules above)
	 *
	 * @param object $conversation Row of the conversation
	 * @param User   $author       Author
	 * @param int[]  $mentioned    Users mentioned
	 * @param int    $now          Time (tests)
	 * @return int[]
	 */
	public function recipients($conversation, User $author, array $mentioned, $now = 0)
	{
		global $conf;

		$now = $now ?: dol_now();
		$conv = new DoliTalkConversation($this->db);
		$ids = array_values(array_diff($conv->receivers((int) $conversation->rowid, (string) $conversation->type), array((int) $author->id)));
		if ($ids && $conversation->type === 'object') {
			// Thread of a card: only who may still read the object, as their card would check it (audit DTALK-001)
			require_once __DIR__.'/dolitalkmessage.class.php';
			$ids = (new DoliTalkMessage($this->db))->mentionable($conversation, $ids);
		}
		if (!$ids) {
			return array();
		}
		$p = $this->db->prefix();
		$muted = array();
		$rows = $this->db->getRows("SELECT fk_user FROM ".$p."talk_member WHERE fk_conversation = ".((int) $conversation->rowid)." AND muted = 1 AND date_left IS NULL LIMIT 10000");
		foreach (is_array($rows) ? $rows : array() as $r) {
			$muted[(int) $r->fk_user] = 1;
		}
		$active = array();
		$rows = $this->db->getRows("SELECT * FROM ".$p."talk_presence WHERE entity = ".((int) $conf->entity)." AND fk_user IN (".implode(',', $ids).") LIMIT 10000");
		foreach (is_array($rows) ? $rows : array() as $r) {
			// Before the module is activated again (1.2.0), the column is missing: any activity, as before
			$last = property_exists($r, 'last_active_pc') ? $r->last_active_pc : $r->last_active;
			if ($last && (int) $this->db->jdate($last) > $now - self::ACTIVE_SECONDS) {
				$active[(int) $r->fk_user] = 1;
			}
		}
		require_once __DIR__.'/dolitalkpresence.class.php';
		$states = (new DoliTalkPresence($this->db))->states($ids, true, $now);
		$out = array();
		foreach ($ids as $uid) {
			$s = isset($states[$uid]['s']) ? $states[$uid]['s'] : '';
			if (isset($active[$uid]) || $s === 'busy' || $s === 'holiday' || (isset($muted[$uid]) && !in_array($uid, $mentioned, true))) {
				continue;
			}
			$out[] = $uid;
		}

		return $out;
	}

	/**
	 * Notify the devices of the recipients of a message
	 *
	 * @param object $conversation Row of the conversation
	 * @param int    $messageId    Message
	 * @param User   $author       Author
	 * @param int[]  $mentioned    Users mentioned
	 * @param bool   $call         The message of a call: « X calls you », urgent, short-lived
	 * @return int                 Notifications accepted
	 */
	public function notify($conversation, $messageId, User $author, array $mentioned, $call = false)
	{
		$users = $this->recipients($conversation, $author, $mentioned);
		if (!$users || !dolitalkWebPushActive()) {
			return 0;
		}
		$p = $this->db->prefix();
		$m = $this->db->getRow("SELECT body, (SELECT COUNT(f.rowid) FROM ".$p."talk_file as f WHERE f.fk_message = ".((int) $messageId).") AS nfiles FROM ".$p."talk_message WHERE rowid = ".((int) $messageId)." AND date_delete IS NULL");
		if (!is_object($m)) {
			return 0;
		}
		$m->body = dolitalkTextFromDb($m->body);
		require_once __DIR__.'/dolitalkmessage.class.php';
		$people = DoliTalkMessage::people($this->db, array_merge(array((int) $author->id), DoliTalkMessage::mentionIds((string) $m->body)));
		$who = isset($people[(int) $author->id]) ? $people[(int) $author->id]['name'] : $author->getFullName($GLOBALS['langs']);
		$cid = (int) $conversation->rowid;
		if ($conversation->type === 'object') {
			require_once __DIR__.'/dolitalkrefs.class.php';
			$card = (new DoliTalkRefs($this->db))->card((string) $conversation->elementtype, (int) $conversation->fk_element);
			$where = $card['label'];
			// The thread of a card is read on its card (in the browser, with its own login)
			$url = $card['url'] !== '' ? $card['url'].'#dolitalk' : dol_buildpath('/dolitalk/app.php', 1);
		} else {
			$where = $conversation->type === 'group' ? (string) $conversation->label : '';
			$url = dol_buildpath('/dolitalk/app.php', 1).'?c='.$cid;
		}
		// Mentions with the names, spaces tidied, the start only
		$text = preg_replace_callback('/@\{(\d{1,10})\}/', function ($x) use ($people) {
			return '@'.(isset($people[(int) $x[1]]) ? $people[(int) $x[1]]['name'] : '?');
		}, (string) $m->body);
		$text = dol_trunc(trim((string) preg_replace('/\s+/u', ' ', $text)), self::EXCERPT, 'right', 'UTF-8', 1);
		$sent = 0;
		foreach ($this->byLanguage($users) as $lang => $ids) {
			$L = $this->langs($lang);
			foreach ($ids as $uid) {
				$isMentioned = in_array($uid, $mentioned, true);
				$files = (int) $m->nfiles > 0 ? $L->transnoentitiesnoconv('DoliTalkFilesCount', (int) $m->nfiles) : '';
				$payloads = array(
					'full' => array(
						'title' => $isMentioned ? $L->transnoentitiesnoconv('DoliTalkMentionedIn', $where !== '' ? $where : $who) : ($where !== '' ? $where : $who),
						'body' => ($where !== '' ? $who.' : ' : '').($text !== '' ? $text : $files),
					),
					'who' => array(
						'title' => 'DoliTalk',
						'body' => $where !== '' ? $L->transnoentitiesnoconv('DoliTalkPushWroteIn', $who, $where) : $L->transnoentitiesnoconv('DoliTalkPushWrote', $who),
					),
					'count' => array(
						'title' => 'DoliTalk',
						'body' => $L->transnoentitiesnoconv('DoliTalkPushNew'),
					),
				);
				if ($call) {
					// A call: the same short text whatever the level (nothing of a message to hide)
					$calling = $where !== '' ? $L->transnoentitiesnoconv('DoliTalkCallPushIn', $who, $where) : $L->transnoentitiesnoconv('DoliTalkCallPush', $who);
					foreach (array_keys($payloads) as $lv) {
						$payloads[$lv] = array('title' => 'DoliTalk', 'body' => $calling);
					}
				}
				$count = $this->unreadTotal($uid);
				foreach ($payloads as $level => $payload) {
					// One notification per conversation (the next one replaces it), opened on it
					$payload += array('tag' => 'talk-c'.$cid, 'renotify' => true, 'url' => $url, 'count' => $count, 'icon' => dol_buildpath('/dolitalk/img/app-192.png', 1));
					$sent += max(0, (int) realtimeWebPushSend('talk', array($uid), $payload, array(
						// A call is worth nothing after its ring
						'ttl' => $call ? 60 : 12 * 3600,
						'topic' => 'talk-c'.$cid,
						'urgency' => $call || $isMentioned || $conversation->type === 'direct' ? 'high' : 'normal',
						'filter' => function ($sub) use ($level) {
							return self::levelOf($sub) === $level;
						},
					)));
				}
			}
		}

		return $sent;
	}

	/**
	 * @param object $sub Subscription (params: JSON of the settings of DoliTalk for this device)
	 * @return string     Content level of this device (full when not chosen)
	 */
	public static function levelOf($sub)
	{
		$params = isset($sub->params) && $sub->params !== '' ? json_decode((string) $sub->params, true) : null;
		$level = is_array($params) && isset($params['content']) ? (string) $params['content'] : 'full';

		return in_array($level, self::LEVELS, true) ? $level : 'full';
	}

	/**
	 * Unread messages of a user in his conversations (number on the icon of the application)
	 *
	 * @param int $userId User
	 * @return int
	 */
	public function unreadTotal($userId)
	{
		global $conf;

		$p = $this->db->prefix();
		$row = $this->db->getRow("SELECT COUNT(x.rowid) AS n FROM ".$p."talk_member as m INNER JOIN ".$p."talk_conversation as c ON c.rowid = m.fk_conversation"
			." INNER JOIN ".$p."talk_message as x ON x.fk_conversation = c.rowid AND x.rowid > m.fk_last_read AND x.fk_user <> ".((int) $userId)." AND x.date_delete IS NULL"
			." WHERE m.fk_user = ".((int) $userId)." AND m.date_left IS NULL AND m.muted = 0 AND c.entity = ".((int) $conf->entity)
			." AND (c.type IN ('direct', 'group') OR (c.type = 'object' AND m.following = 1))");

		return is_object($row) ? (int) $row->n : 0;
	}

	/**
	 * @param int[] $users Users
	 * @return array<string,int[]> Language => users (their language of Dolibarr, else the one of the instance)
	 */
	protected function byLanguage(array $users)
	{
		$default = getDolGlobalString('MAIN_LANG_DEFAULT', 'en_US');
		$rows = $this->db->getRows("SELECT fk_user, value FROM ".$this->db->prefix()."user_param WHERE param = 'MAIN_LANG_DEFAULT' AND fk_user IN (".implode(',', array_map('intval', $users)).") LIMIT 10000");
		$langOf = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			if (preg_match('/^[a-z]{2}_[A-Z]{2}$/', (string) $r->value)) {
				$langOf[(int) $r->fk_user] = (string) $r->value;
			}
		}
		$out = array();
		foreach ($users as $uid) {
			$lang = isset($langOf[$uid]) ? $langOf[$uid] : ($default === 'auto' ? 'en_US' : $default);
			$out[$lang][] = (int) $uid;
		}

		return $out;
	}

	/**
	 * @param string $lang Language
	 * @return Translate   Translations of DoliTalk in it
	 */
	protected function langs($lang)
	{
		global $conf;

		if (!isset($this->langsBy[$lang])) {
			$L = new Translate('', $conf);
			$L->setDefaultLang($lang);
			$L->loadLangs(array('main', 'dolitalk@dolitalk'));
			$this->langsBy[$lang] = $L;
		}

		return $this->langsBy[$lang];
	}
}
