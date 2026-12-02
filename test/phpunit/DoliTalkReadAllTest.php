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
 * \file    test/phpunit/DoliTalkReadAllTest.php
 * \ingroup dolitalk
 * \brief   « Mark all as read » (0.22.0)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of DoliTalkConversation::markAllRead()
 */
class DoliTalkReadAllTest extends DoliTalkTestCase
{
	/**
	 * Every conversation with unread messages, muted ones too; nothing the second time; the others untouched
	 *
	 * @return void
	 */
	public function testMarkAllRead()
	{
		$a = $this->makeUser('ra', array('messaging'));
		$b = $this->makeUser('rb', array('messaging'));
		$c = $this->makeUser('rc', array('messaging'));
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$ab = $conv->forUser($a, $conv->directFor($a, (int) $b->id));
		$cb = $conv->forUser($c, $conv->directFor($c, (int) $b->id));
		$this->assertGreaterThan(0, $msg->post($a, $ab, 'un'), $msg->error);
		$last = $msg->post($a, $ab, 'deux');
		$this->assertGreaterThan(0, $last, $msg->error);
		$this->assertGreaterThan(0, $msg->post($c, $cb, 'trois'), $msg->error);
		// The conversation with c muted by b: read all the same
		$this->db->query("UPDATE ".$this->db->prefix()."talk_member SET muted = 1 WHERE fk_conversation = ".((int) $cb->rowid)." AND fk_user = ".((int) $b->id));
		$this->assertSame(2, $conv->unreadCount((int) $ab->rowid, (int) $b->id));

		$done = $conv->markAllRead($b);
		$this->assertEqualsCanonicalizing(array((int) $ab->rowid, (int) $cb->rowid), array_keys($done));
		$this->assertSame($last, (int) $done[(int) $ab->rowid]->last_read);
		$this->assertSame(0, $conv->unreadCount((int) $ab->rowid, (int) $b->id));
		$this->assertSame(0, $conv->unreadCount((int) $cb->rowid, (int) $b->id));
		$this->assertSame(array(), $conv->markAllRead($b), 'nothing left');
		// The author keeps his own reading: his messages are not unread for him, nothing to do
		$this->assertSame(array(), $conv->markAllRead($a));
	}
}
