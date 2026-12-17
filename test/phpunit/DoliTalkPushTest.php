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
 * \file    test/phpunit/DoliTalkPushTest.php
 * \ingroup dolitalk
 * \brief   Lot T6b: notifications of the system of a new message (who, what a device shows)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
/**
 * Tests of the notifications of the system (the sending itself: browser test with a real push service)
 */
class DoliTalkPushTest extends DoliTalkTestCase
{
	/** @var User[] ma, mb, mc, md: messaging */
	protected $m = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		foreach (array('ma', 'mb', 'mc', 'md') as $k) {
			$this->m[$k] = $this->makeUser($k, array('messaging'));
		}
		$row = $this->db->getRow("SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'dolitalk' AND perms = 'groups' AND subperms = 'create'");
		$this->m['ma']->addrights((int) $row->id);
		$a = new User($this->db);
		$a->fetch($this->m['ma']->id);
		$a->getrights();
		$this->m['ma'] = $a;
	}

	/**
	 * @return void
	 */
	public function testRecipients()
	{
		$groups = new DoliTalkGroup($this->db);
		$conv = new DoliTalkConversation($this->db);
		$cid = $groups->create($this->m['ma'], 'Team', array((int) $this->m['mb']->id, (int) $this->m['mc']->id, (int) $this->m['md']->id));
		$g = $conv->forUser($this->m['ma'], $cid);
		$push = new DoliTalkPush($this->db);
		$ids = function (array $keys) {
			$out = array();
			foreach ($keys as $k) {
				$out[] = (int) $this->m[$k]->id;
			}
			sort($out);
			return $out;
		};
		$got = $push->recipients($g, $this->m['ma'], array());
		sort($got);
		// Everyone but the author
		$this->assertSame($ids(array('mb', 'mc', 'md')), $got);

		// mb muted the group: left out, unless mentioned
		$conv->setMuted($cid, (int) $this->m['mb']->id, true);
		$this->assertNotContains((int) $this->m['mb']->id, $push->recipients($g, $this->m['ma'], array()));
		$this->assertContains((int) $this->m['mb']->id, $push->recipients($g, $this->m['ma'], array((int) $this->m['mb']->id)));
		// mc busy: left out, even mentioned (Q27)
		$presence = new DoliTalkPresence($this->db);
		$this->assertTrue((bool) $presence->choose($this->m['mc'], 'busy', null, '', null));
		$this->assertNotContains((int) $this->m['mc']->id, $push->recipients($g, $this->m['ma'], array((int) $this->m['mc']->id)));
		// md active in Dolibarr a moment ago: he sees it there; later, notified
		$presence->touch($this->m['md'], true);
		$this->assertNotContains((int) $this->m['md']->id, $push->recipients($g, $this->m['ma'], array()));
		$this->assertContains((int) $this->m['md']->id, $push->recipients($g, $this->m['ma'], array(), dol_now() + 600));
		// mb muted no more, active on his phone only: notified; then on his computer too: left out
		$conv->setMuted($cid, (int) $this->m['mb']->id, false);
		$presence->touch($this->m['mb'], true, 0, false);
		$this->assertSame('online', $presence->states(array((int) $this->m['mb']->id))[(int) $this->m['mb']->id]['s']);
		$this->assertContains((int) $this->m['mb']->id, $push->recipients($g, $this->m['ma'], array()));
		$presence->touch($this->m['mb'], true);
		$this->assertNotContains((int) $this->m['mb']->id, $push->recipients($g, $this->m['ma'], array()));
	}

	/**
	 * @return void
	 */
	public function testContentLevelAndUnreadTotal()
	{
		$this->assertSame('full', DoliTalkPush::levelOf((object) array('params' => '')));
		$this->assertSame('who', DoliTalkPush::levelOf((object) array('params' => '{"content":"who"}')));
		$this->assertSame('count', DoliTalkPush::levelOf((object) array('params' => '{"content":"count"}')));
		$this->assertSame('full', DoliTalkPush::levelOf((object) array('params' => '{"content":"<script>"}')));

		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$cid = $conv->directFor($this->m['ma'], (int) $this->m['mb']->id);
		$d = $conv->forUser($this->m['ma'], $cid);
		$msg->post($this->m['ma'], $d, 'One');
		$msg->post($this->m['ma'], $d, 'Two');
		$push = new DoliTalkPush($this->db);
		$this->assertSame(2, $push->unreadTotal((int) $this->m['mb']->id));
		$this->assertSame(0, $push->unreadTotal((int) $this->m['ma']->id));
		// Muted: not on the icon
		$conv->setMuted($cid, (int) $this->m['mb']->id, true);
		$this->assertSame(0, $push->unreadTotal((int) $this->m['mb']->id));
	}
}
