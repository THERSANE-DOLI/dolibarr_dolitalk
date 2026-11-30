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
 * \file    lib/dolitalk.lib.php
 * \ingroup dolitalk
 * \brief   Functions of DoliTalk: link with the real time service, tabs of the setup pages
 */

/**
 * The real time service listens (mode « Fast » or « Instant »). Its PHP contract is loaded from module_parts['realtime'],
 * without knowing which module provides it (the core one first). Without it, DoliTalk polls.
 *
 * @param bool $forget Read the settings again (tests)
 * @return bool
 */
function dolitalkRealtimeActive($forget = false)
{
	global $conf;

	static $active = null;
	if ($active !== null && !$forget) {
		return $active;
	}
	$parts = isset($conf->modules_parts['realtime']) && is_array($conf->modules_parts['realtime']) ? $conf->modules_parts['realtime'] : array();
	$path = isset($parts['realtime']) ? $parts['realtime'] : reset($parts);
	$active = $path && dol_include_once($path) && function_exists('realtimeIsActive') && function_exists('realtimePublish') && realtimeIsActive();

	return $active;
}

/**
 * Web Push of the brick can be used (lot T6b): its contract loaded, keys made. Independent of the mode of the real time
 * service (the notifications of the system need no live connection).
 *
 * @return bool
 */
function dolitalkWebPushActive()
{
	global $conf;

	static $active = null;
	if ($active !== null) {
		return $active;
	}
	$parts = isset($conf->modules_parts['realtime']) && is_array($conf->modules_parts['realtime']) ? $conf->modules_parts['realtime'] : array();
	$path = isset($parts['realtime']) ? $parts['realtime'] : reset($parts);
	$active = $path && dol_include_once($path) && function_exists('realtimeWebPushAvailable') && function_exists('realtimeWebPushSend') && realtimeWebPushAvailable();

	return $active;
}

/**
 * Trusted device (lot RT6b): the user of the cookie of the device, checked by the door of the brick (account, entity,
 * right to use the messaging, validator replaced when due), or null. Called by an entry file right after
 * main.inc.php when dolitalkDeviceBoot() found a cookie. On a refusal the cookie is removed.
 *
 * @return User|null
 */
function dolitalkDeviceLogin()
{
	global $conf, $langs;

	require_once __DIR__.'/../class/dolitalkaccess.class.php';
	$parts = isset($conf->modules_parts['realtime']) && is_array($conf->modules_parts['realtime']) ? $conf->modules_parts['realtime'] : array();
	$path = isset($parts['realtime']) ? $parts['realtime'] : reset($parts);
	// No path of its own: the brick turned off turns its devices off (audit RLTM-003)
	if (!$path || !dol_include_once($path) || !function_exists('realtimeDevices') || !DoliRealtimeDevice::enabled()) {
		return null;
	}
	$cookiePath = dol_buildpath('/dolitalk/', 1);
	DoliTalkAccess::$deviceDoor = true;
	$door = realtimeDevices();
	$u = $door->login('talk', function ($u) {
		return DoliTalkAccess::can($u, 'messaging');
	});
	if (!$u) {
		DoliTalkAccess::$deviceDoor = false;
		DoliRealtimeDevice::sendCookie('talk', '', $cookiePath);
		return null;
	}
	if ($door->newCookie !== '') {
		DoliRealtimeDevice::sendCookie('talk', $door->newCookie, $cookiePath);
	}
	$GLOBALS['dolitalkDeviceId'] = $door->deviceId;
	// His language, as after a login
	if (!empty($u->conf->MAIN_LANG_DEFAULT) && $u->conf->MAIN_LANG_DEFAULT !== 'auto') {
		$langs->setDefaultLang($u->conf->MAIN_LANG_DEFAULT);
		$langs->loadLangs(array('main', 'dolitalk@dolitalk'));
	}

	return $u;
}

/**
 * @return bool The trusted devices can be paired for DoliTalk (brick there and on, QR code allowed)
 */
function dolitalkDevicesOn()
{
	global $conf;

	$parts = isset($conf->modules_parts['realtime']) && is_array($conf->modules_parts['realtime']) ? $conf->modules_parts['realtime'] : array();
	$path = isset($parts['realtime']) ? $parts['realtime'] : reset($parts);

	return $path && dol_include_once($path) && function_exists('realtimeDevices') && DoliRealtimeDevice::enabled() && getDolGlobalInt('TALK_QR_INSTALL', 1) > 0;
}

/**
 * Tabs of the setup pages
 *
 * @return array<array{0:string,1:string,2:string}>
 */
function dolitalkAdminPrepareHead()
{
	global $langs, $conf;

	$langs->load('dolitalk@dolitalk');
	$h = 0;
	$head = array();
	$head[$h][0] = dol_buildpath('/dolitalk/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('Settings');
	$head[$h][2] = 'settings';
	$h++;
	$head[$h][0] = dol_buildpath('/dolitalk/admin/documentation.php', 1);
	$head[$h][1] = $langs->trans('DoliTalkDocumentation');
	$head[$h][2] = 'documentation';
	$h++;
	complete_head_from_modules($conf, $langs, null, $head, $h, 'dolitalk@dolitalk');
	complete_head_from_modules($conf, $langs, null, $head, $h, 'dolitalk@dolitalk', 'remove');

	return $head;
}
