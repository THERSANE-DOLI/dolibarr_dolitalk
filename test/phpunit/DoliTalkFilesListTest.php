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
 * \file    test/phpunit/DoliTalkFilesListTest.php
 * \ingroup dolitalk
 * \brief   All the files of a conversation (0.21.0): total, pages, removed messages left out
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of DoliTalkFile::forConversation()
 */
class DoliTalkFilesListTest extends DoliTalkTestCase
{
	/**
	 * @return void
	 */
	public function testForConversation()
	{
		$a = $this->makeUser('fa', array('messaging'));
		$b = $this->makeUser('fb', array('messaging'));
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$row = $conv->forUser($a, $conv->directFor($a, (int) $b->id));
		$cid = (int) $row->rowid;
		$keep = $msg->post($a, $row, 'Les plans');
		$gone = $msg->post($a, $row, 'Un fichier retiré');
		$this->assertGreaterThan(0, $keep, $msg->error);
		$this->assertGreaterThan(0, $gone, $msg->error);
		$p = $this->db->prefix();
		$add = function ($mid, $name) use ($p, $cid, $a) {
			$this->db->query("INSERT INTO ".$p."talk_file (fk_conversation, fk_message, fk_user, filename, mimetype, filesize, is_image, datec) VALUES ("
				.$cid.", ".((int) $mid).", ".((int) $a->id).", '".$this->db->escape($name)."', 'application/pdf', 10, 0, '".$this->db->idate(dol_now())."')");
		};
		$total = DoliTalkFile::PAGE + 3;
		for ($i = 1; $i <= $total; $i++) {
			$add($keep, 'dttest-plan-'.$i.'.pdf');
		}
		$add($gone, 'dttest-retire.pdf');
		$this->assertSame(1, $msg->erase($a, $row, $gone), $msg->error);

		$files = new DoliTalkFile($this->db);
		$first = $files->forConversation($cid);
		$this->assertSame($total, $first['total'], 'the file of the removed message left out');
		$this->assertCount(DoliTalkFile::PAGE, $first['files']);
		$this->assertTrue($first['more']);
		$this->assertSame('dttest-plan-'.$total.'.pdf', $first['files'][0]['name'], 'most recent first');
		$this->assertSame($keep, $first['files'][0]['m']);
		$this->assertSame((int) $a->id, $first['files'][0]['u']);

		$next = $files->forConversation($cid, end($first['files'])['id']);
		$this->assertCount(3, $next['files']);
		$this->assertFalse($next['more']);
		$this->assertSame('dttest-plan-1.pdf', end($next['files'])['name']);
	}
}
