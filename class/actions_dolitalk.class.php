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
 * Hooks of DoliTalk: the bubble on every internal page (top bar), the thread of the card.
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
	 * Top bar of the internal pages: loads the bubble, without showing anything in the bar. Dolibarr calls this hook
	 * only when the top bar is really shown: public pages, popups and printed views never get the bubble.
	 *
	 * @param array<string,mixed> $parameters  Hook parameters
	 * @param CommonObject|null   $object      Object
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int                             0
	 */
	public function printTopRightMenu($parameters, &$object, &$action, $hookmanager)
	{
		global $conf, $langs, $user;

		static $done = false;
		$messaging = DoliTalkAccess::can($user, 'messaging');
		$threads = DoliTalkAccess::can($user, 'threads');
		if ($done || (!$messaging && !$threads)) {
			return 0;
		}
		if (GETPOST('optioncss', 'aZ09') === 'print' || GETPOSTINT('dol_hide_topmenu') || GETPOSTINT('dol_openinpopup')) {
			return 0;
		}
		if ((int) DOL_VERSION < 24 && !isModEnabled('backportdolcontext')) {
			return 0;
		}
		$done = true;

		$this->resprints = self::clientScripts($this->db, $user, $messaging, $threads);

		return 0;
	}

	/**
	 * DoliTalk in the application of the module Inbox (its own page, without the theme of Dolibarr): a space beside the
	 * mail, with its icon above the switch of the theme. Only with the messaging, and when the user did not take it away
	 * (TALK_INBOX).
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject|null   $object     Object
	 * @param string              $action     Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int                            0
	 */
	public function addInboxHtmlHeader($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		static $done = false;
		if ($done || !DoliTalkAccess::can($user, 'messaging')) {
			return 0;
		}
		require_once __DIR__.'/dolitalkprefs.class.php';
		$prefs = DoliTalkPrefs::read($user);
		if (empty($prefs['inbox']['on'])) {
			return 0;
		}
		$done = true;
		// The page of Inbox does not load the theme of Dolibarr: its icons (Font Awesome) are brought here
		$fa = '/theme/common/fontawesome-5/css/all.min.css';
		$this->resprints = (is_file(DOL_DOCUMENT_ROOT.$fa) ? '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.$fa.'?v='.urlencode(DOL_VERSION).'">'."\n" : '')
			.self::clientScripts($this->db, $user, true, DoliTalkAccess::can($user, 'threads'), array('talk.embed' => 'inbox'));

		return 0;
	}

	/**
	 * Context variables and script of the bubble, for a page of Dolibarr (hook) or the application page (app.php)
	 *
	 * @param DoliDB              $db        Database handler
	 * @param User                $user      User
	 * @param bool                $messaging Right to use the messaging
	 * @param bool                $threads   Right to use the threads of the cards
	 * @param array<string,mixed> $extra     More context variables (talk.app on the application page)
	 * @return string                        HTML
	 */
	public static function clientScripts($db, User $user, $messaging, $threads, array $extra = array())
	{
		global $conf, $langs;

		require_once __DIR__.'/../lib/dolitalk.lib.php';
		require_once __DIR__.'/dolitalkprefs.class.php';
		require_once __DIR__.'/dolitalkpresence.class.php';
		require_once __DIR__.'/dolitalkattach.class.php';
		require_once __DIR__.'/dolitalkcall.class.php';
		$prefs = DoliTalkPrefs::read($user);
		$langFile = dol_buildpath('/dolitalk/langs/'.$langs->getDefaultLang().'/dolitalk.lang', 0);
		$js = dol_buildpath('/dolitalk/js/dolitalk.js', 0);
		$vars = array(
			'talk.userId' => (int) $user->id,
			'talk.entity' => (int) $conf->entity,
			'talk.ajax' => dol_buildpath('/dolitalk/ajax/talk.php', 1),
			'talk.token' => currentToken(),
			'talk.realtime' => dolitalkRealtimeActive() ? 1 : 0,
			'talk.maxLength' => 4000,
			// Files joined to a message: limits of the setup of Dolibarr (0 Kb: sending files is off)
			'talk.uploadMaxKb' => DoliTalkFile::maxKb(),
			'talk.maxFiles' => DoliTalkFile::MAX_FILES,
			'talk.langStamp' => self::version().'-'.((int) @filemtime($langFile)),
			'talk.messaging' => $messaging ? 1 : 0,
			'talk.threads' => $threads ? 1 : 0,
			// Buttons of the groups only: every change is checked again by the server
			'talk.groupsCreate' => $messaging && DoliTalkAccess::can($user, 'groups_create') ? 1 : 0,
			'talk.groupsManage' => $messaging && DoliTalkAccess::can($user, 'groups_manage') ? 1 : 0,
			// The context vars hold strings, numbers and booleans only: objects as JSON
			'talk.place' => json_encode(DoliTalkPrefs::adminPlace()),
			'talk.canMove' => DoliTalkPrefs::canMove() ? 1 : 0,
			'talk.prefs.bubble' => $prefs['bubble'] ? json_encode($prefs['bubble']) : '',
			'talk.prefs.sounds' => json_encode($prefs['sounds']),
			'talk.prefs.panel' => $prefs['panel'] ? json_encode($prefs['panel']) : '',
			'talk.prefs.preview' => json_encode($prefs['preview']),
			'talk.prefs.emoji' => json_encode($prefs['emoji']),
			// DoliTalk in the application of Inbox (0.18.0): its settings only when that module is there
			'talk.prefs.inbox' => json_encode($prefs['inbox']),
			'talk.inboxAvailable' => isModEnabled('inbox') ? 1 : 0,
			// Emojis of the picker, read when it opens the first time
			'talk.emojiData' => dol_buildpath('/dolitalk/js/dolitalk-emoji.json', 1).'?v='.((int) @filemtime(dol_buildpath('/dolitalk/js/dolitalk-emoji.json', 0))),
			'talk.presence' => DoliTalkPresence::shown() ? 1 : 0,
			// His own status (his tab tells the server it is open once started)
			'talk.me' => json_encode((new DoliTalkPresence($db))->states(array((int) $user->id), true)[(int) $user->id]),
			// Installable application (lot T6a): its page, and the QR code to install it on a phone (on by default, Q25)
			'talk.appUrl' => dol_buildpath('/dolitalk/app.php', 1),
			'talk.qrInstall' => getDolGlobalInt('TALK_QR_INSTALL', 1) > 0 ? 1 : 0,
			// Service worker of DoliTalk and its scope (the application, and the notifications of the system: lot T6b)
			'talk.sw' => dol_buildpath('/dolitalk/sw.js', 1),
			'talk.scope' => dol_buildpath('/dolitalk/', 1),
			'talk.webpush' => dolitalkWebPushActive() ? 1 : 0,
			// The QR code of installation pairs the phone as a trusted device (lot RT6b): brick there and on
			'talk.devicePairing' => dolitalkDevicesOn() ? 1 : 0,
			// Calls by a video service plugged in (lot T8): the buttons only when a service is chosen and ready
			'talk.calls' => $messaging && DoliTalkCall::provider() ? 1 : 0,
		) + $extra;

		// The stylesheet again with the date of the file: the one of the module parts has no version, a browser could
		// keep the old one after an update (the later one wins)
		$css = dol_buildpath('/dolitalk/css/dolitalk.css', 0);

		return '<link rel="stylesheet" type="text/css" href="'.dol_buildpath('/dolitalk/css/dolitalk.css', 1).'?v='.((int) @filemtime($css)).'">'."\n"
			.'<script nonce="'.getNonce().'">Dolibarr.setContextVars('.json_encode($vars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>'."\n"
			// Deferred: the card adds its thread later in the page
			.'<script nonce="'.getNonce().'" defer src="'.dol_buildpath('/dolitalk/js/dolitalk.js', 1).'?v='.((int) @filemtime($js)).'"></script>'."\n";
	}

	/**
	 * @return string Version of the module (cache of the translations in the browser)
	 */
	protected static function version()
	{
		static $v = null;
		if ($v === null) {
			$v = '0';
			if (preg_match("/this->version = '([^']+)'/", (string) @file_get_contents(__DIR__.'/../core/modules/modDoliTalk.class.php'), $m)) {
				$v = $m[1];
			}
		}

		return $v;
	}

	/**
	 * Name of the thread of a card: the reference of the object, and its third party when it has one
	 *
	 * @param CommonObject $object Object of the card
	 * @return string              Plain text (escaped when shown)
	 */
	public static function threadLabel($object)
	{
		global $langs;

		if ($object->element === 'societe') {
			return (string) $object->name;
		}
		if ($object->element === 'contact' && method_exists($object, 'getFullName')) {
			return (string) $object->getFullName($langs);
		}
		$parts = array();
		$ref = isset($object->ref) ? trim((string) $object->ref) : '';
		if ($ref !== '') {
			$parts[] = $ref;
		} elseif (!empty($object->label)) {
			$parts[] = (string) $object->label;
		}
		if (!empty($object->thirdparty) && is_object($object->thirdparty) && !empty($object->thirdparty->name)) {
			$parts[] = (string) $object->thirdparty->name;
		}

		return dol_trunc(implode(', ', $parts), 80);
	}

	/**
	 * Card of an object: gives the bubble its thread (tab « This card »), when the user has the right of the threads.
	 * The card has checked his rights on the object to show it: the bubble gets a key signed for him and this object.
	 *
	 * @param array<string,mixed> $parameters  Hook parameters
	 * @param CommonObject|null   $object      Object of the card
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int                             0
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $user;

		static $done = false;
		if ($done || !is_object($object) || empty($object->id) || empty($object->element) || !DoliTalkAccess::can($user, 'threads')) {
			return 0;
		}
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

		$vars = array(
			// Shown as the name of the thread: « PR2611-0042, Bellerive SARL »
			'talk.thread.label' => self::threadLabel($object),
			'talk.thread.element' => $element,
			'talk.thread.id' => (int) $object->id,
			'talk.thread.key' => DoliTalkAccess::threadKey($user, $element, (int) $object->id, dol_now()),
		);
		// Printed here: the card does not print the output of this hook in every version
		print '<script nonce="'.getNonce().'">Dolibarr.setContextVars('.json_encode($vars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>'."\n";

		return 0;
	}
}
