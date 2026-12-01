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
 * \file    test/phpunit/DoliTalkEmojiTest.php
 * \ingroup dolitalk
 * \brief   Emojis (4 bytes) stored whatever the charset of the connection: messages, groups, status, search
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the emojis
 */
class DoliTalkEmojiTest extends DoliTalkTestCase
{
	/** @var array<string,User> */
	protected $m = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		foreach (array('ea', 'eb') as $k) {
			$this->m[$k] = $this->makeUser($k, array('messaging'));
		}
		// Like most installations: a connection in utf8 (3 bytes), where an emoji alone is refused by the database
		$this->db->query("SET NAMES utf8");
	}

	/**
	 * @return void
	 */
	public function testEncodeDecode()
	{
		$text = "Merci \u{1F64F}\u{2764}\u{FE0F} caf\u{E9} \u{1F44D}\u{1F3FD} 100 \u{20AC}";
		$db = dolitalkTextToDb($text);
		// Only the characters out of the basic plane change: accents, euro and the heart of 3 bytes stay
		$this->assertSame("Merci &#x1F64F;\u{2764}\u{FE0F} caf\u{E9} &#x1F44D;&#x1F3FD; 100 \u{20AC}", $db);
		$this->assertSame($text, dolitalkTextFromDb($db));
		// Other entities typed stay as they are
		$this->assertSame('&amp; &#233; &#x41;', dolitalkTextFromDb('&amp; &#233; &#x41;'));
		$this->assertSame('', dolitalkTextFromDb(null));
		// Fit a column once encoded
		// &#x1F600; = 9 characters: 28 of them in 255
		$this->assertSame(str_repeat("\u{1F600}", 28), dolitalkTextFit(str_repeat("\u{1F600}", 40), 255));
	}

	/**
	 * @return void
	 */
	public function testMessageWithEmojis()
	{
		$conv = new DoliTalkConversation($this->db);
		$msg = new DoliTalkMessage($this->db);
		$search = new DoliTalkSearch($this->db);
		$a = $this->m['ea'];
		$b = $this->m['eb'];
		$row = $conv->forUser($a, $conv->directFor($a, (int) $b->id));
		$text = "mon PDF \u{1F642} \u{1F389}";
		$mid = $msg->post($a, $row, $text);
		$this->assertGreaterThan(0, $mid, $msg->error);
		$this->assertSame($text, $msg->listing((int) $row->rowid, 0, 0, $mid)['messages'][0]['text']);
		$this->assertSame($text, $conv->summary($b)[0]['last']['text']);
		// Quoted by an answer
		$reply = $msg->post($b, $conv->forUser($b, (int) $row->rowid), "ok \u{1F44D}", $mid);
		$item = $msg->listing((int) $row->rowid, 0, 0, $reply)['messages'][0];
		$this->assertSame("ok \u{1F44D}", $item['text']);
		$this->assertSame($text, $item['reply']['text']);
		// Changed
		$this->assertSame(1, $msg->change($a, $row, $mid, "PDF \u{2705}\u{1F680}"));
		$this->assertSame("PDF \u{2705}\u{1F680}", $msg->fetchOne((int) $row->rowid, $mid)->body);
		// Found by its emoji
		$found = $search->search($b, "\u{2705}\u{1F680}");
		$this->assertCount(1, $found);
		$this->assertSame($mid, $found[0]['m']);
	}

	/**
	 * @return void
	 */
	public function testEmojiPreference()
	{
		// Default: smileys turned, nothing recent
		$this->assertSame(array('smileys' => 1, 'recent' => array()), DoliTalkPrefs::read($this->m['ea'])['emoji']);
		// Kept as \u escapes (the column may be utf8), letters, markup and doubles refused, 24 at most
		$json = DoliTalkPrefs::check('emoji', json_encode(array('smileys' => 0, 'recent' => array("\u{1F44D}", 'abc', '<b>', "\u{1F44D}", "\u{2764}\u{FE0F}", 12))));
		$this->assertSame(array('smileys' => 0, 'recent' => array("\u{1F44D}", "\u{2764}\u{FE0F}")), json_decode($json, true));
		$this->assertStringNotContainsString("\u{1F44D}", $json);
		$many = DoliTalkPrefs::check('emoji', json_encode(array('recent' => array_map(function ($i) {
			return mb_chr(0x1F600 + $i, 'UTF-8');
		}, range(0, 39)))));
		$this->assertCount(24, json_decode($many, true)['recent']);
		$this->assertNull(DoliTalkPrefs::check('emoji', 'nope'));
		$this->assertGreaterThan(0, DoliTalkPrefs::save($this->db, $this->m['ea'], 'emoji', $json));
		$u = new User($this->db);
		// Read again with his personal settings
		$u->fetch((int) $this->m['ea']->id, '', '', 1);
		$this->assertSame(array('smileys' => 0, 'recent' => array("\u{1F44D}", "\u{2764}\u{FE0F}")), DoliTalkPrefs::read($u)['emoji']);
	}

	/**
	 * @return void
	 */
	public function testGroupAndStatusWithEmojis()
	{
		$groups = new DoliTalkGroup($this->db);
		$row = $this->db->getRow("SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'dolitalk' AND perms = 'groups' AND subperms = 'create'");
		$this->m['ea']->addrights((int) $row->id);
		$a = new User($this->db);
		$a->fetch((int) $this->m['ea']->id);
		$a->getrights();
		$cid = $groups->create($a, "Atelier \u{1F527}", array((int) $this->m['eb']->id));
		$this->assertGreaterThan(0, $cid, $groups->error);
		$this->assertSame("Atelier \u{1F527}", $groups->fetchGroup($cid)->label);
		$this->assertSame(1, $groups->rename($a, $cid, "Atelier \u{1F6E0}\u{FE0F}\u{1F525}"));
		$this->assertSame("Atelier \u{1F6E0}\u{FE0F}\u{1F525}", $groups->fetchGroup($cid)->label);
		// A long name of emojis is shortened to fit the column
		$this->assertSame(1, $groups->rename($a, $cid, str_repeat("\u{1F600}", 60)));
		$this->assertSame(str_repeat("\u{1F600}", 28), $groups->fetchGroup($cid)->label);

		$p = new DoliTalkPresence($this->db);
		$now = dol_now();
		$p->touch($a, true, $now);
		$this->assertTrue($p->choose($a, 'busy', $now + 3600, "En r\u{E9}union \u{1F4C5}", null));
		$this->assertSame("En r\u{E9}union \u{1F4C5}", $p->states(array((int) $a->id), false, $now + 10)[(int) $a->id]['m']);
		// Too long once encoded for the column: refused, never cut by the database
		$this->assertFalse($p->choose($a, 'busy', null, str_repeat("\u{1F600}", 30), null));
		$this->assertSame('too_long', $p->error);
	}
}
