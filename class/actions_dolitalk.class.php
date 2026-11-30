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
 * \file    class/actions_dolitalk.class.php
 * \ingroup dolitalk
 * \brief   Hooks of DoliTalk
 */

require_once __DIR__.'/dolitalkaccess.class.php';

/**
 * Hooks of DoliTalk: the thread of the card (T1). The bubble on every page comes with T2.
 */
class ActionsDoliTalk
{
	/** @var DoliDB */
	public $db;

	/** @var string */
	public $error = '';

	/** @var string[] */
	public $errors = array();

	/** @var mixed[] */
	public $results = array();

	/** @var string */
	public $resprints = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Element of an object for its thread: the element of the common objects, « module_element » for the others (two
	 * modules may name their objects the same)
	 *
	 * @param CommonObject $object Object
	 * @return string              '' when it has none usable
	 */
	public static function threadElement($object)
	{
		$element = (string) $object->element;
		if (!isset(DoliTalkAccess::OBJECT_CHECKS[$element]) && !empty($object->module) && strpos($element, $object->module.'_') !== 0 && $object->module !== $element) {
			$element = $object->module.'_'.$element;
		}
		$element = strtolower($element);

		return preg_match('/^[a-z0-9_]{1,64}$/', $element) ? $element : '';
	}

	/**
	 * Card of an object: its thread, when the user has the right of the threads. The card has checked his rights on
	 * the object to show it: it gives the panel a key signed for him and this object.
	 *
	 * @param array<string,mixed> $parameters  Hook parameters
	 * @param CommonObject|null   $object      Object of the card
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int                             0
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		static $done = false;
		if ($done || !is_object($object) || empty($object->id) || empty($object->element) || !DoliTalkAccess::can($user, 'threads')) {
			return 0;
		}
		// Not in a printed view nor in a popup
		if (GETPOST('optioncss', 'aZ09') === 'print' || GETPOSTINT('dol_hide_topmenu') || GETPOSTINT('dol_openinpopup')) {
			return 0;
		}
		if ((int) DOL_VERSION < 24 && !isModEnabled('backportdolcontext')) {
			return 0;
		}
		$element = self::threadElement($object);
		if ($element === '') {
			return 0;
		}
		$done = true;

		require_once __DIR__.'/../lib/dolitalk.lib.php';
		$langFile = dol_buildpath('/dolitalk/langs/'.$langs->getDefaultLang().'/dolitalk.lang', 0);
		$vars = array(
			'talk.userId' => (int) $user->id,
			'talk.entity' => (int) $conf->entity,
			'talk.ajaxThread' => dol_buildpath('/dolitalk/ajax/thread.php', 1),
			'talk.token' => currentToken(),
			'talk.realtime' => dolitalkRealtimeActive() ? 1 : 0,
			'talk.maxLength' => 4000,
			'talk.langStamp' => '0.1.0-'.((int) @filemtime($langFile)),
			'talk.thread.element' => $element,
			'talk.thread.id' => (int) $object->id,
			'talk.thread.key' => DoliTalkAccess::threadKey($user, $element, (int) $object->id, dol_now()),
		);
		$js = dol_buildpath('/dolitalk/js/dolitalk.js', 0);
		// Printed here: the card does not print the output of this hook in every version
		print '<script nonce="'.getNonce().'">Dolibarr.setContextVars('.json_encode($vars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>'."\n";
		print '<script nonce="'.getNonce().'" src="'.dol_buildpath('/dolitalk/js/dolitalk.js', 1).'?v='.((int) @filemtime($js)).'"></script>'."\n";

		return 0;
	}
}
