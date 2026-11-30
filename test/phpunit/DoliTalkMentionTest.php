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
 * \file    test/phpunit/DoliTalkMentionTest.php
 * \ingroup dolitalk
 * \brief   Lot T4a: replies, mentions, references of objects, threads followed
 */

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Tests of the replies, mentions and references
 */
class DoliTalkMentionTest extends DoliTalkTestCase
{
	/** @var User[] ma, mb, md: messaging; me: messaging, not in the group of the tests */
	protected $m = array();

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		parent::setUp();
		foreach (array('ma', 'mb', 'md', 'me') as $k) {
			$this->m[$k] = $this->makeUser($k, array('messaging'));
		}
		$row = $this->db->getRow("SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'dolitalk' AND perms = 'groups' AND subperms = 'create'");
		$this->m['ma']->addrights((int) $row->id);
		$this->m['ma'] = $this->reload($this->m['ma']);
	}

	/**
	 * @param User $u User
	 * @return User   Read again with his rights
	 */
	protected function reload(User $u)
	{
		$n = new User($this->db);
		$n->fetch($u->id);
		$n->getrights();

		return $n;
	}

	/**
	 * @return object Row of a group of ma, mb and md
	 */
	protected function group()
	{
		$groups = new DoliTalkGroup($this->db);
		$cid = $groups->create($this->m['ma'], 'Team', array((int) $this->m['mb']->id, (int) $this->m['md']->id));
		$this->assertGreaterThan(0, $cid);

		return (new DoliTalkConversation($this->db))->forUser($this->m['ma'], $cid);
	}

	/**
	 * @return void
	 */
	public function testReplies()
	{
		$msg = new DoliTalkMessage($this->db);
		$g = $this->group();
		$first = $msg->post($this->m['mb'], $g, 'Who takes the delivery?');
		$this->assertGreaterThan(0, $first);
		// Answering a message of another conversation: refused
		$other = $this->thread();
		$elsewhere = $msg->post($this->users['a'], $other, 'Thread message');
		$this->assertSame(-1, $msg->post($this->m['ma'], $g, 'Me', $elsewhere));
		$this->assertSame('reply', $msg->error);
		// The answer carries a quote of the message answered
		$answer = $msg->post($this->m['ma'], $g, 'Me', $first);
		$this->assertGreaterThan(0, $answer);
		$list = $msg->listing((int) $g->rowid, 0, 0, $answer);
		$this->assertSame($first, $list['messages'][0]['reply']['id']);
		$this->assertSame((int) $this->m['mb']->id, $list['messages'][0]['reply']['u']);
		$this->assertSame('Who takes the delivery?', $list['messages'][0]['reply']['text']);
		// The message answered removed: its place stays, its text goes
		$this->assertSame(1, $msg->erase($this->m['mb'], $g, $first));
		$list = $msg->listing((int) $g->rowid, 0, 0, $answer);
		$this->assertTrue($list['messages'][0]['reply']['deleted']);
		$this->assertNull($list['messages'][0]['reply']['text']);
	}

	/**
	 * @return void
	 */
	public function testMentionsInAGroup()
	{
		$msg = new DoliTalkMessage($this->db);
		$g = $this->group();
		$mb = (int) $this->m['mb']->id;
		$out = (int) $this->m['me']->id;
		// Someone outside the group cannot be mentioned: nothing written, he is named in the refusal
		$this->assertSame(-1, $msg->post($this->m['ma'], $g, 'Hi @{'.$out.'} and @{'.$mb.'}'));
		$this->assertSame('mention', $msg->error);
		$this->assertSame(array($out), $msg->denied);
		$this->assertSame(0, (int) $this->db->getRow("SELECT COUNT(rowid) AS n FROM ".$this->db->prefix()."talk_message WHERE fk_conversation = ".((int) $g->rowid))->n);
		// A member: written, his name given with the authors
		$mid = $msg->post($this->m['ma'], $g, 'Hi @{'.$mb.'}, @{'.$mb.'}');
		$this->assertGreaterThan(0, $mid);
		$this->assertSame(array($mb), DoliTalkMessage::mentionIds('Hi @{'.$mb.'}, @{'.$mb.'}'));
		$list = $msg->listing((int) $g->rowid);
		$this->assertArrayHasKey($mb, $msg->authors($list['messages']));
		// Changing the text checks the mentions again
		$this->assertSame(-1, $msg->change($this->m['ma'], $g, $mid, 'Now @{'.$out.'}'));
		$this->assertSame('mention', $msg->error);
		// Offered after « @ »: the members matching the start of a name, never himself
		$this->assertSame(array($mb), $msg->mentionCandidates($this->m['ma'], $g, 'dttestmb'));
		$this->assertNotContains((int) $this->m['ma']->id, $msg->mentionCandidates($this->m['ma'], $g, ''));
		$this->assertNotContains($out, $msg->mentionCandidates($this->m['ma'], $g, ''));
	}

	/**
	 * @return void
	 */
	public function testMentionsInTheThreadOfACard()
	{
		$msg = new DoliTalkMessage($this->db);
		$conv = new DoliTalkConversation($this->db);
		$thread = $this->thread();
		$b = $this->users['b'];
		// a, b: right of the threads and of the third parties; c: no right of the threads; mb: messaging only
		$this->assertSame(-1, $msg->post($this->users['a'], $thread, 'See @{'.((int) $this->users['c']->id).'}'));
		$this->assertSame(array((int) $this->users['c']->id), $msg->denied);
		$this->assertSame(-1, $msg->post($this->users['a'], $thread, 'See @{'.((int) $this->m['mb']->id).'}'));
		// b loses the right to read third parties: he may not be mentioned (checked for him, not for the author)
		$this->db->query("DELETE FROM ".$this->db->prefix()."user_rights WHERE fk_user = ".((int) $b->id)." AND fk_id IN (SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'societe')");
		$this->assertSame(-1, $msg->post($this->users['a'], $thread, 'See @{'.((int) $b->id).'}'));
		$this->assertSame(array((int) $b->id), $msg->denied);
		$b->addrights(0, 'societe', 'lire');
		$b->addrights(0, 'societe', 'client');

		// Allowed: the user mentioned follows the thread from now on, as the author does
		$mid = $msg->post($this->users['a'], $thread, 'See @{'.((int) $b->id).'} about #DTTESTNOTHING');
		$this->assertGreaterThan(0, $mid);
		$this->assertSame(1, (int) $conv->member((int) $thread->rowid, (int) $b->id)->following);
		$this->assertSame(1, (int) $conv->member((int) $thread->rowid, (int) $this->users['a']->id)->following);
		$this->assertContains((int) $b->id, $conv->receivers((int) $thread->rowid, 'object'));

		// Followed threads in the list of the conversations, with the name and the card of the object (b needs the
		// messaging to have the list)
		$b->addrights(0, 'dolitalk', 'messaging');
		$b = $this->reload($b);
		$list = $conv->summary($b);
		$this->assertCount(1, $list);
		$this->assertSame('object', $list[0]['type']);
		$this->assertSame((int) $thread->rowid, $list[0]['id']);
		$this->assertStringContainsString('dttest', $list[0]['label']);
		$this->assertStringContainsString('/societe/card.php?socid='.$this->socid, $list[0]['url']);
		$this->assertSame(1, $list[0]['unread']);
		// Not followed any more: out of the list
		$this->assertTrue($conv->setFollowing((int) $thread->rowid, (int) $b->id, false));
		$this->assertSame(array(), $conv->summary($b));
		// Followed but no longer readable: left out
		$this->assertTrue($conv->setFollowing((int) $thread->rowid, (int) $b->id, true));
		$this->db->query("DELETE FROM ".$this->db->prefix()."user_rights WHERE fk_user = ".((int) $b->id)." AND fk_id IN (SELECT id FROM ".$this->db->prefix()."rights_def WHERE module = 'societe')");
		$this->assertSame(array(), $conv->summary($this->reload($b)));
	}

	/**
	 * @return void
	 */
	public function testReferencesOfObjects()
	{
		global $conf;

		$this->assertSame(array('PR2611-0042', 'FA/26-1'), DoliTalkRefs::find('Look at #PR2611-0042, and #FA/26-1. Not a#ref, not http://x/#frag, not &#39;'));
		if (!isModEnabled('product')) {
			$this->markTestSkipped('Module Products off on this database');
		}
		$this->db->query("INSERT INTO ".$this->db->prefix()."product (ref, entity, label, datec) VALUES ('DTTEST-TUBE".getmypid()."', ".((int) $conf->entity).", 'Tube', '".$this->db->idate(dol_now())."')");
		$pid = (int) $this->db->last_insert_id($this->db->prefix().'product');
		$ref = 'DTTEST-TUBE'.getmypid();
		$a = $this->users['a'];
		$a->addrights(0, 'produit', 'lire');
		$a = $this->reload($a);
		$refs = new DoliTalkRefs($this->db);
		// A reader allowed to open the product: its card
		$got = $refs->resolve($a, array($ref, 'DTTEST-NONE'));
		$this->assertSame('product', $got[$ref]['e']);
		$this->assertStringContainsString('/product/card.php?id='.$pid, $got[$ref]['url']);
		$this->assertArrayNotHasKey('DTTEST-NONE', $got);
		// A reader who may not: the reference stays as typed (no address)
		$got = $refs->resolve($this->users['b'], array($ref));
		$this->assertSame('product', $got[$ref]['e']);
		$this->assertArrayNotHasKey('url', $got[$ref]);
		// Read with the messages
		$msg = new DoliTalkMessage($this->db);
		$thread = $this->thread();
		$mid = $msg->post($a, $thread, 'Price of #'.$ref.' ?');
		$list = $msg->listing((int) $thread->rowid, 0, 0, $mid);
		$this->assertArrayHasKey('url', $msg->refs($a, $list['messages'])[$ref]);
	}
}
