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
 * \file    ajax/thread.php
 * \ingroup dolitalk
 * \brief   Thread of a card: read, write, change, remove, mark as read
 *
 * Every call: logged-in internal active user with the right of the threads, key of the card for this object and
 * this user, right to read the object (common objects). The conversation is found from the object, never taken from
 * the browser.
 *
 * GET  action=token                              current CSRF token (after another tab renewed it)
 * GET  action=open&element=&id=&key=             last messages, read state
 * GET  action=list&element=&id=&key=&before=|after=|msg=
 * POST action=post&element=&id=&key=&text=&token=
 * POST action=change&...&msg=&text=&token=       his own message
 * POST action=erase&...&msg=&token=              his own message
 * POST action=read&...&msg=&token=               read up to this message
 *
 * Names of the actions: never create, update, set, delete (restrictedArea() would check the rights to write the object).
 */

if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOREDIRECTBYMAINTOLOGIN')) {
	define('NOREDIRECTBYMAINTOLOGIN', '1');
}
// The CSRF check of main.inc.php answers with an HTML page: the token is checked below, with a JSON answer
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
// A message is plain text, stored as typed and escaped when shown: a colleague may write « <script> » about a bug
if (!defined('NOSCANPOSTFORINJECTION')) {
	define('NOSCANPOSTFORINJECTION', '1');
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

$res = 0;
if (!empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
if (!$res && file_exists(__DIR__."/../../main.inc.php")) {
	$res = @include __DIR__."/../../main.inc.php";
}
if (!$res && file_exists(__DIR__."/../../../main.inc.php")) {
	$res = @include __DIR__."/../../../main.inc.php";
}
if ($res === 'ERROR_NOT_LOGGED') {
	http_response_code(401);
	print json_encode(array('error' => 'session_expired'));
	exit;
}
if (!$res) {
	http_response_code(500);
	print json_encode(array('error' => 'setup'));
	exit;
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

require_once __DIR__.'/../class/dolitalkmessage.class.php';

/**
 * @param array<string,mixed> $data Answer
 * @param int                 $code HTTP code
 * @return never
 */
function dolitalkReply($data, $code = 200)
{
	global $db;

	http_response_code($code);
	print json_encode($data);
	if (is_object($db)) {
		$db->close();
	}
	exit;
}

$langs->loadLangs(array('dolitalk@dolitalk'));
$action = GETPOST('action', 'aZ09');

if (empty($user->id)) {
	dolitalkReply(array('error' => 'session_expired'), 401);
}
if ($action === 'token') {
	if (!DoliTalkAccess::can($user, 'threads') && !DoliTalkAccess::can($user, 'messaging')) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	dolitalkReply(array('token' => currentToken()));
}

$write = in_array($action, array('post', 'change', 'erase', 'read'), true);
if ($write) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		dolitalkReply(array('error' => 'post_required'), 405);
	}
	$token = (string) GETPOST('token', 'alphanohtml');
	if ($token === '' || !hash_equals((string) currentToken(), $token)) {
		// The page asks the current token (action=token) and sends again
		dolitalkReply(array('error' => 'bad_token'), 403);
	}
}
// Nothing is written in the session: let it go (PHP runs the calls of one session one after the other)
if (session_status() === PHP_SESSION_ACTIVE) {
	session_write_close();
}

$element = (string) GETPOST('element', 'aZ09');
$objectId = GETPOSTINT('id');
$key = (string) GETPOST('key', 'alphanohtml');
$denied = DoliTalkAccess::threadDenied($user, $element, $objectId, $key);
if ($denied !== '') {
	dolitalkReply(array('error' => $denied), $denied === 'expired' ? 409 : ($denied === 'object' ? 404 : 403));
}

$conv = new DoliTalkConversation($db);
$msg = new DoliTalkMessage($db);
$thread = $conv->findThread($element, $objectId);

switch ($action) {
	case 'open':
	case 'list':
		if (!$thread) {
			dolitalkReply(array('conversation' => 0, 'messages' => array(), 'more' => false, 'authors' => new stdClass(), 'lastRead' => 0, 'unread' => 0, 'member' => false));
		}
		$list = $msg->listing((int) $thread->rowid, GETPOSTINT('before'), GETPOSTINT('after'), GETPOSTINT('msg'));
		$member = $conv->member((int) $thread->rowid, (int) $user->id);
		dolitalkReply(array(
			'conversation' => (int) $thread->rowid,
			'messages' => $list['messages'],
			'more' => $list['more'],
			'authors' => (object) $msg->authors($list['messages']),
			'lastRead' => $member ? (int) $member->fk_last_read : 0,
			'unread' => $conv->unreadCount((int) $thread->rowid, (int) $user->id),
			// A member receives the events of the thread; the others follow its unread count by polling
			'member' => $member && $member->date_left === null,
		));
		// no break
	case 'post':
		$cid = $conv->threadFor($user, $element, $objectId);
		if ($cid < 0) {
			dolitalkReply(array('error' => 'sql'), 500);
		}
		$thread = $conv->findThread($element, $objectId);
		$mid = $msg->post($user, $thread, GETPOST('text', 'none'));
		if ($mid < 0) {
			dolitalkReply(array('error' => $msg->error), $msg->error === 'rate' ? 429 : 400);
		}
		$list = $msg->listing((int) $thread->rowid, 0, 0, $mid);
		dolitalkReply(array('conversation' => (int) $thread->rowid, 'messages' => $list['messages'], 'authors' => (object) $msg->authors($list['messages']), 'lastRead' => $mid));
		// no break
	case 'change':
	case 'erase':
		if (!$thread) {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		$mid = GETPOSTINT('msg');
		$r = $action === 'change' ? $msg->change($user, $thread, $mid, GETPOST('text', 'none')) : $msg->erase($user, $thread, $mid);
		if ($r < 0) {
			dolitalkReply(array('error' => $msg->error), $msg->error === 'not_found' ? 404 : ($msg->error === 'not_yours' ? 403 : 400));
		}
		$list = $msg->listing((int) $thread->rowid, 0, 0, $mid);
		dolitalkReply(array('messages' => $list['messages']));
		// no break
	case 'read':
		if (!$thread) {
			dolitalkReply(array('lastRead' => 0, 'unread' => 0));
		}
		$before = $conv->member((int) $thread->rowid, (int) $user->id);
		$last = $conv->markRead((int) $thread->rowid, (int) $user->id, GETPOSTINT('msg'));
		if ($last > 0 && (!$before || (int) $before->fk_last_read !== $last)) {
			$msg->ring($thread, 'read', array('c' => (int) $thread->rowid, 'u' => (int) $user->id, 'm' => $last), $user);
		}
		dolitalkReply(array('lastRead' => $last, 'unread' => $conv->unreadCount((int) $thread->rowid, (int) $user->id)));
		// no break
	default:
		dolitalkReply(array('error' => 'unknown_action'), 400);
}
