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
 * \file    class/dolitalkaccess.class.php
 * \ingroup dolitalk
 * \brief   Who may use DoliTalk, and read the thread of which card
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

/**
 * Access to DoliTalk, checked by the server at every call (hiding the bubble is never enough):
 * 1. the module is enabled (and not replaced by the core module), in a page with a logged-in user;
 * 2. the user is internal: a user linked to a third party (customer, supplier account) never has access, even with a
 *    right checked by mistake;
 * 3. the user is active;
 * 4. he has the right of what he does: messaging (direct messages, groups) or threads of the cards (these ones only
 *    when the administrator did not turn them off).
 *
 * Thread of a card: the card gives its panel a key signed for this user and this object (it has checked his rights
 * to show it); each call checks the key, then the right to read the object again for the common objects.
 */
class DoliTalkAccess
{
	/** Rights of the module: what => array(perms, subperms) */
	const RIGHTS = array(
		'messaging' => array('messaging', 'use'),
		'threads' => array('threads', 'use'),
		'groups_create' => array('groups', 'create'),
		'groups_manage' => array('groups', 'manage'),
	);

	/**
	 * @var bool A page without login of Dolibarr (NOLOGIN) whose user comes from the door of the trusted devices
	 *           (lot RT6b): set by dolitalkDeviceLogin() only, before the door is asked
	 */
	public static $deviceDoor = false;

	/** Life of the key of a card, in seconds: a card left open longer is loaded again (rights may have changed) */
	const KEY_LIFE = 86400;

	/**
	 * Objects out of OBJECT_CHECKS, no module answering the hook dolitalkCanReadObject: days a follower keeps the
	 * preview, the search and the notifications of the thread after he last opened the card (audit DTALK-002).
	 * TALK_THREAD_PROOF_DAYS changes it.
	 */
	const PROOF_DAYS = 7;

	/** @var array<string,bool|null> Answers of the hook dolitalkCanReadObject in this request */
	protected static $hookAnswers = array();

	/**
	 * Read checks of the common objects (as their cards do): element => array(features, tableandshare, feature2,
	 * dbt_keyfield, dbt_select). Other objects: the key of their card alone.
	 */
	const OBJECT_CHECKS = array(
		'societe' => array('societe', '&societe', '', 'fk_soc', 'rowid'),
		'contact' => array('contact', 'socpeople&societe', '', '', 'rowid'),
		'propal' => array('propal', '', '', 'fk_soc', 'rowid'),
		'commande' => array('commande', '', '', 'fk_soc', 'rowid'),
		'facture' => array('facture', '', '', 'fk_soc', 'rowid'),
		'order_supplier' => array('fournisseur', 'commande_fournisseur', 'commande', 'fk_soc', 'rowid'),
		'invoice_supplier' => array('fournisseur', 'facture_fourn', 'facture', 'fk_soc', 'rowid'),
		'supplier_proposal' => array('supplier_proposal', '', '', 'fk_soc', 'rowid'),
		'product' => array('produit|service', 'product&product', '', '', 'rowid'),
		'project' => array('projet', 'projet&project', '', 'fk_soc', 'rowid'),
		'shipping' => array('expedition', '', '', 'fk_soc', 'rowid'),
		'fichinter' => array('ficheinter', 'fichinter', '', 'fk_soc', 'rowid'),
		'contrat' => array('contrat', '', '', 'fk_soc', 'rowid'),
		'ticket' => array('ticket', '', '', 'fk_soc', 'rowid'),
	);

	/**
	 * @return bool The module does its job: enabled, and not replaced by the core module of the same service
	 */
	public static function serving()
	{
		return isModEnabled('dolitalk') && !isModEnabled('talk');
	}

	/**
	 * @return bool The threads of the cards are on (TALK_THREADS, on by default): the administrator may turn them off,
	 *              for example when the quick events of the cards are enough
	 */
	public static function threadsOn()
	{
		return getDolGlobalInt('TALK_THREADS', 1) > 0;
	}

	/**
	 * Conditions 1 to 4 for a user
	 *
	 * @param User|null $user User
	 * @param string    $what One of RIGHTS ('messaging', 'threads', ...)
	 * @return bool
	 */
	public static function can($user, $what)
	{
		if ((defined('NOLOGIN') && !self::$deviceDoor) || !self::serving() || !($user instanceof User) || empty($user->id) || !isset(self::RIGHTS[$what])) {
			return false;
		}
		if (!empty($user->socid) || (int) $user->statut !== 1) {
			return false;
		}
		if ($what === 'threads' && !self::threadsOn()) {
			return false;
		}
		list($perms, $subperms) = self::RIGHTS[$what];

		return (bool) $user->hasRight('dolitalk', $perms, $subperms);
	}

	/**
	 * Among some users, those who meet the conditions 2 to 4 now (internal, active, right), in the entity: read from
	 * the tables of rights, without loading each user
	 *
	 * @param DoliDB $db      Database handler
	 * @param int[]  $userIds Users
	 * @param string $what    One of RIGHTS
	 * @return int[]
	 */
	public static function allowedUsers($db, array $userIds, $what)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
		if (!$ids || !isset(self::RIGHTS[$what]) || ($what === 'threads' && !self::threadsOn())) {
			return array();
		}
		$rows = $db->getRows("SELECT u.rowid FROM ".$db->prefix()."user as u WHERE u.rowid IN (".implode(',', $ids).") AND ".self::rightSql($db, $what)." LIMIT 10000");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[] = (int) $r->rowid;
		}

		return $out;
	}

	/**
	 * SQL condition: the user u has the right « what » in the current entity, directly or by one of his groups
	 *
	 * @param DoliDB $db   Database handler
	 * @param string $what One of RIGHTS
	 * @return string
	 */
	protected static function rightSql($db, $what)
	{
		global $conf;

		$p = $db->prefix();
		$entity = (int) $conf->entity;
		$right = "SELECT rd.id FROM ".$p."rights_def as rd WHERE rd.module = 'dolitalk' AND rd.perms = '".$db->escape(self::RIGHTS[$what][0])."' AND rd.subperms = '".$db->escape(self::RIGHTS[$what][1])."' AND rd.entity IN (0, ".$entity.")";

		return "u.statut = 1 AND (u.fk_soc IS NULL OR u.fk_soc = 0) AND (EXISTS (SELECT 1 FROM ".$p."user_rights as ur WHERE ur.fk_user = u.rowid AND ur.entity = ".$entity." AND ur.fk_id IN (".$right.")) OR EXISTS (SELECT 1 FROM ".$p."usergroup_user as ugu INNER JOIN ".$p."usergroup_rights as ugr ON ugr.fk_usergroup = ugu.fk_usergroup WHERE ugu.fk_user = u.rowid AND ugu.entity = ".$entity." AND ugr.entity = ".$entity." AND ugr.fk_id IN (".$right.")))";
	}

	/**
	 * Directory of the tab « Colleagues »: the users who may receive a message now (internal, active, right to use the
	 * messaging in this entity), the user himself left out
	 *
	 * @param DoliDB $db     Database handler
	 * @param User   $user   User who looks
	 * @param string $search Part of the first name, last name, login or job ('' for all)
	 * @param int    $limit  Users at most
	 * @return array<int,object> Rows rowid, firstname, lastname, login, job, photo, gender, email, statut
	 */
	public static function directory($db, User $user, $search = '', $limit = 50)
	{
		$where = self::rightSql($db, 'messaging')." AND u.rowid <> ".((int) $user->id);
		$search = trim((string) $search);
		if ($search !== '') {
			foreach (preg_split('/\s+/', $search) as $word) {
				$w = $db->escape($db->escapeforlike($word));
				$where .= " AND (u.firstname LIKE '%".$w."%' OR u.lastname LIKE '%".$w."%' OR u.login LIKE '%".$w."%' OR u.job LIKE '%".$w."%')";
			}
		}
		$rows = $db->getRows("SELECT u.rowid, u.firstname, u.lastname, u.login, u.job, u.photo, u.gender, u.email, u.statut FROM ".$db->prefix()."user as u WHERE ".$where
			." ORDER BY u.firstname, u.lastname, u.login LIMIT ".max(1, min(200, (int) $limit)));

		return is_array($rows) ? $rows : array();
	}

	/**
	 * One colleague of the directory (same filter as directory()): a user who may use the messaging, not himself
	 *
	 * @param DoliDB $db   Database handler
	 * @param User   $user User asking
	 * @param int    $id   Colleague
	 * @return object|null Row (rowid, firstname, lastname, login, job, photo, gender, email, statut), null when not one
	 */
	public static function colleague($db, User $user, $id)
	{
		$id = (int) $id;
		if ($id <= 0 || $id === (int) $user->id) {
			return null;
		}
		$row = $db->getRow("SELECT u.rowid, u.firstname, u.lastname, u.login, u.job, u.photo, u.gender, u.email, u.statut FROM ".$db->prefix()."user as u WHERE "
			.self::rightSql($db, 'messaging')." AND u.rowid = ".$id);

		return is_object($row) ? $row : null;
	}

	// ---------- Thread of a card ----------

	/**
	 * Key given by a card to its panel: proves the user could open this object (its card checked his rights)
	 *
	 * @param User   $user    User
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @param int    $time    Time the key was made
	 * @return string         Key "time.hash"
	 */
	public static function threadKey(User $user, $element, $id, $time)
	{
		global $conf;

		$data = implode('|', array((int) $user->id, (int) $conf->entity, (string) $element, (int) $id, (int) $time));
		$secret = 'dolibarr-talk-thread|'.(string) (!empty($conf->file->instance_unique_id) ? $conf->file->instance_unique_id : DOL_DOCUMENT_ROOT);

		return ((int) $time).'.'.hash_hmac('sha256', $data, $secret);
	}

	/**
	 * Check a key made by threadKey()
	 *
	 * @param User   $user    User
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @param string $key     Key sent by the panel
	 * @param int    $now     Time (tests)
	 * @return int            1 valid, 0 expired (load the card again), -1 invalid
	 */
	public static function checkThreadKey(User $user, $element, $id, $key, $now = 0)
	{
		$now = $now ?: dol_now();
		if (!is_string($key) || !preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $key, $m)) {
			return -1;
		}
		if (!hash_equals(self::threadKey($user, $element, $id, (int) $m[1]), $key)) {
			return -1;
		}
		if ((int) $m[1] < $now - self::KEY_LIFE || (int) $m[1] > $now + 300) {
			return 0;
		}

		return 1;
	}

	/**
	 * The user may read this object now (audit DTALK-002):
	 * - common objects (OBJECT_CHECKS): the check of their card, without leaving the page;
	 * - other objects: the module of the object answers the hook dolitalkCanReadObject when it knows;
	 * - else a proof: he opened its card with a valid key less than PROOF_DAYS days ago ($proof).
	 *
	 * @param User   $user    User
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @param int    $proof   Last time he opened its card with a valid key (now when the key was just checked), 0: never
	 * @return bool
	 */
	public static function canReadObject(User $user, $element, $id, $proof = 0)
	{
		if ((int) $id <= 0 || !preg_match('/^[a-z0-9_]{1,64}$/', (string) $element)) {
			return false;
		}
		if (isset(self::OBJECT_CHECKS[$element])) {
			list($features, $tableandshare, $feature2, $keyfield, $select) = self::OBJECT_CHECKS[$element];

			return (bool) restrictedArea($user, $features, (int) $id, $tableandshare, $feature2, $keyfield, $select, 0, 1);
		}
		$answer = self::hookReadable($user, (string) $element, (int) $id);
		if ($answer !== null) {
			return $answer;
		}

		return (int) $proof > 0 && (int) $proof >= dol_now() - self::proofDays() * 86400;
	}

	/**
	 * @return int Days of the proof of the objects out of the common list (TALK_THREAD_PROOF_DAYS, 7)
	 */
	public static function proofDays()
	{
		return max(1, getDolGlobalInt('TALK_THREAD_PROOF_DAYS', self::PROOF_DAYS));
	}

	/**
	 * Answer of the modules to the hook dolitalkCanReadObject (context « dolitalk »): a module that knows its object
	 * sets $this->results['readable'] = true or false; several answers: false wins. Never for a trusted device (no
	 * code of another module runs with its user, audit RLTM-008).
	 *
	 * @param User   $user    User
	 * @param string $element Element of the object (« module_element » for the objects of a module)
	 * @param int    $id      Id of the object
	 * @return bool|null      Null when no module answered
	 */
	protected static function hookReadable(User $user, $element, $id)
	{
		global $hookmanager;

		if (self::$deviceDoor || !is_object($hookmanager)) {
			return null;
		}
		$k = ((int) $user->id).'|'.$element.'|'.((int) $id);
		if (!array_key_exists($k, self::$hookAnswers)) {
			$hookmanager->initHooks(array('dolitalk'));
			$parameters = array('element' => $element, 'id' => (int) $id, 'user' => $user);
			$action = '';
			$object = null;
			$hookmanager->resArray = array();
			$hookmanager->executeHooks('dolitalkCanReadObject', $parameters, $object, $action);
			$answer = isset($hookmanager->resArray['readable']) ? $hookmanager->resArray['readable'] : null;
			if (is_array($answer)) {
				// Several modules answered: each one must allow
				$answer = !in_array(false, array_map('boolval', $answer), true);
			}
			self::$hookAnswers[$k] = $answer === null ? null : (bool) $answer;
		}

		return self::$hookAnswers[$k];
	}

	/**
	 * Forget the answers of the hook (tests, rights changed in the same request)
	 *
	 * @return void
	 */
	public static function resetHookAnswers()
	{
		self::$hookAnswers = array();
	}

	/**
	 * All the checks of a call on the thread of a card
	 *
	 * @param User   $user    User
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @param string $key     Key of the card
	 * @return string         '' if allowed, else the reason: forbidden, expired, object
	 */
	public static function threadDenied(User $user, $element, $id, $key)
	{
		if (!self::can($user, 'threads')) {
			return 'forbidden';
		}
		$k = self::checkThreadKey($user, $element, $id, $key);
		if ($k < 0) {
			return 'forbidden';
		}
		if ($k === 0) {
			return 'expired';
		}

		// The key was just checked: it is the proof, unless the module of the object says no
		return self::canReadObject($user, $element, $id, dol_now()) ? '' : 'object';
	}
}
