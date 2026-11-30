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
 * \file    class/dolitalkrefs.class.php
 * \ingroup dolitalk
 * \brief   References of objects written in the messages (#PR2611-0042) and addresses of the cards
 */

require_once __DIR__.'/dolitalkaccess.class.php';

/**
 * A message is plain text: « #PR2611-0042 » stays as typed. When the messages are read, the references are looked for
 * in the common objects of Dolibarr, and the reader gets for each one:
 * - the address of its card, when he may read it (the check of its card, DoliTalkAccess::canReadObject());
 * - nothing clickable when he may not (the text stays as typed);
 * - nothing when no object has this reference.
 * Addresses are built here (never HTML of Dolibarr sent to the browser).
 */
class DoliTalkRefs
{
	/**
	 * Objects found by their reference: element => array(table, column of the reference, element of getEntity(),
	 * card, parameter of the id, modules of which one must be on)
	 */
	const BY_REF = array(
		'propal' => array('propal', 'ref', 'propal', '/comm/propal/card.php', 'id', array('propal')),
		'commande' => array('commande', 'ref', 'commande', '/commande/card.php', 'id', array('commande')),
		'facture' => array('facture', 'ref', 'invoice', '/compta/facture/card.php', 'facid', array('facture')),
		'order_supplier' => array('commande_fournisseur', 'ref', 'supplier_order', '/fourn/commande/card.php', 'id', array('fournisseur', 'supplier_order')),
		'invoice_supplier' => array('facture_fourn', 'ref', 'supplier_invoice', '/fourn/facture/card.php', 'facid', array('fournisseur', 'supplier_invoice')),
		'supplier_proposal' => array('supplier_proposal', 'ref', 'supplier_proposal', '/supplier_proposal/card.php', 'id', array('supplier_proposal')),
		'shipping' => array('expedition', 'ref', 'expedition', '/expedition/card.php', 'id', array('expedition')),
		'fichinter' => array('fichinter', 'ref', 'intervention', '/fichinter/card.php', 'id', array('ficheinter')),
		'contrat' => array('contrat', 'ref', 'contract', '/contrat/card.php', 'id', array('contrat', 'contract')),
		'project' => array('projet', 'ref', 'project', '/projet/card.php', 'id', array('projet', 'project')),
		'ticket' => array('ticket', 'ref', 'ticket', '/ticket/card.php', 'id', array('ticket')),
		'product' => array('product', 'ref', 'product', '/product/card.php', 'id', array('product', 'service')),
	);

	/** Cards of the threads that are not found by a reference: element => array(table, column of the name, card, parameter) */
	const OTHER_CARDS = array(
		'societe' => array('societe', 'nom', '/societe/card.php', 'socid'),
		'contact' => array('socpeople', 'lastname', '/contact/card.php', 'id'),
	);

	/** References looked for in one call at most */
	const MAX_REFS = 30;

	/** A reference: « # » at the start or after a space or a punctuation, letters, digits, - _ / . inside */
	const RE = '/(?<![\p{L}\p{N}_&#\/])#([\p{L}\p{N}][\p{L}\p{N}_\-\/\.]{0,62}[\p{L}\p{N}])/u';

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
	 * @param string $text Text of a message
	 * @return string[]    References written in it, without the « # »
	 */
	public static function find($text)
	{
		if (!is_string($text) || strpos($text, '#') === false || !preg_match_all(self::RE, $text, $m)) {
			return array();
		}

		return array_values(array_unique($m[1]));
	}

	/**
	 * @param string[] $modules Names of modules
	 * @return bool             One of them is on
	 */
	protected static function anyEnabled(array $modules)
	{
		foreach ($modules as $mod) {
			if (isModEnabled($mod)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $path  Card from the root of Dolibarr
	 * @param string $param Parameter of the id
	 * @param int    $id    Id
	 * @return string       Address of the card
	 */
	protected static function url($path, $param, $id)
	{
		return DOL_URL_ROOT.$path.'?'.$param.'='.((int) $id);
	}

	/**
	 * What a reader gets for the references written in some messages
	 *
	 * @param User     $user Reader
	 * @param string[] $refs References (without « # »)
	 * @return array<string,array{e:string,url?:string}> Reference => element of the object, and the address of its card
	 *                                                   when he may read it; references of no object left out
	 */
	public function resolve(User $user, array $refs)
	{
		$refs = array_slice(array_values(array_unique(array_filter(array_map('strval', $refs)))), 0, self::MAX_REFS);
		$out = array();
		if (!$refs) {
			return $out;
		}
		$p = $this->db->prefix();
		$in = array();
		foreach ($refs as $r) {
			$in[] = "'".$this->db->escape($r)."'";
		}
		foreach (self::BY_REF as $element => $def) {
			list($table, $col, $entityElement, $path, $param, $modules) = $def;
			if (!self::anyEnabled($modules)) {
				continue;
			}
			$left = array();
			foreach ($in as $i => $quoted) {
				if (!isset($out[$refs[$i]])) {
					$left[] = $quoted;
				}
			}
			if (!$left) {
				break;
			}
			$rows = $this->db->getRows("SELECT rowid, ".$col." AS ref FROM ".$p.$table." WHERE ".$col." IN (".implode(',', $left).") AND entity IN (".getEntity($entityElement).") LIMIT ".self::MAX_REFS);
			foreach (is_array($rows) ? $rows : array() as $row) {
				$ref = (string) $row->ref;
				// The same reference in two kinds of objects: the first kind of the list wins
				if (isset($out[$ref]) || !in_array($ref, $refs, true)) {
					continue;
				}
				$out[$ref] = array('e' => $element);
				if (DoliTalkAccess::canReadObject($user, $element, (int) $row->rowid)) {
					$out[$ref]['url'] = self::url($path, $param, (int) $row->rowid);
				}
			}
		}

		return $out;
	}

	/**
	 * Name and address of the card of a thread (for the list of the conversations)
	 *
	 * @param string $element Element of the object
	 * @param int    $id      Id of the object
	 * @return array{label:string,url:string} url '' when the card is not known here (object of an external module)
	 */
	public function card($element, $id)
	{
		$p = $this->db->prefix();
		if (isset(self::BY_REF[$element])) {
			list($table, $col, , $path, $param) = self::BY_REF[$element];
		} elseif (isset(self::OTHER_CARDS[$element])) {
			list($table, $col, $path, $param) = self::OTHER_CARDS[$element];
		} else {
			return array('label' => $element.' '.((int) $id), 'url' => '');
		}
		$select = $element === 'contact' ? "TRIM(CONCAT(COALESCE(firstname, ''), ' ', COALESCE(lastname, '')))" : $col;
		$row = $this->db->getRow("SELECT ".$select." AS label FROM ".$p.$table." WHERE rowid = ".((int) $id));

		return array('label' => is_object($row) ? (string) $row->label : $element.' '.((int) $id), 'url' => self::url($path, $param, (int) $id));
	}
}
