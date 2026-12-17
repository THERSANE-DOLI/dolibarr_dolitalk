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
 * \file    class/dolitalkpresence.class.php
 * \ingroup dolitalk
 * \brief   Status and presence of the users: chosen by each one, or worked out from their activity and their leave
 */

require_once __DIR__.'/dolitalkaccess.class.php';
require_once __DIR__.'/../lib/dolitalk.lib.php';

/**
 * Status of a user, as the others see it (codes, the browser shows a coloured dot with its own shape):
 * - online: a tab of Dolibarr (or the app) is open and the user did something in the last 10 minutes;
 * - away: chosen, or a tab is open but nothing done for 10 minutes;
 * - busy: chosen (no sound, no notification for him; the others are told he will read later);
 * - holiday: an approved leave of the module Leave covers today (as busy for him);
 * - offline: no tab open for a few minutes, or he chose to be invisible.
 *
 * Only the last activity is kept, to the minute: no history. The administrator may turn the presence off
 * (TALK_PRESENCE): then nobody sees the status of the others, each one keeps his own (busy still silences him).
 */
class DoliTalkPresence
{
	/** Statuses a user may choose ('' = automatic) */
	const CHOICES = array('', 'away', 'busy', 'invisible');

	/** A tab tells it is open at least this often (seconds); older: offline */
	const SEEN = 180;

	/** Without activity for this long (seconds), online becomes away (Q26) */
	const IDLE = 600;

	/** Length of the personal message */
	const MESSAGE = 80;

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
	 * @return bool The users see the status of the others (TALK_PRESENCE, on by default)
	 */
	public static function shown()
	{
		return getDolGlobalInt('TALK_PRESENCE', 1) > 0;
	}

	/**
	 * Row of a user in the entity
	 *
	 * @param int $userId User
	 * @return object|null
	 */
	public function row($userId)
	{
		global $conf;

		// Every column: last_active_pc (1.2.0) is missing until the module is activated again
		$row = $this->db->getRow("SELECT * FROM ".$this->db->prefix()."talk_presence WHERE entity = ".((int) $conf->entity)." AND fk_user = ".((int) $userId));

		return is_object($row) ? $row : null;
	}

	/**
	 * Write the row of a user (made when missing)
	 *
	 * @param int                 $userId User
	 * @param array<string,mixed> $set    Column => SQL value already escaped and quoted
	 * @return bool
	 */
	protected function write($userId, array $set)
	{
		global $conf;

		$p = $this->db->prefix();
		if (!$this->row($userId)) {
			// Made meanwhile by another tab (unique key): updated below anyway
			$this->db->query("INSERT INTO ".$p."talk_presence (entity, fk_user) VALUES (".((int) $conf->entity).", ".((int) $userId).")");
		}
		$parts = array();
		foreach ($set as $col => $sqlValue) {
			$parts[] = $col." = ".$sqlValue;
		}

		return (bool) $this->db->query("UPDATE ".$p."talk_presence SET ".implode(', ', $parts)." WHERE entity = ".((int) $conf->entity)." AND fk_user = ".((int) $userId));
	}

	/**
	 * A tab of the user is open (and he did something when $active): at most one write a minute for each
	 *
	 * @param User $user   User
	 * @param bool $active He moved the mouse or typed since the last time
	 * @param int  $now    Time (tests)
	 * @param bool $pc     On a computer, not on a phone or a tablet
	 * @return bool
	 */
	public function touch(User $user, $active, $now = 0, $pc = true)
	{
		$now = $now ?: dol_now();
		$row = $this->row((int) $user->id);
		if (!$row && $this->write((int) $user->id, array('status' => "''"))) {
			$row = $this->row((int) $user->id);
		}
		$seen = $row && $row->last_seen ? (int) $this->db->jdate($row->last_seen) : 0;
		$was = $row && $row->last_active ? (int) $this->db->jdate($row->last_active) : 0;
		// Column of 1.2.0, missing until the module is activated again
		$pc = $pc && $active && $row && property_exists($row, 'last_active_pc');
		$wasPc = $pc && $row->last_active_pc ? (int) $this->db->jdate($row->last_active_pc) : 0;
		if ($row && $now - $seen < 50 && (!$active || $now - $was < 50) && (!$pc || $now - $wasPc < 50)) {
			return true;
		}
		$set = array('last_seen' => "'".$this->db->idate($now)."'");
		if ($active) {
			$set['last_active'] = "'".$this->db->idate($now)."'";
		}
		if ($pc) {
			$set['last_active_pc'] = "'".$this->db->idate($now)."'";
		}

		return $this->write((int) $user->id, $set);
	}

	/**
	 * The user chooses his status and his message
	 *
	 * @param User     $user         User
	 * @param string   $status       One of CHOICES
	 * @param int|null $until        End of the chosen status (null: until changed)
	 * @param string   $message      Personal message ('' for none)
	 * @param int|null $messageUntil End of the message (null: until changed)
	 * @return bool                  False when refused
	 */
	public function choose(User $user, $status, $until, $message, $messageUntil)
	{
		$this->error = '';
		if (!in_array($status, self::CHOICES, true)) {
			$this->error = 'bad_status';
			return false;
		}
		$message = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $message));
		// 255 characters in the column once the emojis are encoded
		if (dol_strlen($message) > self::MESSAGE || dol_strlen(dolitalkTextToDb($message)) > 255) {
			$this->error = 'too_long';
			return false;
		}
		$q = function ($ts) {
			return $ts ? "'".$this->db->idate((int) $ts)."'" : 'NULL';
		};

		return $this->write((int) $user->id, array(
			'status' => "'".$this->db->escape($status)."'",
			'status_until' => $status === '' ? 'NULL' : $q($until),
			'message' => $message === '' ? 'NULL' : "'".$this->db->escape(dolitalkTextToDb($message))."'",
			'message_until' => $message === '' ? 'NULL' : $q($messageUntil),
		));
	}

	/**
	 * Users on approved leave today (module Leave), with the last day of their leave
	 *
	 * @param int[] $userIds Users
	 * @param int   $now     Time (tests)
	 * @return array<int,int> User => last day of the leave (timestamp)
	 */
	public function onLeave(array $userIds, $now = 0)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
		if (!$ids || !isModEnabled('holiday')) {
			return array();
		}
		// A leave is made of calendar days: today in the time zone of the server
		$day = "'".date('Y-m-d', $now ?: dol_now())."'";
		// 3: approved (Holiday::STATUS_APPROVED)
		$rows = $this->db->getRows("SELECT fk_user, MAX(date_fin) AS last_day FROM ".$this->db->prefix()."holiday WHERE statut = 3 AND date_debut <= ".$day." AND date_fin >= ".$day
			." AND entity IN (".getEntity('holiday').") AND fk_user IN (".implode(',', $ids).") GROUP BY fk_user LIMIT 10000");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[(int) $r->fk_user] = (int) $this->db->jdate($r->last_day);
		}

		return $out;
	}

	/**
	 * Status of some users as the others see it
	 *
	 * @param int[] $userIds Users
	 * @param bool  $own     For the user himself: his invisible status shown as such, presence shown even turned off
	 * @param int   $now     Time (tests)
	 * @return array<int,array{s:string,m:string,until:int,seen:int}> User => status code, message, end of the status,
	 *                                                                 last seen (to the minute, 0 when unknown)
	 */
	public function states(array $userIds, $own = false, $now = 0)
	{
		global $conf;

		$now = $now ?: dol_now();
		$ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
		if (!$ids || (!$own && !self::shown())) {
			return array();
		}
		$rows = $this->db->getRows("SELECT fk_user, status, status_until, message, message_until, last_seen, last_active FROM ".$this->db->prefix()."talk_presence WHERE entity = ".((int) $conf->entity)." AND fk_user IN (".implode(',', $ids).") LIMIT 10000");
		$by = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$by[(int) $r->fk_user] = $r;
		}
		$leave = $this->onLeave($ids, $now);
		$out = array();
		foreach ($ids as $id) {
			$r = isset($by[$id]) ? $by[$id] : null;
			$seen = $r && $r->last_seen ? (int) $this->db->jdate($r->last_seen) : 0;
			$active = $r && $r->last_active ? (int) $this->db->jdate($r->last_active) : 0;
			$chosen = $r ? (string) $r->status : '';
			$until = $r && $r->status_until ? (int) $this->db->jdate($r->status_until) : 0;
			if ($chosen !== '' && $until && $until <= $now) {
				// The chosen status ended: automatic again
				$chosen = '';
				$until = 0;
			}
			$message = $r && $r->message !== null ? dolitalkTextFromDb($r->message) : '';
			$messageUntil = $r && $r->message_until ? (int) $this->db->jdate($r->message_until) : 0;
			if ($messageUntil && $messageUntil <= $now) {
				$message = '';
			}
			$open = $seen && $now - $seen <= self::SEEN;
			if ($chosen === 'invisible') {
				$s = $own ? 'invisible' : 'offline';
				// Invisible: never when he was last seen
				$seen = $own ? $seen : 0;
				$message = $own ? $message : '';
			} elseif ($chosen === 'busy') {
				$s = 'busy';
			} elseif (isset($leave[$id])) {
				$s = 'holiday';
				$until = $leave[$id];
			} elseif ($chosen === 'away') {
				$s = 'away';
			} elseif ($open) {
				$s = $active && $now - $active <= self::IDLE ? 'online' : 'away';
				$until = 0;
			} else {
				$s = 'offline';
				$until = 0;
			}
			$out[$id] = array('s' => $s, 'm' => $message, 'until' => $until, 'seen' => $seen ? $seen - ($seen % 60) : 0);
		}

		return $out;
	}

	/**
	 * Tell the colleagues the status of a user changed (numbers only): they read it again
	 *
	 * @param User $user User
	 * @return int       Rows written by the real time service
	 */
	public function ring(User $user)
	{
		if (!self::shown() || !dolitalkRealtimeActive()) {
			return 0;
		}
		$topics = array();
		foreach (DoliTalkAccess::directory($this->db, $user, '', 200) as $r) {
			$topics[] = 'user/'.((int) $r->rowid);
		}
		// His other tabs and devices too
		$topics[] = 'user/'.((int) $user->id);

		return max(0, (int) realtimePublish('talk', $topics, 'presence', array('u' => (int) $user->id), $user));
	}
}
