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
 * \file    test/phpunit/DoliTalkAuditTest.php
 * \ingroup dolitalk
 * \brief   Fixes of the security audit of 2026-12-01 (DTALK-001, 002, 003, 005)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
/**
 * Rights checked again where the audit found they were not
 */
class DoliTalkAuditTest extends DoliTalkTestCase
{
	/**
	 * @param string   $k      Key of the user
	 * @param string[] $rights Rights of DoliTalk
	 * @param string[] $groups Rights of the groups (create, manage)
	 * @return User
	 */
	protected function messagingUser($k, array $rights, array $groups = array())
	{
		$u = $this->makeUser($k, $rights);
		foreach ($groups as $g) {
			$row = $this->db->getRow("SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'dolitalk' AND perms = 'groups' AND subperms = '".$this->db->escape($g)."'");
			$u->addrights((int) $row->id);
		}
		$r = new User($this->db);
		$r->fetch($u->id);
		$r->getrights();

		return $r;
	}

	/**
	 * DTALK-001: the notifications of the thread of a card go to who may still read the object only
	 *
	 * @return void
	 */
	public function testPushOfAThreadOnlyToReaders()
	{
		$thread = $this->thread();
		$msg = new DoliTalkMessage($this->db);
		$msg->follow((int) $thread->rowid, array((int) $this->users['a']->id, (int) $this->users['b']->id));
		$push = new DoliTalkPush($this->db);
		$this->assertContains((int) $this->users['b']->id, $push->recipients($thread, $this->users['a'], array(), dol_now() + 600));
		// b no longer reads the third parties: still a follower, but not notified any more
		$this->users['b']->delrights(0, 'societe');
		$b = new User($this->db);
		$b->fetch($this->users['b']->id);
		$b->getrights();
		$this->assertFalse(DoliTalkAccess::canReadObject($b, 'societe', $this->socid));
		$this->assertNotContains((int) $this->users['b']->id, $push->recipients($thread, $this->users['a'], array(), dol_now() + 600));
	}

	/**
	 * DTALK-002: the thread of an object out of the common list is kept 7 days after the last opening of its card;
	 * a module that knows its object answers the hook dolitalkCanReadObject
	 *
	 * @return void
	 */
	public function testObjectOutOfTheCommonListNeedsAProof()
	{
		global $hookmanager;

		$a = $this->users['a'];
		$b = $this->users['b'];
		$conv = new DoliTalkConversation($this->db);
		$cid = $conv->threadFor($a, 'mymodule_thing', 77);
		$this->assertGreaterThan(0, $cid);
		$msg = new DoliTalkMessage($this->db);
		$msg->follow($cid, array((int) $a->id, (int) $b->id));
		$msg->post($a, $conv->findThread('mymodule_thing', 77), 'Thing');
		$inSummary = function () use ($conv, $b, $cid) {
			foreach ($conv->summary($b) as $c) {
				if ($c['id'] === $cid) {
					return true;
				}
			}
			return false;
		};
		DoliTalkAccess::resetHookAnswers();
		// Never opened its card: nothing
		$this->assertFalse(DoliTalkAccess::canReadObject($b, 'mymodule_thing', 77));
		$this->assertFalse($inSummary());
		// Opened with its key: 7 days
		$conv->proveAccess($cid, (int) $b->id);
		$this->assertTrue($inSummary());
		$this->assertContains((int) $b->id, $msg->mentionable($conv->findThread('mymodule_thing', 77), array((int) $b->id)));
		$this->db->query("UPDATE ".$this->db->prefix()."talk_member SET date_proof = '".$this->db->idate(dol_now() - 8 * 86400)."' WHERE fk_conversation = ".$cid." AND fk_user = ".((int) $b->id));
		$this->assertFalse($inSummary());
		$this->assertNotContains((int) $b->id, $msg->mentionable($conv->findThread('mymodule_thing', 77), array((int) $b->id)));
		// The proof is written again at most once an hour
		$conv->proveAccess($cid, (int) $b->id);
		$this->assertEqualsWithDelta(dol_now(), $conv->proofs($cid, array((int) $b->id))[(int) $b->id], 5);
		$this->assertTrue($inSummary());
		// The module of the object says no: the proof is not enough
		$hooks = new class {
			/** @var array<string,mixed> */
			public $results = array();
			/** @var string */
			public $resprints = '';
			/**
			 * @param array<string,mixed> $parameters Hook metadatas
			 * @return int
			 */
			public function dolitalkCanReadObject($parameters)
			{
				$this->results = array('readable' => $parameters['element'] === 'mymodule_thing' && (int) $parameters['user']->id !== $GLOBALS['dolitalkTestDenied']);
				return 0;
			}
		};
		$GLOBALS['dolitalkTestDenied'] = (int) $b->id;
		// Dolibarr 18 runs $hooks, later versions $hooksSorted
		$sorted = property_exists($hookmanager, 'hooksSorted');
		$saved = array($hookmanager->hooks, $sorted ? $hookmanager->hooksSorted : null);
		$hookmanager->hooks['dolitalk']['mymodule'] = $hooks;
		if ($sorted) {
			$hookmanager->hooksSorted['dolitalk']['50:mymodule'] = $hooks;
		}
		DoliTalkAccess::resetHookAnswers();
		$this->assertFalse(DoliTalkAccess::canReadObject($b, 'mymodule_thing', 77, dol_now()));
		$this->assertFalse($inSummary());
		$this->assertSame('object', DoliTalkAccess::threadDenied($b, 'mymodule_thing', 77, DoliTalkAccess::threadKey($b, 'mymodule_thing', 77, dol_now())));
		// ... and yes without any proof
		$this->assertTrue(DoliTalkAccess::canReadObject($a, 'mymodule_thing', 77));
		// A trusted device never runs the code of another module: the proof only
		DoliTalkAccess::$deviceDoor = true;
		DoliTalkAccess::resetHookAnswers();
		$this->assertTrue(DoliTalkAccess::canReadObject($b, 'mymodule_thing', 77, dol_now()));
		DoliTalkAccess::$deviceDoor = false;
		$hookmanager->hooks = $saved[0];
		if ($sorted) {
			$hookmanager->hooksSorted = $saved[1];
		}
		DoliTalkAccess::resetHookAnswers();
	}

	/**
	 * DTALK-003: a group left shows its last message before the departure, never the ones after
	 *
	 * @return void
	 */
	public function testLeftGroupShowsNothingWrittenAfter()
	{
		$ma = $this->messagingUser('ma', array('messaging'), array('create'));
		$mb = $this->messagingUser('mb', array('messaging'));
		$groups = new DoliTalkGroup($this->db);
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$cid = $groups->create($ma, 'Audit', array((int) $mb->id));
		$this->assertGreaterThan(0, $cid);
		$g = $conv->forUser($ma, $cid);
		$p = $this->db->prefix();
		$first = $msg->post($ma, $g, 'Before the departure');
		$this->db->query("UPDATE ".$p."talk_message SET datec = '".$this->db->idate(dol_now() - 60)."' WHERE rowid = ".$first);
		$this->assertSame(1, $groups->leave($mb, $cid));
		$after = $msg->post($ma, $g, 'Secret written after the departure');
		$this->db->query("UPDATE ".$p."talk_message SET datec = '".$this->db->idate(dol_now() + 60)."' WHERE rowid = ".$after);
		$found = null;
		foreach ($conv->summary($mb) as $c) {
			if ($c['id'] === $cid) {
				$found = $c;
			}
		}
		$this->assertNotNull($found);
		$this->assertTrue($found['left']);
		$this->assertSame('Before the departure', $found['last']['text']);
		$this->assertSame($first, $found['last']['id']);
		$this->assertSame(0, $found['unread']);
	}

	/**
	 * DTALK-005: « Manage all the groups » never adds himself to a group (an administrator of the group does it)
	 *
	 * @return void
	 */
	public function testManagerDoesNotAddHimself()
	{
		$ma = $this->messagingUser('ma', array('messaging'), array('create'));
		$mb = $this->messagingUser('mb', array('messaging'));
		$mc = $this->messagingUser('mc', array('messaging'));
		$mm = $this->messagingUser('mm', array('messaging'), array('manage'));
		$groups = new DoliTalkGroup($this->db);
		$conv = new DoliTalkConversation($this->db);
		$cid = $groups->create($ma, 'Private', array((int) $mb->id));
		$this->assertSame(0, $groups->addMembers($mm, $cid, array((int) $mm->id)));
		$this->assertNull($conv->forUser($mm, $cid));
		// He still manages it: adds someone else
		$this->assertSame(1, $groups->addMembers($mm, $cid, array((int) $mm->id, (int) $mc->id)));
		$this->assertNotNull($conv->forUser($mc, $cid));
		$this->assertNull($conv->forUser($mm, $cid));
		// Added by an administrator of the group: a member as any other
		$this->assertSame(1, $groups->addMembers($ma, $cid, array((int) $mm->id)));
		$this->assertNotNull($conv->forUser($mm, $cid));
	}
}
