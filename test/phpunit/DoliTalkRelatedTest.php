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
 * \file    test/phpunit/DoliTalkRelatedTest.php
 * \ingroup dolitalk
 * \brief   Threads of the linked objects (linked in Dolibarr, third party, project)
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}
/**
 * Tests of the threads of the linked objects
 */
class DoliTalkRelatedTest extends DoliTalkTestCase
{
	/** @var int Contact of the third party of the tests */
	protected $contact = 0;

	/** @var int Second third party, linked to the contact in Dolibarr */
	protected $other = 0;

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		global $conf, $user;

		parent::setUp();
		$p = $this->db->prefix();
		$this->db->query("INSERT INTO ".$p."socpeople (lastname, fk_soc, entity, fk_user_creat, datec) VALUES ('dttest".getmypid()."', ".$this->socid.", ".((int) $conf->entity).", ".((int) $user->id).", '".$this->db->idate(dol_now())."')");
		$this->contact = (int) $this->db->last_insert_id($p.'socpeople');
		$this->assertGreaterThan(0, $this->contact, $this->db->lasterror());
		// Reading contacts is its own right (« societe contact lire »)
		foreach (array('a', 'b') as $k) {
			$this->users[$k]->addrights(0, 'societe');
			$u = new User($this->db);
			$u->fetch($this->users[$k]->id);
			$u->getrights();
			$this->users[$k] = $u;
		}
		$this->db->query("INSERT INTO ".$p."societe (nom, entity, client, datec) VALUES ('dttestother".getmypid()."', ".((int) $conf->entity).", 1, '".$this->db->idate(dol_now())."')");
		$this->other = (int) $this->db->last_insert_id($p.'societe');
		$this->db->query("INSERT INTO ".$p."element_element (fk_source, sourcetype, fk_target, targettype) VALUES (".$this->other.", 'societe', ".$this->contact.", 'contact')");
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		$p = $this->db->prefix();
		$this->db->query("DELETE FROM ".$p."element_element WHERE targettype = 'contact' AND fk_target = ".$this->contact);
		$this->db->query("DELETE FROM ".$p."talk_message WHERE fk_conversation IN (SELECT rowid FROM ".$p."talk_conversation WHERE type = 'object' AND ((elementtype = 'contact' AND fk_element = ".$this->contact.") OR (elementtype = 'societe' AND fk_element = ".$this->other.")))");
		$this->db->query("DELETE FROM ".$p."talk_conversation WHERE type = 'object' AND ((elementtype = 'contact' AND fk_element = ".$this->contact.") OR (elementtype = 'societe' AND fk_element = ".$this->other."))");
		$this->db->query("DELETE FROM ".$p."socpeople WHERE rowid = ".$this->contact);
		parent::tearDown();
	}

	/**
	 * A thread with a message
	 *
	 * @param string $element Element
	 * @param int    $id      Id
	 * @param string $text    Message
	 * @return int            Conversation
	 */
	protected function threadOf($element, $id, $text)
	{
		$conv = new DoliTalkConversation($this->db);
		$cid = $conv->threadFor($this->users['a'], $element, $id);
		(new DoliTalkMessage($this->db))->post($this->users['a'], $conv->findThread($element, $id), $text);

		return $cid;
	}

	/**
	 * @return void
	 */
	public function testThreadsAroundACard()
	{
		$related = new DoliTalkRelated($this->db);
		$b = $this->users['b'];
		$soc = $this->threadOf('societe', $this->socid, 'About the customer');
		$contact = $this->threadOf('contact', $this->contact, 'About the contact');
		// A thread without any message: never listed
		(new DoliTalkConversation($this->db))->threadFor($this->users['a'], 'societe', $this->other);

		// The contact: its third party (parent); the other third party has no message yet
		$list = $related->threads($b, 'contact', $this->contact);
		$this->assertSame(array($soc), array_column($list, 'c'));
		$this->assertSame('societe', $list[0]['element']);
		$this->assertStringContainsString('dttest', $list[0]['label']);
		// Its key opens the thread as the key of its card would
		$this->assertSame(1, DoliTalkAccess::checkThreadKey($b, 'societe', $this->socid, $list[0]['key']));
		$this->assertSame(1, $list[0]['unread']);

		// Linked in Dolibarr (llx_element_element), once it has a message
		$other = $this->threadOf('societe', $this->other, 'Linked one');
		$this->assertContains($other, array_column($related->threads($b, 'contact', $this->contact), 'c'));
		// The third party: its contact (its objects); never itself
		$fromSoc = array_column($related->threads($b, 'societe', $this->socid), 'c');
		$this->assertContains($contact, $fromSoc);
		$this->assertNotContains($soc, $fromSoc);

		// A user who may no longer read third parties and contacts: nothing listed
		$this->db->query("DELETE FROM ".$this->db->prefix()."user_rights WHERE fk_user = ".((int) $b->id)." AND fk_id IN (SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'societe')");
		$nb = new User($this->db);
		$nb->fetch($b->id);
		$nb->getrights();
		$this->assertSame(array(), $related->threads($nb, 'contact', $this->contact));
	}
}
