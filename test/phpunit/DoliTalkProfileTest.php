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
 * \file    test/phpunit/DoliTalkProfileTest.php
 * \ingroup dolitalk
 * \brief   Details of a direct conversation (0.19.0): only a colleague of the directory is described
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of DoliTalkAccess::colleague()
 */
class DoliTalkProfileTest extends DoliTalkTestCase
{
	/**
	 * A colleague with the messaging: described; himself, a user with the threads only, nobody: not
	 *
	 * @return void
	 */
	public function testColleague()
	{
		$a = $this->makeUser('pa', array('messaging'));
		$b = $this->makeUser('pb', array('messaging'));
		$c = $this->makeUser('pc', array('threads'));

		$row = DoliTalkAccess::colleague($this->db, $a, $b->id);
		$this->assertNotNull($row);
		$this->assertSame((int) $b->id, (int) $row->rowid);
		$this->assertTrue(property_exists($row, 'job') && property_exists($row, 'email'));

		$this->assertNull(DoliTalkAccess::colleague($this->db, $a, $a->id), 'himself');
		$this->assertNull(DoliTalkAccess::colleague($this->db, $a, $c->id), 'threads only: not in the directory');
		$this->assertNull(DoliTalkAccess::colleague($this->db, $a, 0));
	}
}
