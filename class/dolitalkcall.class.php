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
 * \file    class/dolitalkcall.class.php
 * \ingroup dolitalk
 * \brief   Calls by a video service plugged in (lot T8): Jitsi Meet first, others by the hook dolitalkCallProviders
 */

require_once __DIR__.'/dolitalkconversation.class.php';

/**
 * A service of calls. DoliTalk never carries the voice nor the video (§7.3 of the analysis): it makes a room at the
 * service and gives each member the address to join it.
 *
 * Another module adds its service by the hook dolitalkCallProviders (context « dolitalk »): it puts objects of a class
 * extending this one in $hookmanager->results['providers'].
 */
abstract class DoliTalkCallProvider
{
	/**
	 * @return string Code of the service ([a-z0-9_]{1,32}), stored with each call
	 */
	abstract public function code();

	/**
	 * @return string Name shown in the setup (already translated)
	 */
	abstract public function label();

	/**
	 * @return bool The service has what it needs (its settings)
	 */
	abstract public function ready();

	/**
	 * A new room, impossible to guess (never made of the number of the conversation)
	 *
	 * @param object $conversation Row of the conversation
	 * @param User   $author       User who starts the call
	 * @return string              Name of the room
	 */
	abstract public function newRoom($conversation, User $author);

	/**
	 * Address that opens the room for a user (his name, signed token when the service asks one)
	 *
	 * @param string $room  Room
	 * @param User   $user  User
	 * @param bool   $video Video call (false: voice only)
	 * @param int    $until End of the validity of the address (timestamp)
	 * @return string       Address (https), '' on error
	 */
	abstract public function joinUrl($room, User $user, $video, $until);
}

/**
 * Jitsi Meet (John, 2026-11-29): the address of the server of the company (TALK_JITSI_URL), or the public meet.jit.si
 * (the organiser must log in there and the call goes through a third party: said in the setup). With an application
 * id and a secret (TALK_JITSI_APPID, TALK_JITSI_SECRET stored encrypted) DoliTalk signs a JWT (HS256) so that only the
 * users of Dolibarr open rooms on a server with token authentication.
 */
class DoliTalkCallJitsi extends DoliTalkCallProvider
{
	/**
	 * @return string
	 */
	public function code()
	{
		return 'jitsi';
	}

	/**
	 * @return string
	 */
	public function label()
	{
		return 'Jitsi Meet';
	}

	/**
	 * @return string Address of the server, without the last slash ('' when not set or not https)
	 */
	public static function server()
	{
		$url = rtrim(trim(getDolGlobalString('TALK_JITSI_URL')), '/');

		return preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$#i', $url) ? $url : '';
	}

	/**
	 * @return bool
	 */
	public function ready()
	{
		return self::server() !== '';
	}

	/**
	 * @param object $conversation Row of the conversation
	 * @param User   $author       User
	 * @return string              « DoliTalk » and 20 random letters and digits (Jitsi accepts them in a room name)
	 */
	public function newRoom($conversation, User $author)
	{
		$alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		$room = 'DoliTalk';
		for ($i = 0; $i < 20; $i++) {
			$room .= $alphabet[random_int(0, strlen($alphabet) - 1)];
		}

		return $room;
	}

	/**
	 * @param string $room  Room
	 * @param User   $user  User
	 * @param bool   $video Video call
	 * @param int    $until End of the validity
	 * @return string
	 */
	public function joinUrl($room, User $user, $video, $until)
	{
		global $langs;

		$server = self::server();
		if ($server === '' || !preg_match('/^[A-Za-z0-9]{8,64}$/', (string) $room)) {
			return '';
		}
		$name = $user->getFullName($langs);
		$url = $server.'/'.$room;
		$jwt = self::token($room, $user, $until);
		if ($jwt !== '') {
			$url .= '?jwt='.$jwt;
		}
		// Settings of the page of Jitsi given in the fragment (never sent to the server of Jitsi)
		$hash = array('userInfo.displayName' => json_encode($name));
		if (!$video) {
			$hash['config.startAudioOnly'] = 'true';
			$hash['config.startWithVideoMuted'] = 'true';
		}
		$parts = array();
		foreach ($hash as $k => $v) {
			$parts[] = $k.'='.rawurlencode($v);
		}

		return $url.'#'.implode('&', $parts);
	}

	/**
	 * JWT of the token authentication of Jitsi (prosody, « token » mode): only when an application id and a secret are
	 * set
	 *
	 * @param string $room  Room
	 * @param User   $user  User
	 * @param int    $until End of the validity
	 * @return string       Token, '' without settings
	 */
	public static function token($room, User $user, $until)
	{
		global $langs;

		$appId = getDolGlobalString('TALK_JITSI_APPID');
		$secret = getDolGlobalString('TALK_JITSI_SECRET') !== '' ? dolDecrypt(getDolGlobalString('TALK_JITSI_SECRET')) : '';
		if ($appId === '' || $secret === '') {
			return '';
		}
		$host = (string) parse_url(self::server(), PHP_URL_HOST);
		$b64 = function ($x) {
			return rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
		};
		$head = $b64(json_encode(array('alg' => 'HS256', 'typ' => 'JWT')));
		$body = $b64(json_encode(array(
			'aud' => 'jitsi',
			'iss' => $appId,
			'sub' => $host,
			'room' => $room,
			'nbf' => dol_now() - 60,
			'exp' => (int) $until,
			'context' => array('user' => array('id' => (string) $user->id, 'name' => $user->getFullName($langs))),
		)));

		return $head.'.'.$body.'.'.$b64(hash_hmac('sha256', $head.'.'.$body, $secret, true));
	}
}

/**
 * Calls of the conversations: a call is a message of the conversation (« Alice started a call », Join), active
 * ACTIVE_SECONDS; the members are rung (event « msg » with cl = 1) and notified by Web Push when DoliTalk is closed.
 * Only in direct conversations and groups (never in the thread of a card), not in an archived group.
 */
class DoliTalkCall
{
	/** A call can be joined during ... seconds */
	const ACTIVE_SECONDS = 3 * 3600;

	/** The members are rung during ... seconds (one ring by user, at one place) */
	const RING_SECONDS = 30;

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
	 * Services known: Jitsi, then the ones of the hook dolitalkCallProviders
	 *
	 * @return array<string,DoliTalkCallProvider> Code => service
	 */
	public static function providers()
	{
		global $hookmanager;

		$list = array('jitsi' => new DoliTalkCallJitsi());
		if (is_object($hookmanager)) {
			$hookmanager->initHooks(array('dolitalk'));
			$parameters = array();
			$dummy = null;
			$action = '';
			$hookmanager->executeHooks('dolitalkCallProviders', $parameters, $dummy, $action);
			$more = isset($hookmanager->resArray['providers']) ? $hookmanager->resArray['providers'] : array();
			foreach (is_array($more) ? $more : array() as $p) {
				if ($p instanceof DoliTalkCallProvider && preg_match('/^[a-z0-9_]{1,32}$/', $p->code()) && !isset($list[$p->code()])) {
					$list[$p->code()] = $p;
				}
			}
		}

		return $list;
	}

	/**
	 * @return DoliTalkCallProvider|null The service chosen by the administrator (TALK_CALL_PROVIDER), when ready
	 */
	public static function provider()
	{
		$code = getDolGlobalString('TALK_CALL_PROVIDER');
		if ($code === '') {
			return null;
		}
		$list = self::providers();

		return isset($list[$code]) && $list[$code]->ready() ? $list[$code] : null;
	}

	/**
	 * Start a call in a conversation: the room, the message of the call
	 *
	 * @param User   $user         User (member, checked by the caller with forUser())
	 * @param object $conversation Row of the conversation (direct or group)
	 * @param bool   $video        Video call
	 * @return int                 Id of the message of the call, < 0 on error
	 */
	public function start(User $user, $conversation, $video)
	{
		$this->error = '';
		$provider = self::provider();
		if (!$provider) {
			$this->error = 'no_provider';
			return -1;
		}
		if (!in_array($conversation->type, array('direct', 'group'), true) || !empty($conversation->archived)) {
			$this->error = 'forbidden';
			return -1;
		}
		$room = $provider->newRoom($conversation, $user);
		require_once __DIR__.'/dolitalkmessage.class.php';
		$msg = new DoliTalkMessage($this->db);
		$p = $this->db->prefix();
		$this->db->begin();
		$mid = $msg->postCall($user, $conversation);
		if ($mid < 0) {
			$this->db->rollback();
			$this->error = $msg->error;
			return -1;
		}
		$ok = $this->db->query("INSERT INTO ".$p."talk_call (fk_conversation, fk_message, fk_user, provider, room, video, datec) VALUES ("
			.((int) $conversation->rowid).", ".((int) $mid).", ".((int) $user->id).", '".$this->db->escape($provider->code())."', '".$this->db->escape($room)."', ".($video ? 1 : 0).", '".$this->db->idate(dol_now())."')");
		if (!$ok) {
			$this->db->rollback();
			$this->error = 'sql';
			return -1;
		}
		$this->db->commit();
		$msg->ringCall($conversation, $mid, $user, (bool) $video);

		return $mid;
	}

	/**
	 * Calls of some messages (shown in the conversation)
	 *
	 * @param int[] $messageIds Messages
	 * @param int   $now        Time (tests)
	 * @return array<int,array{id:int,video:bool,active:bool,at:int}> Message => call
	 */
	public function forMessages(array $messageIds, $now = 0)
	{
		$now = $now ?: dol_now();
		$ids = array_filter(array_map('intval', $messageIds));
		if (!$ids) {
			return array();
		}
		$rows = $this->db->getRows("SELECT rowid, fk_message, video, datec FROM ".$this->db->prefix()."talk_call WHERE fk_message IN (".implode(',', $ids).") LIMIT 1000");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$at = (int) $this->db->jdate($r->datec);
			$out[(int) $r->fk_message] = array('id' => (int) $r->rowid, 'video' => (int) $r->video > 0, 'active' => $at + self::ACTIVE_SECONDS > $now, 'at' => $at);
		}

		return $out;
	}

	/**
	 * Address to join a call of a conversation, for a user who may read it (checked by the caller)
	 *
	 * @param User   $user         User
	 * @param object $conversation Row of the conversation
	 * @param int    $callId       Call
	 * @param int    $now          Time (tests)
	 * @return string              Address, '' when ended, unknown or the service is gone ($this->error)
	 */
	public function joinUrl(User $user, $conversation, $callId, $now = 0)
	{
		$now = $now ?: dol_now();
		$r = $this->db->getRow("SELECT provider, room, video, datec FROM ".$this->db->prefix()."talk_call WHERE rowid = ".((int) $callId)." AND fk_conversation = ".((int) $conversation->rowid));
		if (!is_object($r)) {
			$this->error = 'not_found';
			return '';
		}
		$start = (int) $this->db->jdate($r->datec);
		if ($start + self::ACTIVE_SECONDS <= $now) {
			$this->error = 'ended';
			return '';
		}
		$list = self::providers();
		if (!isset($list[$r->provider]) || !$list[$r->provider]->ready()) {
			$this->error = 'no_provider';
			return '';
		}
		$url = $list[$r->provider]->joinUrl((string) $r->room, $user, (int) $r->video > 0, $start + self::ACTIVE_SECONDS);
		if ($url === '') {
			$this->error = 'no_provider';
		}

		return $url;
	}
}
