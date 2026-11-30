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
 * \file    lib/device_boot.php
 * \ingroup dolitalk
 * \brief   Trusted device (lot RT6b): before main.inc.php, choose how the entry file of DoliTalk opens
 *
 * Read by app.php and ajax/talk.php BEFORE main.inc.php (no function of Dolibarr here). When the request carries the
 * cookie of a trusted device of DoliTalk (format only: nothing is trusted yet), the page opens without login and
 * without session of Dolibarr, in the entity of the cookie; the entry file then calls dolitalkDeviceLogin() right
 * after main.inc.php: the door of the brick checks everything, and the page stops when it refuses.
 * A device never gets a session of Dolibarr: the other pages refuse it (the cookie is not even sent to them).
 */

/**
 * @return int Entity of the cookie of a device (0: no device, the normal login of Dolibarr)
 */
function dolitalkDeviceBoot()
{
	$name = 'DOLRT_DEVICE_talk';
	if (empty($_COOKIE[$name]) || !is_string($_COOKIE[$name]) || !preg_match('/^(\d{1,9})\.[0-9a-f]{24}\.[0-9a-f]{64}$/', $_COOKIE[$name], $m)) {
		return 0;
	}
	$entity = (int) $m[1];
	if ($entity < 1) {
		return 0;
	}
	foreach (array('NOLOGIN', 'NOSESSION', 'NOCSRFCHECK', 'NOTOKENRENEWAL', 'NOREQUIREMENU') as $c) {
		if (!defined($c)) {
			define($c, '1');
		}
	}
	if (!defined('DOLENTITY')) {
		define('DOLENTITY', $entity);
	}

	return $entity;
}

/**
 * Page of pairing (app.php?pair=<token>&e=<entity>): opens without login and session, in the entity of the QR code
 *
 * @return bool The request is a pairing
 */
function dolitalkPairingBoot()
{
	if (empty($_GET['pair']) || !is_string($_GET['pair']) || !preg_match('/^[0-9a-f]{64}$/', $_GET['pair'])) {
		return false;
	}
	foreach (array('NOLOGIN', 'NOSESSION', 'NOCSRFCHECK', 'NOTOKENRENEWAL', 'NOREQUIREMENU') as $c) {
		if (!defined($c)) {
			define($c, '1');
		}
	}
	$entity = isset($_GET['e']) && is_string($_GET['e']) && preg_match('/^\d{1,9}$/', $_GET['e']) ? (int) $_GET['e'] : 1;
	if (!defined('DOLENTITY')) {
		define('DOLENTITY', max(1, $entity));
	}

	return true;
}
