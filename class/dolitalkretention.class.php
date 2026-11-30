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
 * \file    class/dolitalkretention.class.php
 * \ingroup dolitalk
 * \brief   How long messages are kept, and the planned job that removes the older ones (lot T5)
 */

require_once __DIR__.'/dolitalkattach.class.php';
require_once __DIR__.'/dolitalkaccess.class.php';

/**
 * Two durations (John, 2026-11-30):
 * - TALK_RETENTION_DAYS: direct conversations and groups, 365 days by default;
 * - TALK_RETENTION_THREADS_DAYS: threads of the cards, kept without limit by default (they document the object).
 * 0 = no limit. A missing constant is its default (getDolGlobalInt() reads a stored 0 as 0).
 *
 * The planned job removes the messages older than that, their files and reactions; an emptied conversation keeps its
 * members. A message answering a removed one shows « message removed » in its quote.
 */
class DoliTalkRetention
{
	/** Durations offered, in days (0: no limit) */
	const CHOICES = array(0, 90, 180, 365, 730, 1825);

	/** Messages removed by one pass at most (the next pass goes on) */
	const BATCH = 2000;

	/** @var DoliDB */
	protected $db;

	/** @var string Output of the planned job */
	public $output = '';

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
	 * @param bool $threads Threads of the cards (true) or direct conversations and groups (false)
	 * @return int          Days messages are kept, 0 = no limit
	 */
	public static function days($threads)
	{
		return $threads ? max(0, getDolGlobalInt('TALK_RETENTION_THREADS_DAYS', 0)) : max(0, getDolGlobalInt('TALK_RETENTION_DAYS', 365));
	}

	/**
	 * Planned job: remove the messages kept longer than their duration, in the current entity
	 *
	 * @param int $now Time (tests)
	 * @return int     0 when done (planned job), < 0 on error
	 */
	public function purge($now = 0)
	{
		$now = $now ?: dol_now();
		$this->output = '';
		if (!DoliTalkAccess::serving()) {
			return 0;
		}
		$total = 0;
		foreach (array(false, true) as $threads) {
			$days = self::days($threads);
			if ($days <= 0) {
				continue;
			}
			$n = $this->purgeKind($threads, $now - $days * 86400);
			if ($n < 0) {
				return -1;
			}
			$total += $n;
		}
		$this->output = $total.' message(s) removed';

		return 0;
	}

	/**
	 * @param bool $threads Threads of the cards, or direct conversations and groups
	 * @param int  $before  Messages written before this time go
	 * @return int          Messages removed, < 0 on error
	 */
	protected function purgeKind($threads, $before)
	{
		global $conf;

		$p = $this->db->prefix();
		$types = $threads ? "'object'" : "'direct', 'group'";
		$rows = $this->db->getRows("SELECT m.rowid, m.fk_conversation FROM ".$p."talk_message as m INNER JOIN ".$p."talk_conversation as c ON c.rowid = m.fk_conversation"
			." WHERE c.entity = ".((int) $conf->entity)." AND c.type IN (".$types.") AND m.datec < '".$this->db->idate($before)."' ORDER BY m.rowid LIMIT ".self::BATCH);
		if (!is_array($rows) || !$rows) {
			return 0;
		}
		$ids = array();
		$convs = array();
		foreach ($rows as $r) {
			$ids[] = (int) $r->rowid;
			$convs[(int) $r->fk_conversation] = 1;
		}
		$in = implode(',', $ids);
		// Files first (directories), then the rows
		$files = new DoliTalkFile($this->db);
		$withFiles = $this->db->getRows("SELECT DISTINCT fk_conversation, fk_message FROM ".$p."talk_file WHERE fk_message IN (".$in.") LIMIT ".self::BATCH);
		foreach (is_array($withFiles) ? $withFiles : array() as $f) {
			$files->deleteForMessage((int) $f->fk_conversation, (int) $f->fk_message);
		}
		$this->db->begin();
		$ok = $this->db->query("DELETE FROM ".$p."talk_reaction WHERE fk_message IN (".$in.")")
			&& $this->db->query("DELETE FROM ".$p."talk_message WHERE rowid IN (".$in.")");
		foreach (array_keys($convs) as $cid) {
			// Its last message is the newest one left (0 when emptied: it keeps its members)
			$ok = $ok && $this->db->query("UPDATE ".$p."talk_conversation SET fk_last_message = COALESCE((SELECT MAX(x.rowid) FROM ".$p."talk_message as x WHERE x.fk_conversation = ".$cid."), 0) WHERE rowid = ".$cid);
		}
		if (!$ok) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -1;
		}
		$this->db->commit();

		return count($ids);
	}
}
