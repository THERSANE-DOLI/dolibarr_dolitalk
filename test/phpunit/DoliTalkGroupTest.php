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
 * \file    test/phpunit/DoliTalkGroupTest.php
 * \ingroup dolitalk
 * \brief   Lot T3: groups, their members and roles, groups following a group of users
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the groups
 */
class DoliTalkGroupTest extends DoliTalkTestCase
{
	/**
	 * @var User[] ga: messaging + create groups; gb, gd, ge: messaging; gc: no right; gx: external with the right;
	 *             gm: messaging + manage all the groups; gn: create groups without the messaging
	 */
	protected $g = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		foreach (array('ga', 'gb', 'gd', 'ge', 'gm') as $k) {
			$this->g[$k] = $this->makeUser($k, array('messaging'));
		}
		$this->g['gc'] = $this->makeUser('gc', array());
		$this->g['gx'] = $this->makeUser('gx', array('messaging'), $this->socid);
		$this->g['gn'] = $this->makeUser('gn', array());
		$this->grant('ga', 'create');
		$this->grant('gn', 'create');
		$this->grant('gm', 'manage');
	}

	/**
	 * Give a right of the groups (create, manage) to a user of the tests
	 *
	 * @param string $k        User
	 * @param string $subperms create or manage
	 * @return void
	 */
	protected function grant($k, $subperms)
	{
		$row = $this->db->getRow("SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'dolitalk' AND perms = 'groups' AND subperms = '".$this->db->escape($subperms)."'");
		$this->assertIsObject($row);
		$this->g[$k]->addrights((int) $row->id);
		$this->g[$k] = $this->reload($this->g[$k]);
	}

	/**
	 * @param User $u User
	 * @return User   Read again with his rights
	 */
	protected function reload(User $u)
	{
		$n = new User($this->db);
		$n->fetch($u->id);
		$n->getrights();

		return $n;
	}

	/**
	 * @param int $cid Group
	 * @return array<int,object> Member rows by user
	 */
	protected function members($cid)
	{
		return (new DoliTalkGroup($this->db))->memberRows($cid);
	}

	/**
	 * @param int $cid Group
	 * @return int[] Active members, sorted
	 */
	protected function active($cid)
	{
		$out = array();
		foreach ($this->members($cid) as $uid => $r) {
			if ($r->date_left === null) {
				$out[] = $uid;
			}
		}
		sort($out);

		return $out;
	}

	/**
	 * @param string[] $keys Users of the tests
	 * @return int[]          Their ids, sorted
	 */
	protected function ids(array $keys)
	{
		$out = array();
		foreach ($keys as $k) {
			$out[] = (int) $this->g[$k]->id;
		}
		sort($out);

		return $out;
	}

	/**
	 * @param string $name Suffix
	 * @return UserGroup   A group of users of the tests
	 */
	protected function userGroup($name)
	{
		global $user;

		$ug = new UserGroup($this->db);
		$ug->name = 'dttest'.$name.getmypid();
		$ug->nom = $ug->name;
		$ug->entity = 1;
		$this->assertGreaterThan(0, $ug->create($user));

		return $ug;
	}

	/**
	 * @return void
	 */
	public function testCreateByPickingColleagues()
	{
		$groups = new DoliTalkGroup($this->db);
		$ga = $this->g['ga'];
		// Without the right to create groups, or without the messaging
		$this->assertSame(-1, $groups->create($this->g['gb'], 'Team', array((int) $this->g['gd']->id)));
		$this->assertSame('forbidden', $groups->error);
		$this->assertSame(-1, $groups->create($this->g['gn'], 'Team', array((int) $this->g['gd']->id)));
		$this->assertSame('forbidden', $groups->error);
		// A name is needed, and someone who may use the messaging
		$this->assertSame(-1, $groups->create($ga, "  \n ", array((int) $this->g['gb']->id)));
		$this->assertSame('label', $groups->error);
		$this->assertSame(-1, $groups->create($ga, 'Team', array((int) $this->g['gc']->id, (int) $this->g['gx']->id, (int) $ga->id)));
		$this->assertSame('no_member', $groups->error);

		// Only the colleagues who may use the messaging become members; the creator is the administrator
		$cid = $groups->create($ga, "  Work\tshop  ", array((int) $this->g['gb']->id, (int) $this->g['gc']->id, (int) $this->g['gx']->id, (int) $this->g['gd']->id));
		$this->assertGreaterThan(0, $cid);
		$this->assertSame($this->ids(array('ga', 'gb', 'gd')), $this->active($cid));
		$rows = $this->members($cid);
		$this->assertSame('admin', $rows[(int) $ga->id]->role);
		$this->assertSame('member', $rows[(int) $this->g['gb']->id]->role);
		$this->assertSame('Work shop', $groups->fetchGroup($cid)->label);

		// Listed for its members from its creation, without a message yet
		$conv = new DoliTalkConversation($this->db);
		$list = $conv->summary($this->g['gb']);
		$this->assertCount(1, $list);
		$this->assertSame($cid, $list[0]['id']);
		$this->assertSame('group', $list[0]['type']);
		$this->assertSame(0, $list[0]['last']['id']);
		$this->assertFalse($list[0]['left']);
		$this->assertNotNull($conv->forUser($this->g['gb'], $cid));
		// Not for the others
		$this->assertSame(array(), $conv->summary($this->g['ge']));
		$this->assertNull($conv->forUser($this->g['ge'], $cid));
		// A message reaches every member
		$msg = new DoliTalkMessage($this->db);
		$this->assertGreaterThan(0, $msg->post($this->g['gb'], $conv->forUser($this->g['gb'], $cid), 'Hello all'));
		$this->assertSame(1, $conv->unreadCount($cid, (int) $this->g['gd']->id));
		$this->assertSame(1, $conv->summary($ga)[0]['unread']);
	}

	/**
	 * @return void
	 */
	public function testAdministratorsAndManagers()
	{
		$groups = new DoliTalkGroup($this->db);
		$ga = $this->g['ga'];
		$gb = $this->g['gb'];
		$cid = $groups->create($ga, 'Team', array((int) $gb->id, (int) $this->g['gd']->id));
		$this->assertGreaterThan(0, $cid);

		// A simple member changes nothing
		$this->assertSame(-1, $groups->rename($gb, $cid, 'Mine'));
		$this->assertSame('forbidden', $groups->error);
		$this->assertSame(-1, $groups->addMembers($gb, $cid, array((int) $this->g['ge']->id)));
		$this->assertSame(-1, $groups->removeMember($gb, $cid, (int) $this->g['gd']->id));
		$this->assertSame(-1, $groups->archive($gb, $cid, true));
		$this->assertSame(-1, $groups->setRole($gb, $cid, (int) $gb->id, 'admin'));

		// The administrator does
		$this->assertSame(1, $groups->rename($ga, $cid, 'Team 2'));
		$this->assertSame('Team 2', $groups->fetchGroup($cid)->label);
		$this->assertSame(1, $groups->addMembers($ga, $cid, array((int) $this->g['ge']->id, (int) $this->g['gc']->id, (int) $gb->id)));
		$this->assertSame($this->ids(array('ga', 'gb', 'gd', 'ge')), $this->active($cid));
		// The last administrator stays one
		$this->assertSame(-1, $groups->setRole($ga, $cid, (int) $ga->id, 'member'));
		$this->assertSame('last_admin', $groups->error);
		$this->assertSame(1, $groups->setRole($ga, $cid, (int) $gb->id, 'admin'));
		$this->assertSame(1, $groups->rename($gb, $cid, 'Team 3'));
		$this->assertSame(1, $groups->setRole($gb, $cid, (int) $ga->id, 'member'));
		$this->assertSame(-1, $groups->rename($ga, $cid, 'Team 4'));
		// Removing himself: he leaves instead
		$this->assertSame(-1, $groups->removeMember($gb, $cid, (int) $gb->id));
		$this->assertSame('self', $groups->error);

		// A manager of all the groups changes it without being a member, and never reads its messages
		$gm = $this->g['gm'];
		$info = $groups->info($gm, $cid);
		$this->assertIsArray($info);
		$this->assertFalse($info['me']['member']);
		$this->assertTrue($info['me']['manage']);
		$this->assertCount(4, $info['members']);
		$this->assertSame(1, $groups->rename($gm, $cid, 'Renamed by manager'));
		$this->assertNull((new DoliTalkConversation($this->db))->forUser($gm, $cid));
		$all = $groups->allGroups($gm);
		$this->assertIsArray($all);
		$found = array_values(array_filter($all, function ($g) use ($cid) {
			return $g['id'] === $cid;
		}));
		$this->assertCount(1, $found);
		$this->assertSame(4, $found[0]['members']);
		$this->assertFalse($found[0]['mine']);
		// Without that right: neither the list of all the groups nor the screen of a group he is not in
		$this->assertNull($groups->allGroups($ga));
		$this->assertNull($groups->info($this->g['ge'], $this->createOther()));
	}

	/**
	 * @return int A group of gd alone with gb, where ge is not
	 */
	protected function createOther()
	{
		$groups = new DoliTalkGroup($this->db);
		$this->grant('gd', 'create');
		$cid = $groups->create($this->g['gd'], 'Other', array((int) $this->g['gb']->id));
		$this->assertGreaterThan(0, $cid);

		return $cid;
	}

	/**
	 * @return void
	 */
	public function testLeaveJoinRemoveArchive()
	{
		$groups = new DoliTalkGroup($this->db);
		$conv = new DoliTalkConversation($this->db);
		$ga = $this->g['ga'];
		$gb = $this->g['gb'];
		$gd = $this->g['gd'];
		$cid = $groups->create($ga, 'Team', array((int) $gb->id, (int) $gd->id));

		// Leaving: listed as left (to join again), nothing more to read nor to receive
		$this->assertSame(1, $groups->leave($gb, $cid));
		$this->assertSame(-1, $groups->leave($gb, $cid));
		$this->assertNull($conv->forUser($gb, $cid));
		$this->assertNotContains((int) $gb->id, $conv->receivers($cid, 'group'));
		$list = $conv->summary($gb);
		$this->assertCount(1, $list);
		$this->assertTrue($list[0]['left']);
		$this->assertSame(0, $list[0]['unread']);
		$this->assertNull($groups->info($gb, $cid));
		// Joining again
		$this->assertSame(1, $groups->rejoin($gb, $cid));
		$this->assertNotNull($conv->forUser($gb, $cid));
		$this->assertSame(-1, $groups->rejoin($gb, $cid));

		// Removed by an administrator: no way back by himself, and gone from his list
		$this->assertSame(1, $groups->removeMember($ga, $cid, (int) $gd->id));
		$this->assertSame('removed', $this->members($cid)[(int) $gd->id]->left_reason);
		$this->assertSame(-1, $groups->rejoin($gd, $cid));
		$this->assertSame(array(), $conv->summary($gd));
		// An administrator brings him back
		$this->assertSame(1, $groups->addMembers($ga, $cid, array((int) $gd->id)));
		$this->assertNotNull($conv->forUser($gd, $cid));

		// The last administrator leaves: the oldest member left becomes one
		$this->assertSame(1, $groups->leave($ga, $cid));
		$rows = $this->members($cid);
		$admins = array();
		foreach ($rows as $uid => $r) {
			if ($r->date_left === null && $r->role === 'admin') {
				$admins[] = $uid;
			}
		}
		$this->assertCount(1, $admins);

		// Archived: still readable, listed as archived, nobody joins it any more
		$admin = new User($this->db);
		$admin->fetch($admins[0]);
		$admin->getrights();
		$this->assertSame(1, $groups->archive($admin, $cid, true));
		$this->assertNotNull($conv->forUser($admin, $cid));
		$this->assertTrue($conv->summary($admin)[0]['archived']);
		$this->assertSame(-1, $groups->rejoin($ga, $cid));
		$this->assertSame('archived', $groups->error);
		// Brought back by its administrator
		$this->assertSame(1, $groups->archive($admin, $cid, false));
		$this->assertFalse($conv->summary($admin)[0]['archived']);
	}

	/**
	 * @return void
	 */
	public function testGroupFollowingAGroupOfUsers()
	{
		global $user;

		$groups = new DoliTalkGroup($this->db);
		$ga = $this->g['ga'];
		$gb = $this->g['gb'];
		$gd = $this->g['gd'];
		$ge = $this->g['ge'];
		$gc = $this->g['gc'];
		$ug = $this->userGroup('team');
		foreach (array($gb, $gd, $gc) as $u) {
			$this->assertGreaterThan(0, $u->SetInGroup($ug->id, 1, 1));
		}
		// Listed with the number of its users who may use the messaging
		$found = array_values(array_filter($groups->userGroups(), function ($g) use ($ug) {
			return $g['id'] === (int) $ug->id;
		}));
		$this->assertSame(2, $found[0]['count']);

		$cid = $groups->create($ga, 'Team', array(), (int) $ug->id);
		$this->assertGreaterThan(0, $cid);
		$this->assertSame((int) $ug->id, (int) $groups->fetchGroup($cid)->fk_usergroup);
		// gc has no right: not a member; ga is the administrator without being in the group of users
		$this->assertSame($this->ids(array('ga', 'gb', 'gd')), $this->active($cid));
		$this->assertSame('usergroup', $this->members($cid)[(int) $gb->id]->source);
		$this->assertSame('manual', $this->members($cid)[(int) $ga->id]->source);

		$trigger = new InterfaceDoliTalkTriggers($this->db);
		$langs = $GLOBALS['langs'];
		$conf = $GLOBALS['conf'];
		// Put in the group of users: joins (trigger USER_MODIFY, context newgroupid)
		$this->assertGreaterThan(0, $ge->SetInGroup($ug->id, 1, 1));
		$ge->context = array('newgroupid' => (int) $ug->id);
		$trigger->runTrigger('USER_MODIFY', $ge, $user, $langs, $conf);
		$this->assertSame($this->ids(array('ga', 'gb', 'gd', 'ge')), $this->active($cid));

		// Taken out: leaves; put in again: back
		$this->assertGreaterThan(0, $gb->RemoveFromGroup($ug->id, 1, 1));
		$gb->context = array('oldgroupid' => (int) $ug->id);
		$trigger->runTrigger('USER_MODIFY', $gb, $user, $langs, $conf);
		$this->assertSame('usergroup', $this->members($cid)[(int) $gb->id]->left_reason);
		$this->assertSame($this->ids(array('ga', 'gd', 'ge')), $this->active($cid));
		$this->assertGreaterThan(0, $gb->SetInGroup($ug->id, 1, 1));
		$gb->context = array('newgroupid' => (int) $ug->id);
		$trigger->runTrigger('USER_MODIFY', $gb, $user, $langs, $conf);
		$this->assertContains((int) $gb->id, $this->active($cid));

		// Left by himself: the link never brings him back, even taken out and put in again
		$this->assertSame(1, $groups->leave($gd, $cid));
		$gd->RemoveFromGroup($ug->id, 1, 1);
		$gd->SetInGroup($ug->id, 1, 1);
		$this->assertSame(0, $groups->onUserGroupChange($user, (int) $gd->id, (int) $ug->id, true));
		$this->assertNotContains((int) $gd->id, $this->active($cid));
		// Removed by an administrator: same
		$this->assertSame(1, $groups->removeMember($ga, $cid, (int) $ge->id));
		$this->assertSame(0, $groups->syncAll());
		$this->assertNotContains((int) $ge->id, $this->active($cid));

		// The planned pass: a right given later
		$gc->addrights(0, 'dolitalk', 'messaging');
		$this->assertSame(0, $groups->syncAll());
		$this->assertContains((int) $gc->id, $this->active($cid));
		$this->assertStringContainsString('linked group', $groups->output);

		// The group of users removed: the link is cut, the members stay
		$before = $this->active($cid);
		$this->assertGreaterThan(0, $ug->delete($user));
		$trigger->runTrigger('USERGROUP_DELETE', $ug, $user, $langs, $conf);
		$this->assertNull($groups->fetchGroup($cid)->fk_usergroup);
		$this->assertSame($before, $this->active($cid));

		// A group of users of another entity or unknown cannot be followed
		$this->assertSame(-1, $groups->create($ga, 'Ghost', array(), 99999999));
		$this->assertSame('usergroup', $groups->error);
	}

	/**
	 * @return void
	 */
	public function testReactivationAddsTheNewColumn()
	{
		// The column of 0.4.0 exists after the activation (made by init() on Dolibarr 18, where update files do not run)
		$res = $this->db->DDLDescTable($this->db->prefix().'talk_member', 'left_reason');
		$this->assertNotFalse($res);
		$this->assertSame(1, $this->db->num_rows($res));
	}
}
