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
 * Head of a page without any session of Dolibarr (trusted device, pairing): written here instead of top_htmlhead(), so
 * that no code of another module runs in it with the user of the device (hooks setHtmlTitle / addHtmlHeader, scripts
 * and styles of all the pages): the device opens DoliTalk only, whatever the other modules do (audit RLTM-008).
 * Only the theme, Font Awesome, the JS context of Dolibarr (core from Dolibarr 24, files of backportdolcontext
 * before), the style of DoliTalk, and $head.
 *
 * @param string $title Title of the page
 * @param string $head  More lines of the head (built by DoliTalk, values escaped)
 * @return void
 */
function dolitalkClosedHead($title, $head = '')
{
	global $conf, $langs;

	$ext = 'version='.urlencode(DOL_VERSION);
	$css = !empty($conf->css) ? $conf->css : '/theme/eldy/style.css.php';
	print "<!DOCTYPE html>\n";
	print '<html lang="'.dol_escape_htmltag(substr((string) $langs->defaultlang, 0, 2)).'">'."\n<head>\n";
	print '<meta charset="utf-8">'."\n";
	print '<meta name="viewport" content="width=device-width, initial-scale=1.0">'."\n";
	print '<meta name="robots" content="noindex,nofollow">'."\n";
	print '<title>'.dol_escape_htmltag($title).'</title>'."\n";
	print '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.'/theme/common/fontawesome-5/css/all.min.css?'.$ext.'">'."\n";
	print '<link rel="stylesheet" type="text/css" href="'.DOL_URL_ROOT.'/theme/common/fontawesome-5/css/v4-shims.min.css?'.$ext.'">'."\n";
	print '<link rel="stylesheet" type="text/css" href="'.dol_buildpath($css, 1).'?lang='.urlencode((string) $langs->defaultlang).'&amp;theme='.urlencode((string) $conf->theme).'&amp;entity='.((int) $conf->entity).'">'."\n";
	$talkCss = dol_buildpath('/dolitalk/css/dolitalk.css', 0);
	print '<link rel="stylesheet" type="text/css" href="'.dol_buildpath('/dolitalk/css/dolitalk.css', 1).'?v='.((int) @filemtime($talkCss)).'">'."\n";
	// JS context of Dolibarr, as top_htmlhead() of Dolibarr 24 (or the hook of backportdolcontext) gives it
	if ((int) DOL_VERSION >= 24) {
		$ctxDir = DOL_DOCUMENT_ROOT.'/public/includes/dolibarr-js-context';
		$ctxUrl = DOL_URL_ROOT.'/public/includes/dolibarr-js-context';
		$langsUrl = DOL_URL_ROOT.'/public/langs/langs-tool-interface.php';
	} else {
		$ctxDir = dol_buildpath('/backportdolcontext/backport/includes/dolibarr-js-context', 0);
		$ctxUrl = dol_buildpath('/backportdolcontext/backport/includes/dolibarr-js-context', 1);
		$langsUrl = dol_buildpath('/backportdolcontext/backport/langs/langs-tool-interface.php', 1);
	}
	if (is_dir($ctxDir)) {
		foreach (array('dolibarr-context.umd.js', 'dolibarr-tool.seteventmessage.js', 'dolibarr-tool.langs.js') as $f) {
			print '<script nonce="'.getNonce().'" src="'.$ctxUrl.'/'.$f.'?v='.((int) @filemtime($ctxDir.'/'.$f)).'"></script>'."\n";
		}
		$vars = array('DOL_VERSION' => DOL_VERSION, 'DOL_URL_ROOT' => DOL_URL_ROOT, 'MAIN_LANG_DEFAULT' => $langs->getDefaultLang(), 'DOL_LANG_INTERFACE_URL' => $langsUrl);
		print '<script nonce="'.getNonce().'">Dolibarr.setContextVars('.json_encode($vars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>'."\n";
	}
	print $head;
	print "</head>\n";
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

/**
 * Text to store: the characters out of the basic plane (emojis...) become &#xHEX; so that they fit a connection or a
 * table in utf8 (3 bytes), the charset that many installations still have. Decoded by dolitalkTextFromDb().
 *
 * @param string $text Text typed
 * @return string      Text for the database
 */
function dolitalkTextToDb($text)
{
	$out = preg_replace_callback('/[\x{10000}-\x{10FFFF}]/u', function ($m) {
		return sprintf('&#x%X;', mb_ord($m[0], 'UTF-8'));
	}, (string) $text);

	return $out === null ? (string) $text : $out;
}

/**
 * Text read from the database: back to the characters encoded by dolitalkTextToDb() (only those out of the basic
 * plane, any other entity stays as typed)
 *
 * @param string|null $text Text of the database
 * @return string           Text to show
 */
function dolitalkTextFromDb($text)
{
	$out = preg_replace_callback('/&#x(1[0-9A-Fa-f]{4}|10[0-9A-Fa-f]{4});/', function ($m) {
		return (string) mb_chr((int) hexdec($m[1]), 'UTF-8');
	}, (string) $text);

	return $out === null ? (string) $text : $out;
}

/**
 * Longest start of a text that still fits a column once stored by dolitalkTextToDb()
 *
 * @param string $text  Text typed
 * @param int    $chars Size of the column (varchar, in characters)
 * @return string       Text, shortened if needed
 */
function dolitalkTextFit($text, $chars)
{
	$text = (string) $text;
	while ($text !== '' && dol_strlen(dolitalkTextToDb($text)) > $chars) {
		$text = dol_substr($text, 0, dol_strlen($text) - 1, 'UTF-8');
	}

	return $text;
}
