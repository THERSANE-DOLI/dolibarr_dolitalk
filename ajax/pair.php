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
 * \file    ajax/pair.php
 * \ingroup dolitalk
 * \brief   Pairing of a phone (lot RT6b), called by the page app.php?pair=... on the phone: no login, no session
 *
 * POST action=request&e=&pair=          the phone asks with the token of the QR code: a claim secret (kept by the page)
 *                                       and the number of 2 digits to show, picked on the computer
 * POST action=claim&e=&pair=&claim=     after the answer on the computer: the cookie of the device, or the state
 *                                       (waiting, refused, expired, invalid)
 * Only POST, only from a page of this site (origin). Everything is checked by the brick (DoliRealtimeDevice):
 * token of one use and 5 minutes, accepted on the computer of the user, the same phone.
 */

foreach (array('NOLOGIN', 'NOSESSION', 'NOCSRFCHECK', 'NOTOKENRENEWAL', 'NOREQUIREMENU', 'NOREQUIREHTML', 'NOREQUIREAJAX') as $c) {
	if (!defined($c)) {
		define($c, '1');
	}
}
// Entity of the QR code (the pairing row is checked in it)
if (!defined('DOLENTITY')) {
	define('DOLENTITY', isset($_POST['e']) && is_string($_POST['e']) && preg_match('/^\d{1,9}$/', $_POST['e']) ? max(1, (int) $_POST['e']) : 1);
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
if (!$res) {
	http_response_code(500);
	print json_encode(array('error' => 'setup'));
	exit;
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 */

require_once __DIR__.'/../lib/dolitalk.lib.php';
require_once __DIR__.'/../class/dolitalkaccess.class.php';

/**
 * @param array<string,mixed> $data Answer
 * @param int                 $code HTTP code
 * @return never
 */
function dolitalkPairReply($data, $code = 200)
{
	global $db;

	http_response_code($code);
	print json_encode($data);
	$db->close();
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !DoliTalkAccess::serving() || !dolitalkDevicesOn()) {
	dolitalkPairReply(array('error' => 'unavailable'), 403);
}
if (!DoliRealtimeDevice::sameOrigin()) {
	dolitalkPairReply(array('error' => 'origin'), 403);
}
$door = realtimeDevices();
$token = isset($_POST['pair']) && is_string($_POST['pair']) ? $_POST['pair'] : '';
$action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
if ($action === 'request') {
	$claim = $door->pairRequest('talk', $token);
	// The number shown on the phone, to pick on the computer
	dolitalkPairReply($claim !== '' ? array('claim' => $claim, 'code' => $door->code) : array('state' => 'invalid'), $claim !== '' ? 200 : 400);
}
if ($action === 'claim') {
	$value = $door->pairClaim('talk', $token, isset($_POST['claim']) && is_string($_POST['claim']) ? $_POST['claim'] : '');
	if ($value === '') {
		dolitalkPairReply(array('state' => $door->error));
	}
	DoliRealtimeDevice::sendCookie('talk', $value, dol_buildpath('/dolitalk/', 1));
	dolitalkPairReply(array('state' => 'paired', 'url' => dol_buildpath('/dolitalk/app.php', 1)));
}
dolitalkPairReply(array('error' => 'unknown_action'), 400);
