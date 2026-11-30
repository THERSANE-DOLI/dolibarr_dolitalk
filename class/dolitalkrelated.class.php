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
 * \file    class/dolitalkrelated.class.php
 * \ingroup dolitalk
 * \brief   Threads of the objects linked to a card (« fils liés », decided by John 2026-11-30)
 */

require_once __DIR__.'/dolitalkconversation.class.php';
require_once __DIR__.'/dolitalkrefs.class.php';

/**
 * Beside the thread of a card, the threads of the cards around it, to go from one to the other without leaving the
 * panel (John, 2026-11-30: linked objects, third party and project, not every object of the customer):
 * - the objects linked to it in Dolibarr (llx_element_element, both ways): the proposal of an order, its invoices,
 *   its shipments...;
 * - its third party and its project;
 * - on the card of a third party or of a project: the objects of that third party or project.
 * Only the threads that have messages, only the common objects whose reading can be checked
 * (DoliTalkAccess::OBJECT_CHECKS), and each one checked with the rights of the user (DoliTalkAccess::canReadObject(),
 * as its card does). Each one gets a key signed for the user, the same proof as the key given by a card.
 */
class DoliTalkRelated
{
	/** Threads listed at most */
	const LIMIT = 30;

	/**
	 * Third party and project of the common objects: element => array(table, column of the third party, column of
	 * the project), null when the object has none
	 */
	const PARENTS = array(
		'propal' => array('propal', 'fk_soc', 'fk_projet'),
		'commande' => array('commande', 'fk_soc', 'fk_projet'),
		'facture' => array('facture', 'fk_soc', 'fk_projet'),
		'order_supplier' => array('commande_fournisseur', 'fk_soc', 'fk_projet'),
		'invoice_supplier' => array('facture_fourn', 'fk_soc', 'fk_projet'),
		'supplier_proposal' => array('supplier_proposal', 'fk_soc', 'fk_projet'),
		'shipping' => array('expedition', 'fk_soc', null),
		'fichinter' => array('fichinter', 'fk_soc', 'fk_projet'),
		'contrat' => array('contrat', 'fk_soc', 'fk_projet'),
		'ticket' => array('ticket', 'fk_soc', 'fk_project'),
		'project' => array('projet', 'fk_soc', null),
		'contact' => array('socpeople', 'fk_soc', null),
	);

	/** @var DoliDB */
	protected $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Objects around a card (not checked yet)
	 *
	 * @param string $element Element of the card
	 * @param int    $id      Id of the card
	 * @return array<string,array{0:string,1:int}> « element_id » => array(element, id)
	 */
	public function around($element, $id)
	{
		$p = $this->db->prefix();
		$out = array();
		$add = function ($el, $oid) use (&$out, $element, $id) {
			$el = (string) $el;
			$oid = (int) $oid;
			if ($oid > 0 && isset(DoliTalkAccess::OBJECT_CHECKS[$el]) && !($el === $element && $oid === (int) $id)) {
				$out[$el.'_'.$oid] = array($el, $oid);
			}
		};
		// Links of Dolibarr, both ways
		$rows = $this->db->getRows("SELECT fk_source, sourcetype, fk_target, targettype FROM ".$p."element_element"
			." WHERE (fk_source = ".((int) $id)." AND sourcetype = '".$this->db->escape($element)."') OR (fk_target = ".((int) $id)." AND targettype = '".$this->db->escape($element)."') LIMIT 200");
		foreach (is_array($rows) ? $rows : array() as $r) {
			if ((int) $r->fk_source === (int) $id && $r->sourcetype === $element) {
				$add($r->targettype, $r->fk_target);
			} else {
				$add($r->sourcetype, $r->fk_source);
			}
		}
		// Its third party and its project
		if (isset(self::PARENTS[$element])) {
			list($table, $soc, $proj) = self::PARENTS[$element];
			$cols = array_filter(array($soc, $proj));
			$row = $this->db->getRow("SELECT ".implode(', ', $cols)." FROM ".$p.$table." WHERE rowid = ".((int) $id));
			if (is_object($row)) {
				if ($soc && !empty($row->$soc)) {
					$add('societe', $row->$soc);
				}
				if ($proj && !empty($row->$proj)) {
					$add('project', $row->$proj);
				}
			}
		}
		// The card of a third party or of a project: the objects of it that have a thread
		if ($element === 'societe' || $element === 'project') {
			foreach (self::PARENTS as $el => $def) {
				list($table, $soc, $proj) = $def;
				$col = $element === 'societe' ? $soc : $proj;
				if (!$col || ($el === 'project' && $element === 'project') || !self::moduleOn($el)) {
					continue;
				}
				$rows = $this->db->getRows("SELECT o.rowid FROM ".$p.$table." as o INNER JOIN ".$p."talk_conversation as c ON c.type = 'object' AND c.elementtype = '".$this->db->escape($el)."' AND c.fk_element = o.rowid AND c.fk_last_message > 0"
					." WHERE o.".$col." = ".((int) $id)." ORDER BY c.fk_last_message DESC LIMIT ".self::LIMIT);
				foreach (is_array($rows) ? $rows : array() as $r) {
					$add($el, $r->rowid);
				}
			}
		}

		return $out;
	}

	/**
	 * @param string $element Element
	 * @return bool           Its module is on (its table exists)
	 */
	protected static function moduleOn($element)
	{
		if (!isset(DoliTalkRefs::BY_REF[$element])) {
			return isModEnabled('societe');
		}
		foreach (DoliTalkRefs::BY_REF[$element][5] as $mod) {
			if (isModEnabled($mod)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Threads around a card that the user may read, with their key
	 *
	 * @param User   $user    User (right of the threads, checked by the caller with the key of the card)
	 * @param string $element Element of the card
	 * @param int    $id      Id of the card
	 * @return array<int,array<string,mixed>> Most recent first: c, element, id, key, label, url, unread, at
	 */
	public function threads(User $user, $element, $id)
	{
		global $conf;

		$objects = $this->around($element, $id);
		if (!$objects) {
			return array();
		}
		$p = $this->db->prefix();
		$or = array();
		foreach ($objects as $o) {
			$or[] = "(c.elementtype = '".$this->db->escape($o[0])."' AND c.fk_element = ".((int) $o[1]).")";
		}
		$rows = $this->db->getRows("SELECT c.rowid, c.elementtype, c.fk_element, c.fk_last_message, lm.datec AS last_date FROM ".$p."talk_conversation as c"
			." LEFT JOIN ".$p."talk_message as lm ON lm.rowid = c.fk_last_message"
			." WHERE c.entity = ".((int) $conf->entity)." AND c.type = 'object' AND c.fk_last_message > 0 AND (".implode(' OR ', $or).")"
			." ORDER BY c.fk_last_message DESC LIMIT ".(self::LIMIT * 2));
		$conv = new DoliTalkConversation($this->db);
		$refs = new DoliTalkRefs($this->db);
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			// As its card would: the user may read this object now
			if (!DoliTalkAccess::canReadObject($user, (string) $r->elementtype, (int) $r->fk_element)) {
				continue;
			}
			$card = $refs->card((string) $r->elementtype, (int) $r->fk_element);
			$out[] = array(
				'c' => (int) $r->rowid,
				'element' => (string) $r->elementtype,
				'id' => (int) $r->fk_element,
				'key' => DoliTalkAccess::threadKey($user, (string) $r->elementtype, (int) $r->fk_element, dol_now()),
				'label' => $card['label'],
				'url' => $card['url'],
				'unread' => $conv->unreadCount((int) $r->rowid, (int) $user->id),
				'at' => (int) $this->db->jdate($r->last_date),
			);
			if (count($out) >= self::LIMIT) {
				break;
			}
		}

		return $out;
	}
}
