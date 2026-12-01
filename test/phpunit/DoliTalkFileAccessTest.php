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
 * \file    test/phpunit/DoliTalkFileAccessTest.php
 * \ingroup dolitalk
 * \brief   Read-only access to the files for the viewers of other modules (hook dolitalkFileViewers)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

require_once dirname(__DIR__, 2).'/class/dolitalkfileaccess.class.php';

/**
 * Same checks as the download by DoliTalk, on every load
 */
class DoliTalkFileAccessTest extends DoliTalkTestCase
{
	/** @var string[] Directories made by the test */
	protected $dirs = array();

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		foreach ($this->dirs as $dir) {
			dol_delete_dir_recursive($dir);
		}
		parent::tearDown();
	}

	/**
	 * @param string   $k      Key of the user
	 * @param string[] $rights Rights of DoliTalk
	 * @return User
	 */
	protected function messagingUser($k, array $rights)
	{
		$u = $this->makeUser($k, $rights);
		$r = new User($this->db);
		$r->fetch($u->id);
		$r->getrights();

		return $r;
	}

	/**
	 * A file of a message, as store() leaves it; null when the command line user may not write there
	 *
	 * @param int    $cid  Conversation
	 * @param int    $mid  Message
	 * @param int    $uid  Author
	 * @param string $name Name of the file
	 * @return int|null    Id of the file
	 */
	protected function addFile($cid, $mid, $uid, $name)
	{
		$root = DoliTalkFile::root();
		if (is_dir($root) && !is_writable($root)) {
			return null;
		}
		$dir = DoliTalkFile::dir($cid, $mid);
		dol_mkdir($dir);
		$this->dirs[] = dirname($dir);
		file_put_contents($dir.'/'.$name, '%PDF-1.4 test');
		$this->db->query("INSERT INTO ".$this->db->prefix()."talk_file (fk_conversation, fk_message, fk_user, filename, mimetype, filesize, datec) VALUES (".((int) $cid).", ".((int) $mid).", ".((int) $uid).", '".$this->db->escape($name)."', 'application/pdf', 13, '".$this->db->idate(dol_now())."')");

		return (int) $this->db->last_insert_id($this->db->prefix().'talk_file');
	}

	/**
	 * Direct conversation: its members read the file, nobody else, and never through another conversation
	 *
	 * @return void
	 */
	public function testDirectConversation()
	{
		$ma = $this->messagingUser('fa', array('messaging'));
		$mb = $this->messagingUser('fb', array('messaging'));
		$mc = $this->messagingUser('fc', array('messaging'));
		$conv = new DoliTalkConversation($this->db);
		$cid = $conv->directFor($ma, (int) $mb->id);
		$mid = (new DoliTalkMessage($this->db))->post($ma, $conv->forUser($ma, $cid), 'Plan');
		$fid = $this->addFile($cid, $mid, (int) $ma->id, 'plan.pdf');
		if ($fid === null) {
			$this->markTestSkipped('Directory of the files not writable by the command line user');
		}
		$access = new DoliTalkFileAccess($this->db);
		$this->assertSame(1, $access->load($mb, array('c' => $cid, 'file' => $fid)));
		$this->assertSame('plan.pdf', $access->getFileName());
		$this->assertSame('pdf', $access->getExtension());
		$this->assertSame('%PDF-1.4 test', $access->getContent());
		$this->assertSame(array('c' => $cid, 'file' => $fid), $access->getParams());
		$this->assertStringContainsString('action=file&c='.$cid.'&file='.$fid, $access->getDownloadUrl());
		// Not a member
		$this->assertSame(-1, $access->load($mc, array('c' => $cid, 'file' => $fid)));
		$this->assertSame('', $access->getContent());
		// A conversation of his own does not open the file of another one
		$other = $conv->directFor($mc, (int) $mb->id);
		$this->assertSame(0, $access->load($mb, array('c' => $other, 'file' => $fid)));
		// Without the right to use the messaging any more
		$mb->delrights(0, 'dolitalk');
		$b = new User($this->db);
		$b->fetch($mb->id);
		$b->getrights();
		$this->assertSame(-1, $access->load($b, array('c' => $cid, 'file' => $fid)));
	}

	/**
	 * Thread of a card: the key of the card and the object readable
	 *
	 * @return void
	 */
	public function testThreadOfACard()
	{
		$thread = $this->thread();
		$mid = (new DoliTalkMessage($this->db))->post($this->users['a'], $thread, 'Quote');
		$fid = $this->addFile((int) $thread->rowid, $mid, (int) $this->users['a']->id, 'quote.pdf');
		if ($fid === null) {
			$this->markTestSkipped('Directory of the files not writable by the command line user');
		}
		$b = $this->users['b'];
		$key = DoliTalkAccess::threadKey($b, 'societe', $this->socid, dol_now());
		$access = new DoliTalkFileAccess($this->db);
		$this->assertSame(1, $access->load($b, array('element' => 'societe', 'id' => $this->socid, 'key' => $key, 'file' => $fid)));
		$this->assertSame(-1, $access->load($b, array('element' => 'societe', 'id' => $this->socid, 'key' => 'bad', 'file' => $fid)));
		// The key of another user is refused
		$keyA = DoliTalkAccess::threadKey($this->users['a'], 'societe', $this->socid, dol_now());
		$this->assertSame(-1, $access->load($b, array('element' => 'societe', 'id' => $this->socid, 'key' => $keyA, 'file' => $fid)));
		// No longer reading the third parties
		$b->delrights(0, 'societe');
		$u = new User($this->db);
		$u->fetch($b->id);
		$u->getrights();
		$this->assertSame(-1, $access->load($u, array('element' => 'societe', 'id' => $this->socid, 'key' => $key, 'file' => $fid)));
		$this->assertSame('object', $access->error);
	}
}
