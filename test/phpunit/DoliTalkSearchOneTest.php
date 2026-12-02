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
 * \file    test/phpunit/DoliTalkSearchOneTest.php
 * \ingroup dolitalk
 * \brief   Search in one conversation and by the name of a file (0.20.0)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of DoliTalkSearch::search() with a conversation
 */
class DoliTalkSearchOneTest extends DoliTalkTestCase
{
	/**
	 * Only the conversation asked, only for one of its members; a file found by its name
	 *
	 * @return void
	 */
	public function testOneConversation()
	{
		$a = $this->makeUser('sa', array('messaging'));
		$b = $this->makeUser('sb', array('messaging'));
		$c = $this->makeUser('sc', array('messaging'));
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$ab = $conv->forUser($a, $conv->directFor($a, (int) $b->id));
		$ac = $conv->forUser($a, $conv->directFor($a, (int) $c->id));
		$this->assertGreaterThan(0, $msg->post($a, $ab, 'Le devis dttest un'), $msg->error);
		$this->assertGreaterThan(0, $msg->post($a, $ab, 'Le devis dttest deux'), $msg->error);
		$withFile = $msg->post($a, $ab, 'Voir le plan');
		$this->assertGreaterThan(0, $withFile, $msg->error);
		$this->db->query("INSERT INTO ".$this->db->prefix()."talk_file (fk_conversation, fk_message, fk_user, filename, mimetype, filesize, is_image, datec) VALUES ("
			.((int) $ab->rowid).", ".((int) $withFile).", ".((int) $a->id).", 'plan-dttestzeta.pdf', 'application/pdf', 13, 0, '".$this->db->idate(dol_now())."')");
		$this->assertGreaterThan(0, $msg->post($a, $ac, 'Un autre devis dttest'), $msg->error);

		$search = new DoliTalkSearch($this->db);
		$one = $search->search($a, 'devis dttest', (int) $ab->rowid);
		$this->assertCount(2, $one);
		foreach ($one as $hit) {
			$this->assertSame((int) $ab->rowid, $hit['c']);
		}
		$this->assertCount(3, $search->search($a, 'devis dttest'), 'all his conversations');

		$file = $search->search($a, 'dttestzeta', (int) $ab->rowid);
		$this->assertCount(1, $file);
		$this->assertSame((int) $withFile, $file[0]['m']);
		$this->assertSame('plan-dttestzeta.pdf', $file[0]['file']);
		$this->assertCount(1, $search->search($a, 'dttestzeta'), 'the name of a file in the search of all');

		$this->assertSame(array(), $search->search($c, 'devis dttest', (int) $ab->rowid), 'not a member of it');
	}
}
