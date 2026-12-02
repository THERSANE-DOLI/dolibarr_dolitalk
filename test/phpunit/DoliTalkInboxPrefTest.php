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
 * \file    test/phpunit/DoliTalkInboxPrefTest.php
 * \ingroup dolitalk
 * \brief   DoliTalk in the application of Inbox (0.18.0): preference TALK_INBOX and the header of its page
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require_once dirname(__DIR__, 2).'/class/dolitalkprefs.class.php';
require_once dirname(__DIR__, 2).'/class/actions_dolitalk.class.php';

/**
 * Tests of the preference TALK_INBOX
 */
class DoliTalkInboxPrefTest extends DoliTalkTestCase
{
	/**
	 * Values cleaned: on and count, both on unless 0 is sent
	 *
	 * @return void
	 */
	public function testCheck()
	{
		$this->assertSame('{"on":0,"count":1}', DoliTalkPrefs::check('inbox', '{"on":0}'));
		$this->assertSame('{"on":1,"count":0}', DoliTalkPrefs::check('inbox', '{"on":"1","count":0,"x":"<b>"}'));
		$this->assertSame('{"on":1,"count":1}', DoliTalkPrefs::check('inbox', '{}'));
		$this->assertNull(DoliTalkPrefs::check('inbox', '"on"'), 'not an object');
		$this->assertSame('', DoliTalkPrefs::check('inbox', ''), 'back to the default');
	}

	/**
	 * Missing: shown with the count; saved: read back. The header of Inbox: nothing with the threads only nor when taken
	 * away, the space otherwise (the hook prints it once per page: the refusals first)
	 *
	 * @return void
	 */
	public function testReadAndHeader()
	{
		global $user;

		$saved = $user;
		$header = function (User $who) use (&$user) {
			$user = $who;
			$actions = new ActionsDoliTalk($this->db);
			$action = '';
			$object = null;
			$actions->addInboxHtmlHeader(array(), $object, $action, null);
			return $actions->resprints;
		};

		// The user of the other tests comes back even when an assertion fails
		try {
			$this->assertSame('', $header($this->makeUser('ib', array('threads'))), 'threads only: no space');

			$off = $this->makeUser('ia', array('messaging'));
			$this->assertSame(array('on' => 1, 'count' => 1), DoliTalkPrefs::read($off)['inbox']);
			$this->assertGreaterThan(0, DoliTalkPrefs::save($this->db, $off, 'inbox', DoliTalkPrefs::check('inbox', '{"on":0,"count":0}')));
			// The parameters of a user are read with his personal setup (4th argument)
			$again = new User($this->db);
			$again->fetch($off->id, '', '', 1);
			$again->getrights();
			$this->assertSame(array('on' => 0, 'count' => 0), DoliTalkPrefs::read($again)['inbox']);
			$this->assertSame('', $header($again), 'taken away from Inbox');

			$this->assertStringContainsString('"talk.embed":"inbox"', $header($this->makeUser('ic', array('messaging'))), 'the space by default');
		} finally {
			$user = $saved;
		}
	}
}
