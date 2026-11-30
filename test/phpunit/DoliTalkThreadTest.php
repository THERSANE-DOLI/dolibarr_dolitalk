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
 * \file    test/phpunit/DoliTalkThreadTest.php
 * \ingroup dolitalk
 * \brief   Lot T1: access, key of the card, thread of a card, messages, read state, real time
 */

use PHPUnit\Framework\TestCase;

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the thread of a card
 */
class DoliTalkThreadTest extends TestCase
{
	/** @var DoliDB */
	protected $db;

	/** @var User[] a, b: threads; c: no right; x: external (linked to a third party) with the right; off: disabled with the right */
	protected $users = array();

	/** @var int A third party of the tests */
	protected $socid = 0;

	/** @var string */
	protected $savedMode = '';

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		global $db, $conf;

		$this->db = $db;
		$this->cleanup();
		// A third party of the tests
		$db->query("INSERT INTO ".$db->prefix()."societe (nom, entity, client, datec) VALUES ('dttest".getmypid()."', ".((int) $conf->entity).", 1, '".$db->idate(dol_now())."')");
		$this->socid = (int) $db->last_insert_id($db->prefix().'societe');
		$this->savedMode = getDolGlobalString('REALTIME_MODE');
		$this->users['a'] = $this->makeUser('a', array('threads'));
		$this->users['b'] = $this->makeUser('b', array('threads'));
		$this->users['c'] = $this->makeUser('c', array());
		$this->users['x'] = $this->makeUser('x', array('threads'), $this->socid);
		$this->users['off'] = $this->makeUser('off', array('threads'));
		$this->users['off']->setstatus(0);
		$this->users['off']->fetch($this->users['off']->id);
		$this->users['off']->getrights();
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		$this->cleanup();
		dolibarr_set_const($this->db, 'REALTIME_MODE', $this->savedMode ?: 'standard', 'chaine', 0, '', 0);
		$conf->global->REALTIME_MODE = $this->savedMode ?: 'standard';
		dolibarr_del_const($this->db, 'TALK_SEND_PER_MINUTE', 0);
		unset($conf->global->TALK_SEND_PER_MINUTE);
		dolibarr_del_const($this->db, 'TALK_THREADS', 0);
		unset($conf->global->TALK_THREADS);
	}

	/**
	 * Users, conversations and events of the tests (also the ones left by a test stopped before its end)
	 *
	 * @return void
	 */
	protected function cleanup()
	{
		$p = $this->db->prefix();
		$this->db->query("DELETE FROM ".$p."talk_message WHERE fk_conversation IN (SELECT rowid FROM ".$p."talk_conversation WHERE elementtype LIKE 'dttest%' OR fk_user_creat IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%'))");
		$this->db->query("DELETE FROM ".$p."talk_member WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."talk_conversation WHERE elementtype LIKE 'dttest%' OR fk_user_creat IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."realtime_event WHERE module = 'talk'");
		$this->db->query("DELETE FROM ".$p."user_rights WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."user WHERE login LIKE 'dttest%'");
		$this->db->query("DELETE FROM ".$p."talk_conversation WHERE type = 'object' AND elementtype = 'societe' AND fk_element IN (SELECT rowid FROM ".$p."societe WHERE nom LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."societe WHERE nom LIKE 'dttest%'");
	}

	/**
	 * @param string   $k      Suffix
	 * @param string[] $rights Rights of DoliTalk (first level)
	 * @param int      $socid  Third party (external user)
	 * @return User
	 */
	protected function makeUser($k, array $rights, $socid = 0)
	{
		global $user;

		$u = new User($this->db);
		$u->login = 'dttest'.$k.getmypid();
		$u->lastname = 'Test '.$k;
		$u->entity = 1;
		$res = $u->create($user);
		$this->assertGreaterThan(0, $res, (string) $u->error);
		foreach ($rights as $r) {
			$u->addrights(0, 'dolitalk', $r);
		}
		$u->addrights(0, 'societe', 'lire');
		$u->addrights(0, 'societe', 'client');
		if ($socid) {
			$this->db->query("UPDATE ".$this->db->prefix()."user SET fk_soc = ".((int) $socid)." WHERE rowid = ".((int) $u->id));
		}
		$u = new User($this->db);
		$u->fetch($res);
		$u->getrights();

		return $u;
	}

	/**
	 * @return object Row of the thread of the third party, made by user a
	 */
	protected function thread()
	{
		$conv = new DoliTalkConversation($this->db);
		$this->assertGreaterThan(0, $conv->threadFor($this->users['a'], 'societe', $this->socid));

		return $conv->findThread('societe', $this->socid);
	}

	/**
	 * @return void
	 */
	public function testOnlyInternalActiveUsersWithTheRight()
	{
		$this->assertTrue(DoliTalkAccess::can($this->users['a'], 'threads'));
		$this->assertFalse(DoliTalkAccess::can($this->users['a'], 'messaging'));
		$this->assertFalse(DoliTalkAccess::can($this->users['c'], 'threads'));
		// External user: never, even with the right checked
		$this->assertTrue((bool) $this->users['x']->hasRight('dolitalk', 'threads', 'use'));
		$this->assertFalse(DoliTalkAccess::can($this->users['x'], 'threads'));
		$this->assertFalse(DoliTalkAccess::can($this->users['off'], 'threads'));
		$this->assertFalse(DoliTalkAccess::can(null, 'threads'));
		// Same answer from the tables of rights, for many users at once
		$ids = array_map(function ($u) {
			return (int) $u->id;
		}, $this->users);
		$allowed = DoliTalkAccess::allowedUsers($this->db, $ids, 'threads');
		sort($allowed);
		$expected = array((int) $this->users['a']->id, (int) $this->users['b']->id);
		sort($expected);
		$this->assertSame($expected, $allowed);
		$this->assertSame(array(), DoliTalkAccess::allowedUsers($this->db, $ids, 'messaging'));
	}

	/**
	 * @return void
	 */
	public function testThreadsTurnedOffByTheAdministrator()
	{
		global $conf;

		$a = $this->users['a'];
		$key = DoliTalkAccess::threadKey($a, 'societe', $this->socid, dol_now());
		$this->assertTrue(DoliTalkAccess::threadsOn());
		dolibarr_set_const($this->db, 'TALK_THREADS', '0', 'chaine', 0, '', 0);
		$conf->global->TALK_THREADS = '0';
		// Off: refused everywhere, even with the right and a valid key, and nobody is told any more
		$this->assertFalse(DoliTalkAccess::can($a, 'threads'));
		$this->assertSame('forbidden', DoliTalkAccess::threadDenied($a, 'societe', $this->socid, $key));
		$this->assertSame(array(), DoliTalkAccess::allowedUsers($this->db, array((int) $a->id), 'threads'));
		// The messaging is not concerned
		$this->assertSame(array(), DoliTalkAccess::allowedUsers($this->db, array((int) $a->id), 'messaging'));
		$conf->global->TALK_THREADS = '1';
		$this->assertSame('', DoliTalkAccess::threadDenied($a, 'societe', $this->socid, $key));
	}

	/**
	 * @return void
	 */
	public function testRightByGroupOfUsers()
	{
		global $user;

		$g = new UserGroup($this->db);
		$g->name = 'dttestgroup'.getmypid();
		$g->entity = 1;
		$this->assertGreaterThan(0, $g->create($user));
		$g->addrights(0, 'dolitalk', 'messaging');
		$this->users['c']->SetInGroup($g->id, 1);
		$this->assertSame(array((int) $this->users['c']->id), DoliTalkAccess::allowedUsers($this->db, array((int) $this->users['c']->id), 'messaging'));
		$g->delete($user);
	}

	/**
	 * @return void
	 */
	public function testKeyOfTheCard()
	{
		$a = $this->users['a'];
		$now = dol_now();
		$key = DoliTalkAccess::threadKey($a, 'societe', $this->socid, $now);
		$this->assertSame(1, DoliTalkAccess::checkThreadKey($a, 'societe', $this->socid, $key));
		// Another user, another object, a changed key: refused
		$this->assertSame(-1, DoliTalkAccess::checkThreadKey($this->users['b'], 'societe', $this->socid, $key));
		$this->assertSame(-1, DoliTalkAccess::checkThreadKey($a, 'societe', $this->socid + 1, $key));
		$this->assertSame(-1, DoliTalkAccess::checkThreadKey($a, 'commande', $this->socid, $key));
		$this->assertSame(-1, DoliTalkAccess::checkThreadKey($a, 'societe', $this->socid, substr($key, 0, -1).'0'));
		$this->assertSame(-1, DoliTalkAccess::checkThreadKey($a, 'societe', $this->socid, ''));
		// A card left open more than a day: load it again
		$old = DoliTalkAccess::threadKey($a, 'societe', $this->socid, $now - DoliTalkAccess::KEY_LIFE - 10);
		$this->assertSame(0, DoliTalkAccess::checkThreadKey($a, 'societe', $this->socid, $old));
		$this->assertSame('expired', DoliTalkAccess::threadDenied($a, 'societe', $this->socid, $old));
		$this->assertSame('', DoliTalkAccess::threadDenied($a, 'societe', $this->socid, $key));
		// Key right but no right of the threads, or external user
		$this->assertSame('forbidden', DoliTalkAccess::threadDenied($this->users['c'], 'societe', $this->socid, DoliTalkAccess::threadKey($this->users['c'], 'societe', $this->socid, $now)));
		$this->assertSame('forbidden', DoliTalkAccess::threadDenied($this->users['x'], 'societe', $this->socid, DoliTalkAccess::threadKey($this->users['x'], 'societe', $this->socid, $now)));
	}

	/**
	 * @return void
	 */
	public function testRightToReadTheObjectCheckedAgain()
	{
		$b = $this->users['b'];
		$key = DoliTalkAccess::threadKey($b, 'societe', $this->socid, dol_now());
		$this->assertSame('', DoliTalkAccess::threadDenied($b, 'societe', $this->socid, $key));
		// The right to read the third parties removed after the card was shown: the thread is closed to him
		$b->delrights(0, 'societe', 'lire');
		$b2 = new User($this->db);
		$b2->fetch($b->id);
		$b2->getrights();
		$this->assertSame('object', DoliTalkAccess::threadDenied($b2, 'societe', $this->socid, DoliTalkAccess::threadKey($b2, 'societe', $this->socid, dol_now())));
		// An object of another module: its key is the proof
		$this->assertTrue(DoliTalkAccess::canReadObject($b2, 'dttest_thing', 5));
		$this->assertFalse(DoliTalkAccess::canReadObject($b2, 'Bad Element', 5));
	}

	/**
	 * @return void
	 */
	public function testWriteChangeRemoveOwnMessagesOnly()
	{
		$a = $this->users['a'];
		$b = $this->users['b'];
		$t = $this->thread();
		// The same thread for everyone
		$conv = new DoliTalkConversation($this->db);
		$this->assertSame((int) $t->rowid, $conv->threadFor($b, 'societe', $this->socid));

		$msg = new DoliTalkMessage($this->db);
		$m1 = $msg->post($a, $t, "  Hello <b>Bob</b>\r\nsecond line  ");
		$this->assertGreaterThan(0, $m1);
		$this->assertSame(-1, $msg->post($a, $t, "   "));
		$this->assertSame('empty', $msg->error);
		$this->assertSame(-1, $msg->post($a, $t, str_repeat('x', DoliTalkMessage::MAX_LENGTH + 1)));
		$this->assertSame('too_long', $msg->error);

		$list = $msg->listing((int) $t->rowid);
		$this->assertCount(1, $list['messages']);
		// Stored as typed (plain text, escaped when shown), new lines normalised, spaces around trimmed
		$this->assertSame("Hello <b>Bob</b>\nsecond line", $list['messages'][0]['text']);

		// B may not change nor remove the message of A
		$this->assertSame(-1, $msg->change($b, $t, $m1, 'hacked'));
		$this->assertSame('not_yours', $msg->error);
		$this->assertSame(-1, $msg->erase($b, $t, $m1));
		$this->assertSame('not_yours', $msg->error);
		// A message of another conversation is not found from this one
		$other = (object) array('rowid' => (int) $t->rowid + 100000, 'type' => 'object');
		$this->assertSame(-1, $msg->change($a, $other, $m1, 'x'));
		$this->assertSame('not_found', $msg->error);

		$this->assertSame(1, $msg->change($a, $t, $m1, 'Hello Bob'));
		$one = $msg->listing((int) $t->rowid, 0, 0, $m1)['messages'][0];
		$this->assertSame('Hello Bob', $one['text']);
		$this->assertTrue($one['edited']);
		$this->assertSame(1, $msg->erase($a, $t, $m1));
		$one = $msg->listing((int) $t->rowid, 0, 0, $m1)['messages'][0];
		$this->assertTrue($one['deleted']);
		$this->assertNull($one['text']);
		$row = $this->db->getRow("SELECT body FROM ".$this->db->prefix()."talk_message WHERE rowid = ".$m1);
		$this->assertNull($row->body);
		// Removed: no more change
		$this->assertSame(-1, $msg->change($a, $t, $m1, 'back'));
	}

	/**
	 * @return void
	 */
	public function testPagesOfMessages()
	{
		$t = $this->thread();
		$msg = new DoliTalkMessage($this->db);
		dolibarr_set_const($this->db, 'TALK_SEND_PER_MINUTE', '1000', 'chaine', 0, '', 0);
		$GLOBALS['conf']->global->TALK_SEND_PER_MINUTE = '1000';
		$ids = array();
		for ($i = 0; $i < DoliTalkMessage::PAGE + 5; $i++) {
			$ids[] = $msg->post($this->users['a'], $t, 'm'.$i);
		}
		$last = $msg->listing((int) $t->rowid);
		$this->assertCount(DoliTalkMessage::PAGE, $last['messages']);
		$this->assertTrue($last['more']);
		$this->assertSame(end($ids), end($last['messages'])['id']);
		$older = $msg->listing((int) $t->rowid, $last['messages'][0]['id']);
		$this->assertCount(5, $older['messages']);
		$this->assertFalse($older['more']);
		$after = $msg->listing((int) $t->rowid, 0, $ids[52]);
		$this->assertSame(array($ids[53], $ids[54]), array_column($after['messages'], 'id'));
	}

	/**
	 * @return void
	 */
	public function testSendLimit()
	{
		$t = $this->thread();
		$msg = new DoliTalkMessage($this->db);
		dolibarr_set_const($this->db, 'TALK_SEND_PER_MINUTE', '3', 'chaine', 0, '', 0);
		$GLOBALS['conf']->global->TALK_SEND_PER_MINUTE = '3';
		for ($i = 0; $i < 3; $i++) {
			$this->assertGreaterThan(0, $msg->post($this->users['a'], $t, 'm'.$i));
		}
		$this->assertSame(-1, $msg->post($this->users['a'], $t, 'one too many'));
		$this->assertSame('rate', $msg->error);
		// The limit is per user
		$this->assertGreaterThan(0, $msg->post($this->users['b'], $t, 'mine'));
	}

	/**
	 * @return void
	 */
	public function testReadStateAndUnread()
	{
		$a = $this->users['a'];
		$b = $this->users['b'];
		$t = $this->thread();
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$m1 = $msg->post($a, $t, 'one');
		$m2 = $msg->post($a, $t, 'two');
		// The author has read what he wrote; B, who never opened the thread, has two unread
		$this->assertSame(0, $conv->unreadCount((int) $t->rowid, (int) $a->id));
		$this->assertSame(2, $conv->unreadCount((int) $t->rowid, (int) $b->id));
		$this->assertSame($m1, $conv->markRead((int) $t->rowid, (int) $b->id, $m1));
		$this->assertSame(1, $conv->unreadCount((int) $t->rowid, (int) $b->id));
		// Never goes back, never beyond the messages of this conversation
		$this->assertSame($m1, $conv->markRead((int) $t->rowid, (int) $b->id, 1));
		$this->assertSame($m2, $conv->markRead((int) $t->rowid, (int) $b->id, $m2 + 1000));
		$this->assertSame(0, $conv->unreadCount((int) $t->rowid, (int) $b->id));
		// A removed message is not unread
		$m3 = $msg->post($a, $t, 'three');
		$msg->erase($a, $t, $m3);
		$this->assertSame(0, $conv->unreadCount((int) $t->rowid, (int) $b->id));
	}

	/**
	 * @return void
	 */
	public function testEventsToTheMembersWithTheRightOnly()
	{
		global $conf;

		if (!function_exists('realtimePublish') && !dolitalkRealtimeActive(true)) {
			$this->markTestSkipped('Module Real time not installed on this instance');
		}
		dolibarr_set_const($this->db, 'REALTIME_MODE', 'fast', 'chaine', 0, '', 0);
		$conf->global->REALTIME_MODE = 'fast';
		$this->assertTrue(dolitalkRealtimeActive(true));
		$a = $this->users['a'];
		$b = $this->users['b'];
		$c = $this->users['c'];
		$t = $this->thread();
		$conv = new DoliTalkConversation($this->db);
		// B read the thread before; C has a member row but no right (left by a former right)
		$conv->ensureMember((int) $t->rowid, (int) $b->id);
		$conv->ensureMember((int) $t->rowid, (int) $c->id);
		$msg = new DoliTalkMessage($this->db);
		$m1 = $msg->post($a, $t, 'Secret text never in the journal');
		$rows = $this->db->getRows("SELECT topic, type, data FROM ".$this->db->prefix()."realtime_event WHERE module = 'talk' ORDER BY rowid LIMIT 100");
		$topics = array_map(function ($r) {
			return $r->topic;
		}, $rows);
		sort($topics);
		$expected = array('user/'.$a->id, 'user/'.$b->id);
		sort($expected);
		$this->assertSame($expected, $topics);
		$this->assertSame('msg', $rows[0]->type);
		$this->assertSame(array('c' => (int) $t->rowid, 'm' => $m1, 'u' => (int) $a->id), json_decode($rows[0]->data, true));
		foreach ($rows as $r) {
			$this->assertStringNotContainsString('Secret', (string) $r->data);
		}
		dolitalkRealtimeActive(true);
	}
}
