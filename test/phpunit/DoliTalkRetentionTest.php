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
 * \file    test/phpunit/DoliTalkRetentionTest.php
 * \ingroup dolitalk
 * \brief   Lot T5: retention of the messages, search in his conversations
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the retention and of the search
 */
class DoliTalkRetentionTest extends DoliTalkTestCase
{
	/** @var User[] ma, mb: messaging; mc: messaging, outside */
	protected $m = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		foreach (array('ma', 'mb', 'mc') as $k) {
			$this->m[$k] = $this->makeUser($k, array('messaging'));
		}
		// a: threads and messaging (the search needs the messaging)
		$this->users['a']->addrights(0, 'dolitalk', 'messaging');
		$a = new User($this->db);
		$a->fetch($this->users['a']->id);
		$a->getrights();
		$this->users['a'] = $a;
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		foreach (array('TALK_RETENTION_DAYS', 'TALK_RETENTION_THREADS_DAYS') as $k) {
			dolibarr_del_const($this->db, $k, 0);
			unset($conf->global->$k);
		}
		parent::tearDown();
	}

	/**
	 * @param int $mid  Message
	 * @param int $days Written this many days ago
	 * @return void
	 */
	protected function age($mid, $days)
	{
		$this->db->query("UPDATE ".$this->db->prefix()."talk_message SET datec = '".$this->db->idate(dol_now() - $days * 86400)."' WHERE rowid = ".((int) $mid));
	}

	/**
	 * @param int $cid Conversation
	 * @return int[]   Its messages
	 */
	protected function messagesOf($cid)
	{
		$rows = $this->db->getRows("SELECT rowid FROM ".$this->db->prefix()."talk_message WHERE fk_conversation = ".((int) $cid)." ORDER BY rowid LIMIT 100");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[] = (int) $r->rowid;
		}

		return $out;
	}

	/**
	 * @return void
	 */
	public function testRetentionTwoDurations()
	{
		global $conf;

		$this->assertSame(365, DoliTalkRetention::days(false));
		$this->assertSame(0, DoliTalkRetention::days(true));
		$msg = new DoliTalkMessage($this->db);
		$conv = new DoliTalkConversation($this->db);
		$cid = $conv->directFor($this->m['ma'], (int) $this->m['mb']->id);
		$direct = $conv->forUser($this->m['ma'], $cid);
		$old = $msg->post($this->m['ma'], $direct, 'Old one');
		$recent = $msg->post($this->m['mb'], $direct, 'Recent one', $old);
		$this->age($old, 400);
		$thread = $this->thread();
		$tOld = $msg->post($this->users['a'], $thread, 'Old thread message');
		$this->age($tOld, 400);
		// A file of the old message, as store() leaves it (when the command line user may write there)
		$dir = DoliTalkFile::dir($cid, $old);
		$root = DoliTalkFile::root();
		$withFile = !is_dir($root) || is_writable($root);
		if ($withFile) {
			dol_mkdir($dir);
			file_put_contents($dir.'/a.txt', 'x');
		}
		$this->db->query("INSERT INTO ".$this->db->prefix()."talk_file (fk_conversation, fk_message, fk_user, filename, filesize, datec) VALUES (".$cid.", ".$old.", ".((int) $this->m['ma']->id).", 'a.txt', 1, '".$this->db->idate(dol_now())."')");
		(new DoliTalkReaction($this->db))->react($this->m['mb'], $direct, $old, 'like');

		// Defaults: one year for the conversations, the threads kept
		$ret = new DoliTalkRetention($this->db);
		$this->assertSame(0, $ret->purge());
		$this->assertSame(array($recent), $this->messagesOf($cid));
		$this->assertSame(array($tOld), $this->messagesOf((int) $thread->rowid));
		if ($withFile) {
			$this->assertDirectoryDoesNotExist($dir);
		}
		$this->assertSame(0, (int) $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."talk_file WHERE fk_message = ".$old)->n);
		$this->assertSame(0, (int) $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."talk_reaction WHERE fk_message = ".$old)->n);
		// The answer quotes a removed message, the conversation keeps its members
		$list = $msg->listing($cid);
		$this->assertTrue($list['messages'][0]['reply']['deleted']);
		$this->assertNotNull($conv->member($cid, (int) $this->m['ma']->id));

		// Threads limited too; the conversation emptied keeps its members and has no last message
		$conf->global->TALK_RETENTION_THREADS_DAYS = 90;
		$this->age($recent, 400);
		$this->assertSame(0, $ret->purge());
		$this->assertSame(array(), $this->messagesOf((int) $thread->rowid));
		$this->assertSame(array(), $this->messagesOf($cid));
		$this->assertSame(0, (int) $this->db->getRow("SELECT fk_last_message FROM ".$this->db->prefix()."talk_conversation WHERE rowid = ".$cid)->fk_last_message);
		$this->assertNotNull($conv->member($cid, (int) $this->m['mb']->id));
		$this->assertStringContainsString('2 message(s)', $ret->output);

		// No limit: nothing removed
		$conf->global->TALK_RETENTION_DAYS = 0;
		$keep = $msg->post($this->m['ma'], $direct, 'Kept');
		$this->age($keep, 5000);
		$this->assertSame(0, $ret->purge());
		$this->assertSame(array($keep), $this->messagesOf($cid));
	}

	/**
	 * @return void
	 */
	public function testSearchInHisConversations()
	{
		$msg = new DoliTalkMessage($this->db);
		$conv = new DoliTalkConversation($this->db);
		$search = new DoliTalkSearch($this->db);
		$ma = $this->m['ma'];
		$mb = $this->m['mb'];
		$cid = $conv->directFor($ma, (int) $mb->id);
		$direct = $conv->forUser($ma, $cid);
		$hit = $msg->post($mb, $direct, 'The flange DN50 arrives Tuesday');
		$gone = $msg->post($ma, $direct, 'flange to remove');
		$msg->erase($ma, $direct, $gone);
		// A conversation of others
		$other = $conv->directFor($this->m['mc'], (int) $mb->id);
		$msg->post($mb, $conv->forUser($mb, $other), 'Another flange');

		$found = $search->search($ma, 'FLANGE');
		$this->assertCount(1, $found);
		$this->assertSame($hit, $found[0]['m']);
		$this->assertSame('direct', $found[0]['type']);
		$this->assertSame((int) $mb->id, $found[0]['with']);
		$this->assertSame(array(), $search->search($ma, 'f'));
		// A mention found by the name of the user mentioned
		$mention = $msg->post($ma, $direct, 'Ask @{'.((int) $mb->id).'} please');
		$this->assertSame($mention, $search->search($ma, 'Test mb')[0]['m']);

		// Threads of cards: only the followed ones
		$a = $this->users['a'];
		$thread = $this->thread();
		$t = $msg->post($this->users['b'], $thread, 'Thread about flange');
		$this->assertSame(array(), array_filter($search->search($a, 'thread about'), function ($r) {
			return $r['type'] === 'object';
		}));
		$conv->setFollowing((int) $thread->rowid, (int) $a->id, true);
		$found = $search->search($a, 'thread about');
		$this->assertSame($t, $found[0]['m']);
		$this->assertStringContainsString('/societe/card.php', $found[0]['url']);

		// Extract around what was found, never cutting a mention
		$long = str_repeat('word ', 60).'@{12} target '.str_repeat('end ', 60);
		$ex = DoliTalkSearch::extract($long, 'target');
		$this->assertStringContainsString('target', $ex);
		$this->assertDoesNotMatchRegularExpression('/@\{\d*$|^…\s*\d*\}/u', $ex);
	}

	/**
	 * @return void
	 */
	public function testNotificationsPreference()
	{
		$this->assertSame('{"on":1,"notify":1,"direct":70,"group":50,"mention":80,"call":80}', DoliTalkPrefs::check('sounds', '{"on":1,"notify":true}'));
		$u = new User($this->db);
		$u->fetch((int) $this->m['ma']->id, '', '', 1);
		$this->assertSame(0, DoliTalkPrefs::read($u)['sounds']['notify']);
	}
}
