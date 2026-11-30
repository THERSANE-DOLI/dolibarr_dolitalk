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
 * \file    test/phpunit/DoliTalkPresenceTest.php
 * \ingroup dolitalk
 * \brief   Lot T2b: status chosen, presence from the activity, leave, presence turned off, place of the panel
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the status and the presence
 */
class DoliTalkPresenceTest extends DoliTalkTestCase
{
	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		parent::tearDown();
		dolibarr_del_const($this->db, 'TALK_PRESENCE', 0);
		unset($conf->global->TALK_PRESENCE);
	}

	/**
	 * @return void
	 */
	public function testPresenceFromTheActivity()
	{
		$p = new DoliTalkPresence($this->db);
		$a = $this->users['a'];
		$id = (int) $a->id;
		$now = dol_now();
		// Never seen
		$this->assertSame('offline', $p->states(array($id), false, $now)[$id]['s']);
		$this->assertTrue($p->touch($a, true, $now));
		$this->assertSame('online', $p->states(array($id), false, $now + 60)[$id]['s']);
		// Tab still open (beats), nothing done for more than 10 minutes: away
		$this->assertTrue($p->touch($a, false, $now + 700));
		$this->assertSame('away', $p->states(array($id), false, $now + 710)[$id]['s']);
		// No tab for more than 3 minutes: offline, seen to the minute
		$st = $p->states(array($id), false, $now + 700 + 200)[$id];
		$this->assertSame('offline', $st['s']);
		$this->assertSame(0, $st['seen'] % 60);
		$this->assertGreaterThan(0, $st['seen']);
	}

	/**
	 * @return void
	 */
	public function testChosenStatusAndMessage()
	{
		$p = new DoliTalkPresence($this->db);
		$a = $this->users['a'];
		$id = (int) $a->id;
		$now = dol_now();
		$p->touch($a, true, $now);
		$this->assertFalse($p->choose($a, 'sleeping', null, '', null));
		$this->assertFalse($p->choose($a, 'busy', null, str_repeat('x', 81), null));
		$this->assertTrue($p->choose($a, 'busy', $now + 3600, "In a meeting\n", null));
		$st = $p->states(array($id), false, $now + 10)[$id];
		$this->assertSame('busy', $st['s']);
		$this->assertSame('In a meeting', $st['m']);
		$this->assertSame($now + 3600, $st['until']);
		// The chosen status ends by itself (his tab still beating)
		$p->touch($a, true, $now + 3590);
		$this->assertSame('online', $p->states(array($id), false, $now + 3601)[$id]['s']);
		// Invisible: offline for the others, without last seen nor message; himself sees it
		$this->assertTrue($p->choose($a, 'invisible', null, 'Hidden', null));
		$other = $p->states(array($id), false, $now + 10)[$id];
		$this->assertSame(array('s' => 'offline', 'm' => '', 'until' => 0, 'seen' => 0), $other);
		$this->assertSame('invisible', $p->states(array($id), true, $now + 10)[$id]['s']);
		// Back to automatic
		$this->assertTrue($p->choose($a, '', $now + 999, '', null));
		$this->assertSame('online', $p->states(array($id), false, $now + 3600)[$id]['s']);
	}

	/**
	 * @return void
	 */
	public function testOnLeaveFromTheModuleLeave()
	{
		global $conf;

		if (!isModEnabled('holiday')) {
			$this->markTestSkipped('Module Leave not enabled on this instance');
		}
		$p = new DoliTalkPresence($this->db);
		$a = $this->users['a'];
		$id = (int) $a->id;
		$now = dol_now();
		$p->touch($a, true, $now);
		$pre = $this->db->prefix();
		$day = function ($ts) {
			return "'".date('Y-m-d', $ts)."'";
		};
		// A request not approved yet: nothing
		$this->db->query("INSERT INTO ".$pre."holiday (ref, entity, fk_user, date_create, description, date_debut, date_fin, statut, fk_validator, fk_type) VALUES ('dttest-1', ".((int) $conf->entity).", ".$id.", '".$this->db->idate($now)."', 'dttest', ".$day($now - 86400).", ".$day($now + 2 * 86400).", 2, 1, 1)");
		$this->assertSame('online', $p->states(array($id), false, $now)[$id]['s']);
		// Approved: on leave until its last day
		$this->db->query("UPDATE ".$pre."holiday SET statut = 3 WHERE ref = 'dttest-1'");
		$st = $p->states(array($id), false, $now)[$id];
		$this->assertSame('holiday', $st['s']);
		$this->assertSame(date('Y-m-d', $now + 2 * 86400), date('Y-m-d', $st['until']));
		// Busy chosen wins over the leave
		$p->choose($a, 'busy', null, '', null);
		$this->assertSame('busy', $p->states(array($id), false, $now)[$id]['s']);
	}

	/**
	 * @return void
	 */
	public function testPresenceTurnedOffByTheAdministrator()
	{
		global $conf;

		$p = new DoliTalkPresence($this->db);
		$a = $this->users['a'];
		$p->touch($a, true);
		dolibarr_set_const($this->db, 'TALK_PRESENCE', '0', 'chaine', 0, '', 0);
		$conf->global->TALK_PRESENCE = '0';
		$this->assertFalse(DoliTalkPresence::shown());
		// Nobody sees the others, each one keeps his own
		$this->assertSame(array(), $p->states(array((int) $a->id)));
		$this->assertSame('online', $p->states(array((int) $a->id), true)[(int) $a->id]['s']);
	}

	/**
	 * @return void
	 */
	public function testPlaceOfThePanelChecked()
	{
		$this->assertNull(DoliTalkPrefs::check('panel', '{"v":"left","h":"left","x":1,"y":1}'));
		$this->assertSame('{"v":"top","h":"right","x":0,"y":5000}', DoliTalkPrefs::check('panel', '{"v":"top","h":"right","x":-4,"y":90000,"fold":1}'));
		// Size alone (beside the bubble), clamped
		$this->assertSame('{"width":320,"height":3000}', DoliTalkPrefs::check('panel', '{"width":10,"height":99999}'));
		$this->assertSame('{"v":"top","h":"left","x":5,"y":6,"width":700}', DoliTalkPrefs::check('panel', '{"v":"top","h":"left","x":5,"y":6,"width":700}'));
		$this->assertSame('', DoliTalkPrefs::check('panel', '{"other":1}'));
		$u = $this->users['a'];
		DoliTalkPrefs::save($this->db, $u, 'panel', DoliTalkPrefs::check('panel', '{"v":"bottom","h":"left","x":300,"y":80}'));
		$u = new User($this->db);
		$u->fetch((int) $this->users['a']->id, '', '', 1);
		$this->assertSame(array('v' => 'bottom', 'h' => 'left', 'x' => 300, 'y' => 80), DoliTalkPrefs::read($u)['panel']);
	}
}
