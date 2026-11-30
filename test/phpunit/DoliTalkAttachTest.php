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
 * \file    test/phpunit/DoliTalkAttachTest.php
 * \ingroup dolitalk
 * \brief   Lot T4b: reactions and files joined to the messages
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the reactions and of the files (the move of an uploaded file itself needs a real upload: browser test)
 */
class DoliTalkAttachTest extends DoliTalkTestCase
{
	/** @var string */
	protected $savedUpload = '';

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->savedUpload = getDolGlobalString('MAIN_UPLOAD_DOC');
		$this->madeRoot = !is_dir(DoliTalkFile::root());
	}

	/** @var bool The directory of the documents of the module did not exist before the test */
	protected $madeRoot = false;

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		$conf->global->MAIN_UPLOAD_DOC = $this->savedUpload;
		// Made by the command line user, the web server could not write in it: removed when the test made it
		if ($this->madeRoot && is_dir(DoliTalkFile::root()) && count((array) scandir(DoliTalkFile::root())) <= 2) {
			@rmdir(DoliTalkFile::root());
		}
		parent::tearDown();
	}

	/**
	 * @return void
	 */
	public function testReactions()
	{
		$msg = new DoliTalkMessage($this->db);
		$reaction = new DoliTalkReaction($this->db);
		$thread = $this->thread();
		$a = $this->users['a'];
		$b = $this->users['b'];
		$mid = $msg->post($a, $thread, 'Delivered');
		$this->assertSame(-1, $reaction->react($b, $thread, $mid, 'party'));
		$this->assertSame('bad_value', $reaction->error);
		$this->assertSame(-1, $reaction->react($b, $thread, 999999999, 'like'));
		$this->assertSame('not_found', $reaction->error);
		// One per user: another one replaces it, '' removes it
		$this->assertSame(1, $reaction->react($b, $thread, $mid, 'like'));
		$this->assertSame(1, $reaction->react($a, $thread, $mid, 'thanks'));
		$this->assertSame(1, $reaction->react($b, $thread, $mid, 'thanks'));
		$got = $reaction->forMessages(array($mid));
		$this->assertSame(array('thanks' => array((int) $a->id, (int) $b->id)), $got[$mid]);
		$this->assertSame(1, $reaction->react($a, $thread, $mid, 'like'));
		// In the order of the six reactions, with the messages
		$list = $msg->listing((int) $thread->rowid, 0, 0, $mid);
		$this->assertSame(array('like', 'thanks'), array_keys($list['messages'][0]['reactions']));
		$this->assertSame(1, $reaction->react($b, $thread, $mid, ''));
		$this->assertSame(array('like' => array((int) $a->id)), $reaction->forMessages(array($mid))[$mid]);
		// Removed message: no reaction to it, its reactions go
		$this->assertSame(1, $msg->erase($a, $thread, $mid));
		$this->assertSame(array(), $reaction->forMessages(array($mid)));
		$this->assertSame(-1, $reaction->react($b, $thread, $mid, 'like'));
		// Archived group: read only
		$archived = (object) array('rowid' => (int) $thread->rowid, 'archived' => 1);
		$this->assertSame(-1, $reaction->react($b, $archived, $msg->post($a, $thread, 'Again'), 'like'));
		$this->assertSame('archived', $reaction->error);
	}

	/**
	 * @return void
	 */
	public function testFilesReceivedChecked()
	{
		global $conf;

		$files = new DoliTalkFile($this->db);
		$conf->global->MAIN_UPLOAD_DOC = 100;
		$this->assertSame(array(), $files->received(null));
		$one = function ($size, $error = UPLOAD_ERR_OK) {
			return array('name' => array('a.pdf'), 'tmp_name' => array('/tmp/x'), 'size' => array($size), 'error' => array($error));
		};
		$this->assertCount(1, $files->received($one(1000)));
		// Size of the setup of Dolibarr (in Kb)
		$this->assertNull($files->received($one(101 * 1024)));
		$this->assertSame('too_big', $files->error);
		$this->assertNull($files->received($one(10, UPLOAD_ERR_INI_SIZE)));
		$this->assertSame('too_big', $files->error);
		$this->assertNull($files->received($one(10, UPLOAD_ERR_PARTIAL)));
		$this->assertSame('upload', $files->error);
		$many = array('name' => array(), 'tmp_name' => array(), 'size' => array(), 'error' => array());
		for ($i = 0; $i <= DoliTalkFile::MAX_FILES; $i++) {
			$many['name'][] = 'f'.$i.'.txt';
			$many['tmp_name'][] = '/tmp/f'.$i;
			$many['size'][] = 10;
			$many['error'][] = UPLOAD_ERR_OK;
		}
		$this->assertNull($files->received($many));
		$this->assertSame('too_many', $files->error);
		// Sending files off in Dolibarr
		$conf->global->MAIN_UPLOAD_DOC = 0;
		$this->assertSame(0, DoliTalkFile::maxKb());
		$this->assertNull($files->received($one(10)));
		$this->assertSame('upload_off', $files->error);
		// A message without text nor file is refused, files alone are a message (stored by the browser test)
		$msg = new DoliTalkMessage($this->db);
		$this->assertSame(-1, $msg->post($this->users['a'], $this->thread(), '  '));
		$this->assertSame('empty', $msg->error);
	}

	/**
	 * @return void
	 */
	public function testFilesListedServedAndRemovedWithTheirMessage()
	{
		$msg = new DoliTalkMessage($this->db);
		$thread = $this->thread();
		$a = $this->users['a'];
		$root = DoliTalkFile::root();
		if (is_dir($root) && !is_writable($root)) {
			// Made by the web server: the command line user may not write in it (test instance only)
			$this->markTestSkipped('Directory of the documents of DoliTalk not writable from the command line');
		}
		$mid = $msg->post($a, $thread, 'Plan attached');
		// A file as store() leaves it (the move of an upload is not possible from the command line)
		$dir = DoliTalkFile::dir((int) $thread->rowid, $mid);
		$this->assertGreaterThan(0, dol_mkdir($dir));
		file_put_contents($dir.'/plan.pdf', '%PDF-1.4 test');
		$this->db->query("INSERT INTO ".$this->db->prefix()."talk_file (fk_conversation, fk_message, fk_user, filename, mimetype, filesize, is_image, datec) VALUES (".((int) $thread->rowid).", ".$mid.", ".((int) $a->id).", 'plan.pdf', 'application/pdf', 13, 0, '".$this->db->idate(dol_now())."')");
		$fid = (int) $this->db->last_insert_id($this->db->prefix().'talk_file');
		$store = new DoliTalkFile($this->db);
		$list = $msg->listing((int) $thread->rowid, 0, 0, $mid);
		$this->assertSame(array(array('id' => $fid, 'name' => 'plan.pdf', 'size' => 13, 'mime' => 'application/pdf', 'image' => false)), $list['messages'][0]['files']);
		// Found only in its own conversation
		$this->assertNotNull($store->fetchFile((int) $thread->rowid, $fid));
		$this->assertSame($dir.'/plan.pdf', $store->fetchFile((int) $thread->rowid, $fid)->path);
		$this->assertNull($store->fetchFile((int) $thread->rowid + 1, $fid));
		// Removed with its message: row and directory
		$this->assertSame(1, $msg->erase($a, $thread, $mid));
		$this->assertNull($store->fetchFile((int) $thread->rowid, $fid));
		$this->assertDirectoryDoesNotExist($dir);
		$this->assertDirectoryDoesNotExist(dirname($dir));
		$this->assertSame(array(), $store->forMessages(array($mid)));
	}
}
