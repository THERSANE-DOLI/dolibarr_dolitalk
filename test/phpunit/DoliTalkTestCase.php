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
 * \file    test/phpunit/DoliTalkTestCase.php
 * \ingroup dolitalk
 * \brief   Users, third party and cleaning shared by the tests of DoliTalk
 */

use PHPUnit\Framework\TestCase;

// From the command line only, never from the web
if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

/**
 * Base of the tests: users dttest* (a, b: right of the threads; c: no right; x: external with the right; off:
 * disabled with the right), a third party dttest*, everything removed after each test
 */
abstract class DoliTalkTestCase extends TestCase
{
	/** @var DoliDB */
	protected $db;

	/** @var User[] a, b: threads; c: no right; x: external (linked to a third party) with the right; off: disabled with the right */
	protected $users = array();

	/** @var int A third party of the tests */
	protected $socid = 0;

	/** @var string */
	protected $savedMode = '';

	/**
	 * @return void
	 */
	protected function setUp(): void
	{
		global $db, $conf;

		$this->db = $db;
		$this->cleanup();
		// A third party of the tests
		$db->query("INSERT INTO ".$db->prefix()."societe (nom, entity, client, datec) VALUES ('dttest".getmypid()."', ".((int) $conf->entity).", 1, '".$db->idate(dol_now())."')");
		$this->socid = (int) $db->last_insert_id($db->prefix().'societe');
		$this->savedMode = getDolGlobalString('REALTIME_MODE');
		$this->users['a'] = $this->makeUser('a', array('threads'));
		$this->users['b'] = $this->makeUser('b', array('threads'));
		$this->users['c'] = $this->makeUser('c', array());
		$this->users['x'] = $this->makeUser('x', array('threads'), $this->socid);
		$this->users['off'] = $this->makeUser('off', array('threads'));
		$this->users['off']->setstatus(0);
		$this->users['off']->fetch($this->users['off']->id);
		$this->users['off']->getrights();
	}

	/**
	 * @return void
	 */
	protected function tearDown(): void
	{
		global $conf;

		$this->cleanup();
		dolibarr_set_const($this->db, 'REALTIME_MODE', $this->savedMode ?: 'standard', 'chaine', 0, '', 0);
		$conf->global->REALTIME_MODE = $this->savedMode ?: 'standard';
		dolibarr_del_const($this->db, 'TALK_SEND_PER_MINUTE', 0);
		unset($conf->global->TALK_SEND_PER_MINUTE);
		dolibarr_del_const($this->db, 'TALK_THREADS', 0);
		unset($conf->global->TALK_THREADS);
	}

	/**
	 * Users, conversations and events of the tests (also the ones left by a test stopped before its end)
	 *
	 * @return void
	 */
	protected function cleanup()
	{
		$p = $this->db->prefix();
		// Reactions and files of the tests (lot T4b)
		$this->db->query("DELETE FROM ".$p."talk_reaction WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."talk_file WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."talk_message WHERE fk_conversation IN (SELECT rowid FROM ".$p."talk_conversation WHERE elementtype LIKE 'dttest%' OR fk_user_creat IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%'))");
		$this->db->query("DELETE FROM ".$p."talk_member WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."talk_conversation WHERE elementtype LIKE 'dttest%' OR fk_user_creat IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."realtime_event WHERE module = 'talk'");
		$this->db->query("DELETE FROM ".$p."talk_presence WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."holiday WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."user_param WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."user_rights WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%')");
		// Groups of users of the tests (lot T3)
		$this->db->query("DELETE FROM ".$p."usergroup_user WHERE fk_user IN (SELECT rowid FROM ".$p."user WHERE login LIKE 'dttest%') OR fk_usergroup IN (SELECT rowid FROM ".$p."usergroup WHERE nom LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."usergroup_rights WHERE fk_usergroup IN (SELECT rowid FROM ".$p."usergroup WHERE nom LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."usergroup WHERE nom LIKE 'dttest%'");
		$this->db->query("DELETE FROM ".$p."user WHERE login LIKE 'dttest%'");
		$this->db->query("DELETE FROM ".$p."talk_conversation WHERE type = 'object' AND elementtype = 'societe' AND fk_element IN (SELECT rowid FROM ".$p."societe WHERE nom LIKE 'dttest%')");
		$this->db->query("DELETE FROM ".$p."societe WHERE nom LIKE 'dttest%'");
		// Objects found by their reference (lot T4a)
		$this->db->query("DELETE FROM ".$p."product WHERE ref LIKE 'DTTEST%'");
	}

	/**
	 * @param string   $k      Suffix
	 * @param string[] $rights Rights of DoliTalk (first level)
	 * @param int      $socid  Third party (external user)
	 * @return User
	 */
	protected function makeUser($k, array $rights, $socid = 0)
	{
		global $user;

		$u = new User($this->db);
		$u->login = 'dttest'.$k.getmypid();
		$u->lastname = 'Test '.$k;
		$u->entity = 1;
		$res = $u->create($user);
		$this->assertGreaterThan(0, $res, (string) $u->error);
		foreach ($rights as $r) {
			$u->addrights(0, 'dolitalk', $r);
		}
		$u->addrights(0, 'societe', 'lire');
		$u->addrights(0, 'societe', 'client');
		if ($socid) {
			$this->db->query("UPDATE ".$this->db->prefix()."user SET fk_soc = ".((int) $socid)." WHERE rowid = ".((int) $u->id));
		}
		$u = new User($this->db);
		$u->fetch($res);
		$u->getrights();

		return $u;
	}

	/**
	 * @return object Row of the thread of the third party, made by user a
	 */
	protected function thread()
	{
		$conv = new DoliTalkConversation($this->db);
		$this->assertGreaterThan(0, $conv->threadFor($this->users['a'], 'societe', $this->socid));

		return $conv->findThread('societe', $this->socid);
	}

}
