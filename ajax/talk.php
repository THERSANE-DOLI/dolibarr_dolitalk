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
 * \file    ajax/talk.php
 * \ingroup dolitalk
 * \brief   Calls of the bubble: conversations, colleagues, messages, preferences
 *
 * Every call: logged-in internal active user with the right of what he does (DoliTalkAccess). The conversation is
 * never trusted from the browser:
 * - thread of a card: element, id and key of the card; key and right to read the object checked again;
 * - direct conversation or group: c, the user must be a member who did not leave;
 * - first message to a colleague: with (his id), he must be able to receive messages.
 *
 * GET  action=token                                    current CSRF token (after another tab renewed it)
 * GET  action=summary                                  conversations of the tab « Conversations », unread counts
 * GET  action=colleagues&search=                       directory of the tab « Colleagues »
 * GET  action=open|list&<target>[&before=|after=|msg=] messages
 * POST action=post&<target>&text=[&reply=]&token=      write (first message to a colleague: makes the conversation); files
 *                                                      in files[] (multipart), text optional then
 * POST action=call&c=&video=0|1&token=                  start a call (direct conversation or group, lot T8): the message
 * GET  action=related&<thread>                         threads of the objects linked to this card (each one checked)
 * GET  action=calljoin&c=&call=                        address of the room for this user (signed token of the service)
 * POST action=react&<target>&msg=&r=&token=            his reaction to a message (r: like, love, laugh, wow, sad, thanks, '')
 * GET  action=file&<target>&file=[&thumb=1|inline=1]   a file of the conversation (images shown, other files downloaded,
 *                                                      a PDF shown with inline=1)
 * GET  action=files&<target>[&before=]                  files of the conversation, most recent first, by page (0.21.0)
 * GET  action=viewers&<target>&file=                   viewers of other modules for a file (hook dolitalkFileViewers)
 * POST action=change|erase&<target>&msg=[&text=]&token= his own message
 * POST action=read&<target>&msg=&token=                read up to this message
 * POST action=readall&token=                           all his conversations read up to their last message (0.22.0)
 * POST action=mute&c=&on=&token=                       mute a conversation or not
 * POST action=follow&<thread>&on=&token=               follow the thread of a card (list « Conversations ») or not
 * GET  action=mentionable&<target>&search=             users who may be mentioned there
 * POST action=typing&<target>&token=                   « is writing » (mode « Instant » of the real time service)
 * POST action=prefs&name=bubble|sounds|panel&value=&token= preferences of the user (JSON)
 * POST action=alive&active=0|1&pc=0|1&token=               a tab is open (and the user did something): his presence
 * POST action=status&status=&for=&message=&mfor=&token= his status and message (for: minutes, eod, 0 = until changed)
 * GET  action=presence&ids=1,2,3                       status of colleagues (users who may use the messaging)
 * GET  action=profile&u=                              a colleague for the details of a conversation: his job, his mail
 *                                                      and his card with the right to read the users (0.19.0)
 * GET  action=photo&u=&v=                              photo of a user, small size (any user of the entity, like Dolibarr)
 * GET  action=search&q=[&c=]                           messages of his conversations (direct, groups, threads followed),
 *                                                      or of one of them (c, 0.20.0); file names too
 * GET  action=qrcode                                   cells of the QR code of the address of the application (TALK_QR_INSTALL)
 * POST action=pairstart&token=                         QR code of pairing of a phone (session only): id, cells, address
 * GET  action=pairstate&id=                            a phone asked? (session only)
 * POST action=pairanswer&id=&ok=0|1&code=&token=      accept (number shown on the phone) or refuse it (session only)
 * GET  action=devices                                  his trusted devices (current: the one of this call)
 * POST action=devicerevoke&id=&token= | devicerevokeall  disconnect one of his devices, or all of them
 * GET|POST action=wpstate|wpsubscribe|wpunsubscribe|wptest  Web Push of a trusted device (no session for the brick)
 *
 * Trusted device (lot RT6b): with the cookie of a device, the call has no session of Dolibarr; the door of the brick
 * gives the user (lib/device_boot.php, dolitalkDeviceLogin()). Its writes need the same origin and the header
 * X-Talk-Device instead of the CSRF token of a session.
 * GET  action=usergroups                               groups of users a group may follow (right Create groups)
 * GET  action=groupinfo&c=                             name, link, members of a group (member, or right Manage all)
 * GET  action=groupsall                                every group of the entity (right Manage all the groups)
 * POST action=groupnew&label=&users=1,2|usergroup=&token= make a group (right Create groups)
 * POST action=grouprename&c=&label=&token=             rename (administrator of the group or right Manage all)
 * POST action=groupadd&c=&users=1,2&token=             add members (same)
 * POST action=groupremove&c=&u=&token=                 take a member out (same)
 * POST action=grouprole&c=&u=&role=admin|member&token= administrator of the group or not (same)
 * POST action=grouparchive&c=&on=0|1&token=            archive or bring back (same)
 * POST action=groupleave&c=&token=                     leave a group
 * POST action=groupjoin&c=&token=                      join again a group left by himself
 *
 * Names of the actions: never create, update, set, delete (restrictedArea() would check the rights to write the object).
 */

// Trusted device: no login, no session, entity of its cookie (checked by the door after main.inc.php)
require_once __DIR__.'/../lib/device_boot.php';
$dolitalkDevice = dolitalkDeviceBoot();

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
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

if ($dolitalkDevice) {
	require_once __DIR__.'/../lib/dolitalk.lib.php';
	$user = dolitalkDeviceLogin();
	if (!$user) {
		http_response_code(401);
		print json_encode(array('error' => 'device'));
		exit;
	}
}

require_once __DIR__.'/../class/dolitalkmessage.class.php';
require_once __DIR__.'/../class/dolitalkprefs.class.php';
require_once __DIR__.'/../class/dolitalkpresence.class.php';
require_once __DIR__.'/../class/dolitalkgroup.class.php';
require_once __DIR__.'/../class/dolitalksearch.class.php';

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
	// Notifications of the system of a new message: after the answer, the author does not wait for the push services
	if (class_exists('DoliTalkPush') && DoliTalkPush::pending() && is_object($db)) {
		if (function_exists('fastcgi_finish_request')) {
			fastcgi_finish_request();
		}
		ignore_user_abort(true);
		DoliTalkPush::flush($db);
	}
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
$canMessaging = DoliTalkAccess::can($user, 'messaging');
if (!$canMessaging && !DoliTalkAccess::can($user, 'threads')) {
	dolitalkReply(array('error' => 'forbidden'), 403);
}
if ($action === 'token') {
	dolitalkReply(array('token' => $dolitalkDevice ? '' : currentToken()));
}

$write = in_array($action, array('call', 'pairstart', 'pairanswer', 'devicerevoke', 'devicerevokeall', 'wpsubscribe', 'wpunsubscribe', 'wptest', 'post', 'react', 'change', 'erase', 'read', 'readall', 'mute', 'follow', 'typing', 'prefs', 'alive', 'status', 'groupnew', 'grouprename', 'groupadd', 'groupremove', 'grouprole', 'grouparchive', 'groupleave', 'groupjoin'), true);
if ($write) {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		dolitalkReply(array('error' => 'post_required'), 405);
	}
	if ($dolitalkDevice) {
		// No session, no CSRF token: the cookie is SameSite=Strict, and the call must come from a page of this site
		// with the header of DoliTalk (a form of another site cannot add it)
		if (!DoliRealtimeDevice::sameOrigin() || (isset($_SERVER['HTTP_X_TALK_DEVICE']) ? $_SERVER['HTTP_X_TALK_DEVICE'] : '') !== '1') {
			dolitalkReply(array('error' => 'origin'), 403);
		}
	} else {
		$token = (string) GETPOST('token', 'alphanohtml');
		if ($token === '' || !hash_equals((string) currentToken(), $token)) {
			// The page asks the current token (action=token) and sends again
			dolitalkReply(array('error' => 'bad_token'), 403);
		}
	}
}
// Nothing is written in the session: let it go (PHP runs the calls of one session one after the other)
if (session_status() === PHP_SESSION_ACTIVE) {
	session_write_close();
}

$conv = new DoliTalkConversation($db);
$msg = new DoliTalkMessage($db);

// ---------- Calls without a conversation ----------

$presence = new DoliTalkPresence($db);

/**
 * Status of some colleagues, only those who may use the messaging (the others are never told about)
 *
 * @param int[] $ids Users
 * @return array<int,array<string,mixed>>|stdClass
 */
function dolitalkPresenceOf(array $ids)
{
	global $db, $presence, $user;

	$ids = array_slice(array_values(array_diff(array_unique(array_filter(array_map('intval', $ids))), array((int) $user->id))), 0, 200);
	$allowed = DoliTalkAccess::allowedUsers($db, $ids, 'messaging');

	return $allowed ? $presence->states($allowed) : new stdClass();
}

/**
 * End of a status or a message: minutes from now, eod (end of the day), 0 (until changed)
 *
 * @param string $for Value sent
 * @return int|null   Timestamp, null for until changed
 */
function dolitalkUntil($for)
{
	if ($for === 'eod') {
		return (int) strtotime('tomorrow', dol_now()) - 1;
	}
	$min = (int) $for;

	return $min > 0 ? dol_now() + min(43200, $min) * 60 : null;
}

if ($action === 'alive') {
	// pc: on a computer. Not sent by a tab opened before 1.2.0: a trusted device is a phone, the rest a computer
	$presence->touch($user, GETPOSTINT('active') > 0, 0, GETPOSTISSET('pc') ? GETPOSTINT('pc') > 0 : !$dolitalkDevice);
	dolitalkReply(array('me' => $presence->states(array((int) $user->id), true)[(int) $user->id]));
}
if ($action === 'status') {
	if (!$presence->choose($user, GETPOST('status', 'aZ09'), dolitalkUntil(GETPOST('for', 'aZ09')), GETPOST('message', 'alphanohtml'), dolitalkUntil(GETPOST('mfor', 'aZ09')))) {
		dolitalkReply(array('error' => $presence->error), 400);
	}
	$presence->ring($user);
	dolitalkReply(array('me' => $presence->states(array((int) $user->id), true)[(int) $user->id]));
}
if ($action === 'photo') {
	// Photo of a user for the pages of DoliTalk: a trusted device has no session for viewimage.php. Like Dolibarr (the
	// photos of the users are shown to any connected user): users of this entity, images only, nothing else of the disk
	$row = $db->getRow("SELECT rowid, photo FROM ".$db->prefix()."user WHERE rowid = ".((int) GETPOSTINT('u'))." AND entity IN (0, ".getEntity('user').")");
	$path = $row ? DoliTalkMessage::photoFile((int) $row->rowid, (string) $row->photo) : '';
	$type = $path !== '' ? DoliTalkMessage::PHOTO_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] : '';
	$info = $type !== '' ? @getimagesize($path) : false;
	if (!$info || $info['mime'] !== $type) {
		dolitalkReply(array('error' => 'not_found'), 404);
	}
	$db->close();
	header('Content-Type: '.$type);
	header('Content-Disposition: inline; filename="photo.'.strtolower(pathinfo($path, PATHINFO_EXTENSION)).'"');
	header("Content-Security-Policy: default-src 'none'; sandbox");
	// The address changes with the photo (v=time of the file)
	header('Cache-Control: private, max-age=2592000');
	header('Content-Length: '.((int) filesize($path)));
	readfile($path);
	exit;
}
if ($action === 'presence') {
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	dolitalkReply(array('presence' => (object) dolitalkPresenceOf(explode(',', (string) GETPOST('ids', 'alphanohtml')))));
}

/**
 * Cells of a QR code of an address (TCPDF2DBarcode of Dolibarr), drawn by the browser
 *
 * @param string $address Address
 * @return array{size:int,rows:string[]}
 */
function dolitalkQrCells($address)
{
	require_once DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
	$code = new TCPDF2DBarcode($address, 'QRCODE,M');
	$cells = $code->getBarcodeArray();
	$rows = array();
	foreach ((array) $cells['bcode'] as $line) {
		$rows[] = implode('', array_map('intval', (array) $line));
	}

	return array('size' => (int) $cells['num_cols'], 'rows' => $rows);
}

// ---------- Trusted devices (lot RT6b) ----------

if (in_array($action, array('pairstart', 'pairstate', 'pairanswer', 'devices', 'devicerevoke', 'devicerevokeall'), true)) {
	require_once __DIR__.'/../lib/dolitalk.lib.php';
	// Loads the contract of the brick (and tells whether pairing is on)
	$pairingOn = dolitalkDevicesOn();
	if (!$canMessaging || !function_exists('realtimeDevices')) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$door = realtimeDevices();
	switch ($action) {
		case 'pairstart':
		case 'pairstate':
		case 'pairanswer':
			// Pairing is done from a computer with a session: never from a device
			if ($dolitalkDevice || !$pairingOn) {
				dolitalkReply(array('error' => 'forbidden'), 403);
			}
			if ($action === 'pairstart') {
				$start = $door->pairStart($user, 'talk');
				if (!$start) {
					dolitalkReply(array('error' => $door->error), 400);
				}
				$address = dol_buildpath('/dolitalk/app.php', 2).'?pair='.$start['token'].'&e='.((int) $conf->entity);
				dolitalkReply(array('id' => $start['id'], 'seconds' => DoliRealtimeDevice::PAIR_SECONDS) + dolitalkQrCells($address));
			}
			if ($action === 'pairstate') {
				$st = $door->pairState($user, GETPOSTINT('id'));
				dolitalkReply($st ? $st : array('error' => 'not_found'), $st ? 200 : 404);
			}
			$ok = $door->pairAnswer($user, GETPOSTINT('id'), GETPOSTINT('ok') > 0, 0, GETPOSTINT('code'));
			dolitalkReply(array('ok' => $ok ? 1 : 0, 'error' => $door->error));
			// no break
		case 'devices':
			$list = $door->listing((int) $user->id, 'talk');
			$current = isset($GLOBALS['dolitalkDeviceId']) ? (int) $GLOBALS['dolitalkDeviceId'] : 0;
			foreach ($list as $i => $d) {
				$list[$i]['current'] = $d['id'] === $current;
				unset($list[$i]['user'], $list[$i]['module']);
			}
			dolitalkReply(array('devices' => $list, 'pairing' => !$dolitalkDevice && $pairingOn));
			// no break
		case 'devicerevoke':
			dolitalkReply(array('ok' => $door->revokeOwn($user, GETPOSTINT('id'), 'talk') ? 1 : 0));
			// no break
		case 'devicerevokeall':
			dolitalkReply(array('ok' => $door->revokeAll((int) $user->id, 'user', 'talk') ? 1 : 0));
	}
}

// Web Push from a trusted device: its subscriptions, for DoliTalk only (the endpoint of the brick needs a session)
if (in_array($action, array('wpstate', 'wpsubscribe', 'wpunsubscribe', 'wptest'), true)) {
	if (!$canMessaging || !dolitalkWebPushActive()) {
		dolitalkReply(array('error' => 'unavailable'), 503);
	}
	$wp = new DoliRealtimeWebPush($db);
	$endpoint = (string) GETPOST('endpoint', 'restricthtml');
	if ($action === 'wpstate') {
		$sub = $wp->subscriptionOf($user, $endpoint);
		dolitalkReply(array('subscribed' => $sub && $sub->module === 'talk', 'module' => $sub ? (string) $sub->module : '', 'params' => $sub && $sub->params !== '' ? json_decode((string) $sub->params, true) : null));
	}
	if ($action === 'wpsubscribe') {
		$params = (string) GETPOST('params', 'restricthtml');
		if ($params !== '' && (strlen($params) > 1000 || !is_array(json_decode($params, true)))) {
			dolitalkReply(array('error' => 'bad_value'), 400);
		}
		$id = $wp->subscribe($user, 'talk', $endpoint, GETPOST('p256dh', 'alphanohtml'), GETPOST('auth', 'alphanohtml'), GETPOST('label', 'alphanohtml'), $params);
		dolitalkReply($id > 0 ? array('ok' => 1) : array('error' => $wp->error), $id > 0 ? 200 : 400);
	}
	if ($action === 'wpunsubscribe') {
		dolitalkReply(array('ok' => $wp->unsubscribe($user, $endpoint) ? 1 : 0));
	}
	$hash = hash('sha256', $endpoint);
	$sent = $wp->send('talk', array((int) $user->id), array('title' => 'DoliTalk', 'body' => $langs->transnoentitiesnoconv('DoliTalkPushTestBody'), 'tag' => 'talk-test'), array('ttl' => 300, 'filter' => function ($sub) use ($hash) {
		return hash('sha256', (string) $sub->endpoint) === $hash;
	}));
	dolitalkReply(array('sent' => max(0, $sent), 'answers' => $wp->answers));
}

if ($action === 'qrcode') {
	// Only the address of the application: the phone logs in to Dolibarr as usual (pairing comes with lot T6b)
	if (!$canMessaging || getDolGlobalInt('TALK_QR_INSTALL', 1) <= 0) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	require_once DOL_DOCUMENT_ROOT.'/includes/tecnickcom/tcpdf/tcpdf_barcodes_2d.php';
	$appUrl = dol_buildpath('/dolitalk/app.php', 2);
	$code = new TCPDF2DBarcode($appUrl, 'QRCODE,M');
	$cells = $code->getBarcodeArray();
	$rows = array();
	foreach ((array) $cells['bcode'] as $line) {
		$rows[] = implode('', array_map('intval', (array) $line));
	}
	dolitalkReply(array('url' => $appUrl, 'size' => (int) $cells['num_cols'], 'rows' => $rows));
}
if ($action === 'search') {
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	// c: in this conversation only (0.20.0), its membership checked by the search itself
	$found = (new DoliTalkSearch($db))->search($user, (string) GETPOST('q', 'alphanohtml'), GETPOSTINT('c'));
	$ids = array();
	foreach ($found as $f) {
		$ids[] = $f['u'];
		$ids[] = $f['with'];
		$ids = array_merge($ids, DoliTalkMessage::mentionIds($f['text']));
	}
	dolitalkReply(array('results' => $found, 'people' => (object) DoliTalkMessage::people($db, array_filter($ids))));
}
if ($action === 'summary') {
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$list = $conv->summary($user);
	$ids = array();
	foreach ($list as $c) {
		$ids[] = $c['with'];
		$ids[] = $c['last']['u'];
	}
	$with = array();
	foreach ($list as $c) {
		$with[] = $c['with'];
	}
	dolitalkReply(array('conversations' => $list, 'people' => (object) DoliTalkMessage::people($db, $ids), 'presence' => (object) dolitalkPresenceOf($with)));
}
if ($action === 'colleagues') {
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$rows = DoliTalkAccess::directory($db, $user, (string) GETPOST('search', 'alphanohtml'), 50);
	$people = DoliTalkMessage::people($db, $rows);
	$out = array();
	foreach ($rows as $r) {
		$direct = $conv->findDirect((int) $user->id, (int) $r->rowid);
		$out[] = array('id' => (int) $r->rowid, 'name' => $people[(int) $r->rowid]['name'], 'photo' => $people[(int) $r->rowid]['photo'], 'job' => (string) $r->job, 'conversation' => $direct ? (int) $direct->rowid : 0);
	}
	$ids = array();
	foreach ($out as $c) {
		$ids[] = $c['id'];
	}
	dolitalkReply(array('colleagues' => $out, 'presence' => (object) dolitalkPresenceOf($ids)));
}
if ($action === 'readall') {
	// « Mark all as read »: each conversation of his list with unread messages, up to its last message known there (one
	// arrived meanwhile stays unread); the others told as by action=read
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$done = array();
	foreach ($conv->markAllRead($user) as $cid => $row) {
		$msg->ring($row, 'read', array('c' => $cid, 'u' => (int) $user->id, 'm' => (int) $row->last_read), $user);
		$done[] = $cid;
	}
	dolitalkReply(array('ok' => 1, 'conversations' => $done));
}
if ($action === 'profile') {
	// Details of a direct conversation: only a colleague of the directory; his mail and his card as Dolibarr shows them,
	// to who may read the users
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$row = DoliTalkAccess::colleague($db, $user, GETPOSTINT('u'));
	if (!$row) {
		dolitalkReply(array('error' => 'not_found'), 404);
	}
	$readUsers = $user->hasRight('user', 'user', 'lire');
	dolitalkReply(array(
		'id' => (int) $row->rowid,
		'job' => (string) $row->job,
		'email' => $readUsers && isValidEmail((string) $row->email) ? (string) $row->email : '',
		'card' => $readUsers ? DOL_URL_ROOT.'/user/card.php?id='.((int) $row->rowid) : '',
	));
}
if ($action === 'prefs') {
	$name = GETPOST('name', 'aZ09');
	$value = DoliTalkPrefs::check($name, (string) GETPOST('value', 'none'));
	if ($value === null) {
		dolitalkReply(array('error' => 'bad_value'), 400);
	}
	if ($name === 'bubble' && $value !== '' && !DoliTalkPrefs::canMove()) {
		// Moving forbidden by the administrator: only folding is kept, at his place
		$value = (string) json_encode(DoliTalkPrefs::adminPlace() + array('fold' => (int) json_decode($value, true)['fold']));
	}
	if (DoliTalkPrefs::save($db, $user, $name, $value) < 0) {
		dolitalkReply(array('error' => 'sql'), 500);
	}
	dolitalkReply(array('ok' => 1, 'value' => $value === '' ? null : json_decode($value, true)));
}

// ---------- Groups ----------

if (strpos($action, 'group') === 0 || $action === 'usergroups') {
	if (!$canMessaging) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$groups = new DoliTalkGroup($db);
	$gid = GETPOSTINT('c');
	$ids = array_filter(array_map('intval', explode(',', (string) GETPOST('users', 'alphanohtml'))));
	switch ($action) {
		case 'usergroups':
			if (!DoliTalkAccess::can($user, 'groups_create')) {
				dolitalkReply(array('error' => 'forbidden'), 403);
			}
			dolitalkReply(array('usergroups' => $groups->userGroups()));
			// no break
		case 'groupinfo':
			$info = $groups->info($user, $gid);
			if (!$info) {
				dolitalkReply(array('error' => 'forbidden'), 403);
			}
			$people = array();
			foreach ($info['members'] as $m) {
				$people[] = $m['id'];
			}
			dolitalkReply(array('group' => $info, 'people' => (object) DoliTalkMessage::people($db, $people), 'presence' => (object) dolitalkPresenceOf($people)));
			// no break
		case 'groupsall':
			$all = $groups->allGroups($user);
			if ($all === null) {
				dolitalkReply(array('error' => 'forbidden'), 403);
			}
			dolitalkReply(array('groups' => $all));
			// no break
		case 'groupnew':
			$r = $groups->create($user, (string) GETPOST('label', 'alphanohtml'), $ids, GETPOSTINT('usergroup'));
			break;
		case 'grouprename':
			$r = $groups->rename($user, $gid, (string) GETPOST('label', 'alphanohtml'));
			break;
		case 'groupadd':
			$r = $groups->addMembers($user, $gid, $ids);
			break;
		case 'groupremove':
			$r = $groups->removeMember($user, $gid, GETPOSTINT('u'));
			break;
		case 'grouprole':
			$r = $groups->setRole($user, $gid, GETPOSTINT('u'), GETPOST('role', 'aZ09'));
			break;
		case 'grouparchive':
			$r = $groups->archive($user, $gid, GETPOSTINT('on') > 0);
			break;
		case 'groupleave':
			$r = $groups->leave($user, $gid);
			break;
		case 'groupjoin':
			$r = $groups->rejoin($user, $gid);
			break;
		default:
			dolitalkReply(array('error' => 'unknown_action'), 400);
	}
	if ($r < 0) {
		$code = in_array($groups->error, array('forbidden', 'self'), true) ? 403 : ($groups->error === 'not_found' ? 404 : ($groups->error === 'sql' ? 500 : 400));
		dolitalkReply(array('error' => $groups->error), $code);
	}
	dolitalkReply(array('ok' => 1, 'c' => $action === 'groupnew' ? $r : $gid, 'n' => $r));
}

// ---------- The conversation of the call ----------

$element = (string) GETPOST('element', 'aZ09');
$cid = GETPOSTINT('c');
$with = GETPOSTINT('with');
$conversation = null;
$isNew = false;
if ($element !== '') {
	$objectId = GETPOSTINT('id');
	$denied = DoliTalkAccess::threadDenied($user, $element, $objectId, (string) GETPOST('key', 'alphanohtml'));
	if ($denied !== '') {
		dolitalkReply(array('error' => $denied), $denied === 'expired' ? 409 : ($denied === 'object' ? 404 : 403));
	}
	$conversation = $conv->findThread($element, $objectId);
	$isNew = !$conversation;
	if ($conversation) {
		// The key of the card: proof that he still opens it (objects out of the common list, audit DTALK-002)
		$conv->proveAccess((int) $conversation->rowid, (int) $user->id);
	}
} elseif ($cid > 0) {
	$conversation = $conv->forUser($user, $cid);
	if (!$conversation) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
} elseif ($with > 0) {
	// First message to a colleague: he must be able to receive it
	if (!$canMessaging || $with === (int) $user->id || !DoliTalkAccess::allowedUsers($db, array($with), 'messaging')) {
		dolitalkReply(array('error' => 'forbidden'), 403);
	}
	$found = $conv->findDirect((int) $user->id, $with);
	$conversation = $found ? $conv->forUser($user, (int) $found->rowid) : null;
	$isNew = !$conversation;
} else {
	dolitalkReply(array('error' => 'no_conversation'), 400);
}

/**
 * The colleague of a direct conversation may still receive messages
 *
 * @param object|null $conversation Row of the conversation
 * @return bool
 */
function dolitalkCanReach($conversation)
{
	global $db, $user;

	$other = DoliTalkConversation::otherOf($conversation, (int) $user->id);

	return !$other || (bool) DoliTalkAccess::allowedUsers($db, array($other), 'messaging');
}

/**
 * Answer of a refused message: who may not be mentioned (names given back), or the error
 *
 * @param DoliTalkMessage $msg Message object after the refusal
 * @return never
 */
function dolitalkRefused($msg)
{
	global $db;

	if ($msg->error === 'mention') {
		// Names of the colleagues of the directory only: an id typed by hand never tells who it is (audit DTALK-004)
		dolitalkReply(array('error' => 'mention', 'denied' => $msg->denied, 'people' => (object) DoliTalkMessage::people($db, DoliTalkAccess::allowedUsers($db, $msg->denied, 'messaging'))), 400);
	}
	dolitalkReply(array('error' => $msg->error), $msg->error === 'rate' ? 429 : ($msg->error === 'not_found' ? 404 : ($msg->error === 'not_yours' ? 403 : 400)));
}

switch ($action) {
	case 'mentionable':
		// The thread of a card not written yet: the object itself tells who may read it
		$where = $conversation ?: (object) array('rowid' => 0, 'type' => $element !== '' ? 'object' : 'direct', 'elementtype' => $element, 'fk_element' => GETPOSTINT('id'));
		$ids = $msg->mentionCandidates($user, $where, (string) GETPOST('search', 'alphanohtml'));
		$people = DoliTalkMessage::people($db, $ids);
		$out = array();
		foreach ($ids as $id) {
			$out[] = array('id' => $id, 'name' => $people[$id]['name'], 'photo' => $people[$id]['photo']);
		}
		dolitalkReply(array('people' => $out));
		// no break
	case 'follow':
		if ($element === '') {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		if ($isNew) {
			if ($conv->threadFor($user, $element, GETPOSTINT('id')) < 0) {
				dolitalkReply(array('error' => 'sql'), 500);
			}
			$conversation = $conv->findThread($element, GETPOSTINT('id'));
		}
		$on = GETPOSTINT('on') > 0;
		if (!$conversation || !$conv->setFollowing((int) $conversation->rowid, (int) $user->id, $on)) {
			dolitalkReply(array('error' => 'sql'), 500);
		}
		dolitalkReply(array('following' => $on, 'conversation' => (int) $conversation->rowid));
		// no break
	case 'open':
	case 'list':
		if ($isNew) {
			dolitalkReply(array('conversation' => 0, 'messages' => array(), 'more' => false, 'authors' => new stdClass(), 'refs' => new stdClass(), 'lastRead' => 0, 'unread' => 0, 'total' => 0, 'member' => false, 'muted' => false, 'following' => false, 'gone' => false, 'archived' => false));
		}
		$cidNow = (int) $conversation->rowid;
		$list = $msg->listing($cidNow, GETPOSTINT('before'), GETPOSTINT('after'), GETPOSTINT('msg'));
		$member = $conv->member($cidNow, (int) $user->id);
		dolitalkReply(array(
			'conversation' => $cidNow,
			'messages' => $list['messages'],
			'more' => $list['more'],
			'authors' => (object) $msg->authors($list['messages']),
			// References of objects written in them: address of the card when the reader may open it
			'refs' => (object) $msg->refs($user, $list['messages']),
			'lastRead' => $member ? (int) $member->fk_last_read : 0,
			'unread' => $conv->unreadCount($cidNow, (int) $user->id),
			// Messages of the conversation (head of the thread of a card)
			'total' => $conv->messageCount($cidNow),
			// A member receives the events of the conversation; the others (thread of a card) poll its unread count
			'member' => $member && $member->date_left === null,
			'muted' => $member && (int) $member->muted > 0,
			// Thread of a card: shown in his list « Conversations »
			'following' => $member && $member->date_left === null && (int) $member->following > 0,
			// The colleague lost his access: read only
			'gone' => !dolitalkCanReach($conversation),
			// Archived group: read only
			'archived' => (int) $conversation->archived > 0,
		));
		// no break
	case 'post':
		// Files checked before anything is written (size and number: setup of Dolibarr)
		$fileStore = new DoliTalkFile($db);
		$received = $fileStore->received(isset($_FILES['files']) ? $_FILES['files'] : null);
		if ($received === null) {
			dolitalkReply(array('error' => $fileStore->error, 'maxKb' => DoliTalkFile::maxKb(), 'maxFiles' => DoliTalkFile::MAX_FILES), $fileStore->error === 'too_big' ? 413 : 400);
		}
		if ($element !== '') {
			if ($conv->threadFor($user, $element, GETPOSTINT('id')) < 0) {
				dolitalkReply(array('error' => 'sql'), 500);
			}
			$conversation = $conv->findThread($element, GETPOSTINT('id'));
		} elseif ($isNew) {
			$made = $conv->directFor($user, $with);
			if ($made < 0) {
				dolitalkReply(array('error' => 'sql'), 500);
			}
			$conversation = $conv->forUser($user, $made);
		} elseif (!dolitalkCanReach($conversation)) {
			dolitalkReply(array('error' => 'gone'), 403);
		} elseif ((int) $conversation->archived) {
			dolitalkReply(array('error' => 'archived'), 403);
		}
		if (!$conversation) {
			dolitalkReply(array('error' => 'sql'), 500);
		}
		$mid = $msg->post($user, $conversation, GETPOST('text', 'none'), GETPOSTINT('reply'), $received);
		if ($mid < 0) {
			dolitalkRefused($msg);
		}
		$list = $msg->listing((int) $conversation->rowid, 0, 0, $mid);
		dolitalkReply(array('conversation' => (int) $conversation->rowid, 'messages' => $list['messages'], 'authors' => (object) $msg->authors($list['messages']), 'refs' => (object) $msg->refs($user, $list['messages']), 'lastRead' => $mid, 'following' => $element !== ''));
		// no break
	case 'related':
		// Threads around this card (linked objects, third party, project): the key of the card was checked above
		if ($element === '') {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		require_once __DIR__.'/../class/dolitalkrelated.class.php';
		dolitalkReply(array('related' => (new DoliTalkRelated($db))->threads($user, $element, GETPOSTINT('id'))));
		// no break
	case 'call':
	case 'calljoin':
		// Calls only in direct conversations and groups (never in the thread of a card), member checked by forUser()
		require_once __DIR__.'/../class/dolitalkcall.class.php';
		if ($isNew || $element !== '' || !in_array($conversation->type, array('direct', 'group'), true)) {
			dolitalkReply(array('error' => 'forbidden'), 403);
		}
		$calls = new DoliTalkCall($db);
		if ($action === 'call') {
			if (!dolitalkCanReach($conversation)) {
				dolitalkReply(array('error' => 'gone'), 403);
			}
			$mid = $calls->start($user, $conversation, GETPOSTINT('video') > 0);
			if ($mid < 0) {
				dolitalkReply(array('error' => $calls->error), $calls->error === 'no_provider' ? 503 : 403);
			}
			$list = $msg->listing((int) $conversation->rowid, 0, 0, $mid);
			$call = $list['messages'][0]['call'];
			dolitalkReply(array('conversation' => (int) $conversation->rowid, 'messages' => $list['messages'], 'authors' => (object) $msg->authors($list['messages']), 'lastRead' => $mid, 'url' => $calls->joinUrl($user, $conversation, $call['id'])));
		}
		$url = $calls->joinUrl($user, $conversation, GETPOSTINT('call'));
		dolitalkReply($url !== '' ? array('url' => $url) : array('error' => $calls->error), $url !== '' ? 200 : 410);
		// no break
	case 'react':
		if ($isNew) {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		$reaction = new DoliTalkReaction($db);
		$mid = GETPOSTINT('msg');
		if ($reaction->react($user, $conversation, $mid, (string) GETPOST('r', 'aZ09')) < 0) {
			dolitalkReply(array('error' => $reaction->error), $reaction->error === 'not_found' ? 404 : ($reaction->error === 'archived' ? 403 : 400));
		}
		$msg->ring($conversation, 'react', array('c' => (int) $conversation->rowid, 'm' => $mid, 'u' => (int) $user->id), $user);
		$list = $msg->listing((int) $conversation->rowid, 0, 0, $mid);
		dolitalkReply(array('messages' => $list['messages'], 'authors' => (object) $msg->authors($list['messages'])));
		// no break
	case 'file':
		$file = $isNew ? null : (new DoliTalkFile($db))->fetchFile((int) $conversation->rowid, GETPOSTINT('file'));
		$thumb = GETPOSTINT('thumb') > 0 && $file && (int) $file->is_image && is_file($file->thumb);
		$path = $file ? ($thumb ? $file->thumb : $file->path) : '';
		if (!$file || !is_file($path)) {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		$inline = (int) $file->is_image && in_array((string) $file->mimetype, DoliTalkFile::INLINE_TYPES, true);
		// A PDF asked for the preview (inline=1, viewer of the browser when no other module shows it): a real PDF only
		$pdf = !$thumb && GETPOSTINT('inline') > 0 && strtolower(pathinfo((string) $file->filename, PATHINFO_EXTENSION)) === 'pdf'
			&& (string) file_get_contents($path, false, null, 0, 5) === '%PDF-';
		$db->close();
		header('Content-Type: '.($inline ? $file->mimetype : ($pdf ? 'application/pdf' : 'application/octet-stream')));
		// Only images and the PDF of the preview are shown; every other file is downloaded, nothing sent here may run
		// as a page (the PDF viewer of the browser refuses a sandboxed document: no sandbox for it, scripts still off)
		header('Content-Disposition: '.($inline || $pdf ? 'inline' : 'attachment').'; filename="'.str_replace(array('"', "\r", "\n"), '', dol_sanitizeFileName($file->filename)).'"; filename*=UTF-8\'\''.rawurlencode($file->filename));
		header("Content-Security-Policy: default-src 'none'".($pdf ? "; frame-ancestors 'self'" : '; sandbox'));
		header('Cache-Control: private, max-age=86400');
		header('Content-Length: '.((int) filesize($path)));
		readfile($path);
		exit;
	case 'files':
		// All the files of the conversation (details, 0.21.0): by page, the total for the link of the details
		if ($isNew) {
			dolitalkReply(array('total' => 0, 'files' => array(), 'more' => false, 'people' => new stdClass()));
		}
		$page = (new DoliTalkFile($db))->forConversation((int) $conversation->rowid, GETPOSTINT('before'));
		$uids = array();
		foreach ($page['files'] as $f) {
			$uids[] = $f['u'];
		}
		dolitalkReply($page + array('people' => (object) DoliTalkMessage::people($db, array_unique($uids))));
	case 'viewers':
		// Viewers of other modules for a file (hook dolitalkFileViewers): array('dolitalkFileViewers' => array(array(
		// 'code' => ..., 'label' => ..., 'url' => '/relative?...'))), the first one opened. Only relative addresses of
		// this site are kept. The module reads the file with DoliTalkFileAccess (read only, rights checked again).
		// A trusted device has no session of Dolibarr: the pages of the other modules would not open, none offered.
		$file = $isNew ? null : (new DoliTalkFile($db))->fetchFile((int) $conversation->rowid, GETPOSTINT('file'));
		if (!$file) {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		$viewers = array();
		if (!$dolitalkDevice) {
			require_once __DIR__.'/../class/dolitalkfileaccess.class.php';
			$params = $element !== '' ? array('element' => $element, 'id' => GETPOSTINT('id'), 'key' => (string) GETPOST('key', 'alphanohtml')) : array('c' => (int) $conversation->rowid);
			$params['file'] = (int) $file->rowid;
			$hookmanager->initHooks(array('dolitalkfile'));
			$parameters = array(
				'params' => $params,
				'file' => array('name' => (string) $file->filename, 'extension' => strtolower(pathinfo((string) $file->filename, PATHINFO_EXTENSION)), 'size' => (int) $file->filesize),
			);
			$hookAction = 'viewers';
			$hookObject = null;
			$hookmanager->executeHooks('dolitalkFileViewers', $parameters, $hookObject, $hookAction);
			$found = isset($hookmanager->resArray['dolitalkFileViewers']) && is_array($hookmanager->resArray['dolitalkFileViewers']) ? $hookmanager->resArray['dolitalkFileViewers'] : array();
			foreach ($found as $v) {
				$u = is_array($v) && isset($v['url']) ? (string) $v['url'] : '';
				if ($u === '' || $u[0] !== '/' || (isset($u[1]) && ($u[1] === '/' || $u[1] === '\\')) || preg_match('/[\r\n]/', $u) || empty($v['label'])) {
					continue;
				}
				$viewers[] = array('code' => preg_replace('/[^a-z0-9_]/', '', (string) ($v['code'] ?? '')), 'label' => dol_trunc((string) $v['label'], 80), 'url' => $u);
			}
		}
		dolitalkReply(array('viewers' => $viewers));
		// no break
	case 'change':
	case 'erase':
		if ($isNew) {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		if ((int) $conversation->archived) {
			dolitalkReply(array('error' => 'archived'), 403);
		}
		$mid = GETPOSTINT('msg');
		$r = $action === 'change' ? $msg->change($user, $conversation, $mid, GETPOST('text', 'none')) : $msg->erase($user, $conversation, $mid);
		if ($r < 0) {
			dolitalkRefused($msg);
		}
		$list = $msg->listing((int) $conversation->rowid, 0, 0, $mid);
		dolitalkReply(array('messages' => $list['messages'], 'authors' => (object) $msg->authors($list['messages']), 'refs' => (object) $msg->refs($user, $list['messages'])));
		// no break
	case 'read':
		if ($isNew) {
			dolitalkReply(array('lastRead' => 0, 'unread' => 0));
		}
		$before = $conv->member((int) $conversation->rowid, (int) $user->id);
		$last = $conv->markRead((int) $conversation->rowid, (int) $user->id, GETPOSTINT('msg'));
		if ($last > 0 && (!$before || (int) $before->fk_last_read !== $last)) {
			$msg->ring($conversation, 'read', array('c' => (int) $conversation->rowid, 'u' => (int) $user->id, 'm' => $last), $user);
		}
		dolitalkReply(array('lastRead' => $last, 'unread' => $conv->unreadCount((int) $conversation->rowid, (int) $user->id)));
		// no break
	case 'mute':
		if ($isNew || $element !== '') {
			dolitalkReply(array('error' => 'not_found'), 404);
		}
		$on = GETPOSTINT('on') > 0;
		if (!$conv->setMuted((int) $conversation->rowid, (int) $user->id, $on)) {
			dolitalkReply(array('error' => 'sql'), 500);
		}
		// His other tabs and devices follow; only him (numbers only, no topic of the others)
		if (dolitalkRealtimeActive()) {
			realtimePublish('talk', array('user/'.((int) $user->id)), 'mute', array('c' => (int) $conversation->rowid, 'on' => $on ? 1 : 0), $user);
		}
		dolitalkReply(array('muted' => $on));
		// no break
	case 'typing':
		dolitalkReply(array('sent' => !$isNew && $msg->typing($conversation, $user)));
		// no break
	default:
		dolitalkReply(array('error' => 'unknown_action'), 400);
}
