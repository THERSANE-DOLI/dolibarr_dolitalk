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
 * \file    test/phpunit/DoliTalkDirectTest.php
 * \ingroup dolitalk
 * \brief   Lot T2: direct conversations, directory of the colleagues, summary, mute, preferences, events
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the direct conversations and of the bubble
 */
class DoliTalkDirectTest extends DoliTalkTestCase
{
	/** @var User[] ma, mb, md: messaging; mc: no right; mx: external with the right; moff: disabled with the right */
	protected $m = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		foreach (array('ma' => array('messaging'), 'mb' => array('messaging'), 'md' => array('messaging'), 'mc' => array()) as $k => $rights) {
			$this->m[$k] = $this->makeUser($k, $rights);
		}
		$this->m['mx'] = $this->makeUser('mx', array('messaging'), $this->socid);
		$this->m['moff'] = $this->makeUser('moff', array('messaging'));
		$this->m['moff']->setstatus(0);
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		parent::tearDown();
		dolibarr_del_const($this->db, 'TALK_BUBBLE_MOVE', 0);
		unset($conf->global->TALK_BUBBLE_MOVE);
		dolibarr_del_const($this->db, 'TALK_BUBBLE_X', 0);
		unset($conf->global->TALK_BUBBLE_X);
	}

	/**
	 * @return void
	 */
	public function testOneDirectConversationPerPair()
	{
		$conv = new DoliTalkConversation($this->db);
		$a = $this->m['ma'];
		$b = $this->m['mb'];
		$this->assertNull($conv->findDirect((int) $a->id, (int) $b->id));
		$id = $conv->directFor($a, (int) $b->id);
		$this->assertGreaterThan(0, $id);
		// The same one, whoever writes first, and made only once
		$this->assertSame($id, $conv->directFor($b, (int) $a->id));
		$this->assertSame($id, $conv->directFor($a, (int) $b->id));
		$row = $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."talk_conversation WHERE type = 'direct' AND elementtype = '".DoliTalkConversation::pairKey((int) $a->id, (int) $b->id)."'");
		$this->assertSame(1, (int) $row->n);
		// Both are members from the first message
		$this->assertNotNull($conv->member($id, (int) $a->id));
		$this->assertNotNull($conv->member($id, (int) $b->id));
		$this->assertSame((int) $b->id, DoliTalkConversation::otherOf($conv->forUser($a, $id), (int) $a->id));
		$this->assertNull($conv->findDirect((int) $a->id, (int) $a->id));
	}

	/**
	 * @return void
	 */
	public function testOnlyMembersReadADirectConversation()
	{
		$conv = new DoliTalkConversation($this->db);
		$id = $conv->directFor($this->m['ma'], (int) $this->m['mb']->id);
		$this->assertNotNull($conv->forUser($this->m['ma'], $id));
		$this->assertNotNull($conv->forUser($this->m['mb'], $id));
		// A colleague with the right but not a member, a user without the right, an external user
		$this->assertNull($conv->forUser($this->m['md'], $id));
		$this->assertNull($conv->forUser($this->m['mc'], $id));
		$this->assertNull($conv->forUser($this->m['mx'], $id));
		// The thread of a card is never reached by its number
		$t = $this->thread();
		$conv->ensureMember((int) $t->rowid, (int) $this->m['ma']->id);
		$this->assertNull($conv->forUser($this->m['ma'], (int) $t->rowid));
		// Right removed: refused at once
		$this->m['ma']->delrights(0, 'dolitalk', 'messaging');
		$u = new User($this->db);
		$u->fetch((int) $this->m['ma']->id);
		$u->getrights();
		$this->assertNull($conv->forUser($u, $id));
	}

	/**
	 * @return void
	 */
	public function testDirectoryOfTheColleagues()
	{
		$ids = function ($rows) {
			return array_map(function ($r) {
				return (int) $r->rowid;
			}, $rows);
		};
		$found = $ids(DoliTalkAccess::directory($this->db, $this->m['ma'], 'dttest', 200));
		$this->assertContains((int) $this->m['mb']->id, $found);
		$this->assertContains((int) $this->m['md']->id, $found);
		// Never himself, nor a user without the right, an external or a disabled one
		foreach (array('ma', 'mc', 'mx', 'moff') as $k) {
			$this->assertNotContains((int) $this->m[$k]->id, $found, $k);
		}
		// Words searched in the names
		$found = $ids(DoliTalkAccess::directory($this->db, $this->m['ma'], 'Test mb', 200));
		$this->assertSame(array((int) $this->m['mb']->id), $found);
		// Names and photos made by Dolibarr
		$people = DoliTalkMessage::people($this->db, array((int) $this->m['mb']->id));
		$this->assertSame('Test mb', $people[(int) $this->m['mb']->id]['name']);
		// No photo: his initials, always the same colour for him, escaped
		$this->assertStringContainsString('dolitalk-initials', $people[(int) $this->m['mb']->id]['photo']);
		$this->assertStringContainsString('>TE</span>', $people[(int) $this->m['mb']->id]['photo']);
		$this->assertSame($people[(int) $this->m['mb']->id]['photo'], DoliTalkMessage::people($this->db, array((int) $this->m['mb']->id))[(int) $this->m['mb']->id]['photo']);
	}

	/**
	 * @return void
	 */
	public function testSummaryUnreadMuteAndGone()
	{
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$a = $this->m['ma'];
		$b = $this->m['mb'];
		$this->assertSame(array(), $conv->summary($a));
		$id = $conv->directFor($b, (int) $a->id);
		$row = $conv->forUser($b, $id);
		$msg->post($b, $row, 'Hello');
		$m2 = $msg->post($b, $row, "Are you\nthere?");
		$list = $conv->summary($a);
		$this->assertCount(1, $list);
		$this->assertSame($id, $list[0]['id']);
		$this->assertSame('direct', $list[0]['type']);
		$this->assertSame((int) $b->id, $list[0]['with']);
		$this->assertSame(2, $list[0]['unread']);
		$this->assertSame('Are you there?', $list[0]['last']['text']);
		$this->assertSame($m2, $list[0]['last']['id']);
		$this->assertFalse($list[0]['muted']);
		$this->assertFalse($list[0]['gone']);
		// The author has read what he wrote
		$this->assertSame(0, $conv->summary($b)[0]['unread']);
		$conv->markRead($id, (int) $a->id, $m2);
		$this->assertSame(0, $conv->summary($a)[0]['unread']);
		$this->assertTrue($conv->setMuted($id, (int) $a->id, true));
		$this->assertTrue($conv->summary($a)[0]['muted']);
		$this->assertFalse($conv->summary($b)[0]['muted']);
		// B lost his right: the conversation stays, read only
		$b->delrights(0, 'dolitalk', 'messaging');
		$this->assertTrue($conv->summary($a)[0]['gone']);
		// A user who is not a member sees nothing of it
		$this->assertSame(array(), $conv->summary($this->m['md']));
	}

	/**
	 * @return void
	 */
	public function testPreferencesChecked()
	{
		global $conf;

		$this->assertNull(DoliTalkPrefs::check('other', '{}'));
		$this->assertNull(DoliTalkPrefs::check('bubble', 'not json'));
		$this->assertNull(DoliTalkPrefs::check('bubble', '{"v":"middle","h":"left","x":1,"y":1}'));
		$this->assertSame('', DoliTalkPrefs::check('bubble', ''));
		$this->assertSame('{"v":"top","h":"right","x":5000,"y":0,"fold":1}', DoliTalkPrefs::check('bubble', '{"v":"top","h":"right","x":99999,"y":-5,"fold":"yes","extra":"<b>"}'));
		$this->assertSame('{"on":1,"notify":0,"direct":100,"group":50,"mention":80,"call":80}', DoliTalkPrefs::check('sounds', '{"on":true,"direct":250}'));
		$u = $this->m['ma'];
		$this->assertGreaterThan(0, DoliTalkPrefs::save($this->db, $u, 'bubble', DoliTalkPrefs::check('bubble', '{"v":"top","h":"right","x":30,"y":40}')));
		// Personal parameters loaded as for the logged-in user
		$u = new User($this->db);
		$u->fetch((int) $this->m['ma']->id, '', '', 1);
		$this->assertSame(array('v' => 'top', 'h' => 'right', 'x' => 30, 'y' => 40, 'fold' => 0), DoliTalkPrefs::read($u)['bubble']);
		$this->assertSame(array('on' => 1, 'notify' => 0, 'direct' => 70, 'group' => 50, 'mention' => 80, 'call' => 80), DoliTalkPrefs::read($u)['sounds']);
		// Moving forbidden by the administrator: his place, folding kept
		dolibarr_set_const($this->db, 'TALK_BUBBLE_MOVE', '0', 'chaine', 0, '', 0);
		$conf->global->TALK_BUBBLE_MOVE = '0';
		dolibarr_set_const($this->db, 'TALK_BUBBLE_X', '90', 'chaine', 0, '', 0);
		$conf->global->TALK_BUBBLE_X = '90';
		DoliTalkPrefs::save($this->db, $u, 'bubble', DoliTalkPrefs::check('bubble', '{"v":"top","h":"right","x":30,"y":40,"fold":1}'));
		$u->fetch((int) $this->m['ma']->id, '', '', 1);
		$this->assertSame(array('v' => 'bottom', 'h' => 'left', 'x' => 90, 'y' => 20, 'fold' => 1), DoliTalkPrefs::read($u)['bubble']);
	}

	/**
	 * Preview of the messages beside the portraits: mode, conversations without preview, default of the administrator
	 *
	 * @return void
	 */
	public function testPreviewPreference()
	{
		global $conf;

		$this->assertNull(DoliTalkPrefs::check('preview', '{"mode":"loud"}'));
		$this->assertSame('{"mode":"all","off":[3,12]}', DoliTalkPrefs::check('preview', '{"mode":"all","off":[3,"12",-4,0,3,"x"],"extra":1}'));
		$long = array();
		for ($i = 1; $i <= 400; $i++) {
			$long[] = $i;
		}
		$kept = json_decode((string) DoliTalkPrefs::check('preview', json_encode(array('mode' => 'never', 'off' => array_slice($long, 0, 350)))), true);
		$this->assertCount(DoliTalkPrefs::PREVIEW_OFF_MAX, $kept['off']);
		$this->assertSame(350, end($kept['off']));
		// Nothing chosen: the choice of the administrator
		$u = new User($this->db);
		$u->fetch((int) $this->m['mb']->id, '', '', 1);
		$this->assertSame(array('mode' => 'direct', 'off' => array()), DoliTalkPrefs::read($u)['preview']);
		$conf->global->TALK_PREVIEW_DEFAULT = 'never';
		$this->assertSame('never', DoliTalkPrefs::read($u)['preview']['mode']);
		$conf->global->TALK_PREVIEW_DEFAULT = 'bad';
		$this->assertSame('direct', DoliTalkPrefs::previewDefault());
		unset($conf->global->TALK_PREVIEW_DEFAULT);
		// His choice wins
		DoliTalkPrefs::save($this->db, $u, 'preview', DoliTalkPrefs::check('preview', '{"mode":"all","off":[7]}'));
		$u->fetch((int) $this->m['mb']->id, '', '', 1);
		$this->assertSame(array('mode' => 'all', 'off' => array(7)), DoliTalkPrefs::read($u)['preview']);
	}

	/**
	 * @return void
	 */
	public function testEventsOfADirectConversation()
	{
		global $conf;

		if (!function_exists('realtimePublish') && !dolitalkRealtimeActive(true)) {
			$this->markTestSkipped('Module Real time not installed on this instance');
		}
		dolibarr_set_const($this->db, 'REALTIME_MODE', 'fast', 'chaine', 0, '', 0);
		$conf->global->REALTIME_MODE = 'fast';
		$this->assertTrue(dolitalkRealtimeActive(true));
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$a = $this->m['ma'];
		$b = $this->m['mb'];
		$id = $conv->directFor($a, (int) $b->id);
		$row = $conv->forUser($a, $id);
		$mid = $msg->post($a, $row, 'Private words');
		$rows = $this->db->getRows("SELECT topic, type, data FROM ".$this->db->prefix()."realtime_event WHERE module = 'talk' ORDER BY rowid LIMIT 100");
		$topics = array_map(function ($r) {
			return $r->topic;
		}, $rows);
		sort($topics);
		$expected = array('user/'.$a->id, 'user/'.$b->id);
		sort($expected);
		$this->assertSame($expected, $topics);
		$this->assertSame(array('c' => $id, 'm' => $mid, 'u' => (int) $a->id, 'k' => 'direct'), json_decode($rows[0]->data, true));
		// « Is writing » is never written in the journal (push service only)
		$this->db->query("DELETE FROM ".$this->db->prefix()."realtime_event WHERE module = 'talk'");
		$msg->typing($row, $a);
		$n = $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."realtime_event WHERE module = 'talk'");
		$this->assertSame(0, (int) $n->n);
		foreach ($rows as $r) {
			$this->assertStringNotContainsString('Private', (string) $r->data);
		}
		dolitalkRealtimeActive(true);
	}
}
