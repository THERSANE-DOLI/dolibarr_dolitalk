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
 * \file    app.php
 * \ingroup dolitalk
 * \brief   DoliTalk as an application: the whole window, installable (lot T6a)
 */

// Three ways in (lot RT6b): a phone being paired (app.php?pair=...), a trusted device (its cookie), or the normal
// login of Dolibarr. The first two have no login and no session: the door of the brick decides after main.inc.php.
require_once __DIR__.'/lib/device_boot.php';
$dolitalkPairing = dolitalkPairingBoot();
$dolitalkDevice = $dolitalkPairing ? 0 : dolitalkDeviceBoot();
// Neither a device nor a session of Dolibarr (no cookie of it): a page of DoliTalk with its manifest, never the login
// page of Dolibarr at this address (a phone would install « Dolibarr » from it, already installed). app.php?login=1
// goes to the login of Dolibarr, then back here. An expired session still has its cookie: the login of Dolibarr then.
$dolitalkWelcome = false;
if (!$dolitalkPairing && !$dolitalkDevice && empty($_GET['login'])) {
	$dolitalkWelcome = true;
	foreach (array_keys($_COOKIE) as $cookieName) {
		if (strpos((string) $cookieName, 'DOLSESSID_') === 0) {
			$dolitalkWelcome = false;
			break;
		}
	}
	if ($dolitalkWelcome && !defined('NOLOGIN')) {
		define('NOLOGIN', '1');
	}
}

// A page of its own: no menus of Dolibarr
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}

$res = 0;
if (!empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
if (!$res && file_exists(__DIR__."/../main.inc.php")) {
	$res = @include __DIR__."/../main.inc.php";
}
if (!$res && file_exists(__DIR__."/../../main.inc.php")) {
	$res = @include __DIR__."/../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

require_once __DIR__.'/class/dolitalkaccess.class.php';
require_once __DIR__.'/class/actions_dolitalk.class.php';
require_once __DIR__.'/lib/dolitalk.lib.php';

$langs->loadLangs(array('dolitalk@dolitalk'));

/**
 * Lines of the head of the application: manifest of DoliTalk (its own name, icon and scope: never the one of
 * Dolibarr), icons for the phones
 *
 * @return string
 */
function dolitalkAppHead()
{
	$base = dol_buildpath('/dolitalk/', 1);

	return '<link rel="manifest" href="'.$base.'manifest.json">'."\n"
		.'<meta name="theme-color" content="#263c5c">'."\n"
		.'<meta name="mobile-web-app-capable" content="yes">'."\n"
		.'<meta name="apple-mobile-web-app-capable" content="yes">'."\n"
		.'<meta name="apple-mobile-web-app-title" content="DoliTalk">'."\n"
		.'<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">'."\n"
		.'<link rel="apple-touch-icon" href="'.$base.'img/app-180.png">'."\n"
		.'<link rel="icon" type="image/png" sizes="192x192" href="'.$base.'img/app-192.png">'."\n";
}

/**
 * A short page of its own (pairing, device disconnected, not connected): head of DoliTalk, a box, an optional script
 *
 * @param string               $title Title
 * @param string               $html  Content (built here, values escaped)
 * @param string               $js    Script of the module to load ('' for none)
 * @param array<string,string> $data  Attributes data-* of the box (read by the script)
 * @return never
 */
function dolitalkAppShortPage($title, $html, $js = '', array $data = array())
{
	global $db;

	// No session here (pairing, device refused, not connected): no code of the other modules
	dolitalkClosedHead($title, dolitalkAppHead());
	$attrs = '';
	foreach ($data as $k => $v) {
		$attrs .= ' data-'.$k.'="'.dol_escape_htmltag($v).'"';
	}
	print '<body class="dolitalk-shortpage"><div class="dolitalk-shortbox"'.$attrs.'>';
	print '<img class="dolitalk-shortlogo" src="'.dol_buildpath('/dolitalk/img/app-192.png', 1).'" alt="">';
	print $html.'</div>';
	if ($js !== '') {
		print '<script nonce="'.getNonce().'" src="'.dol_buildpath('/dolitalk/js/'.$js, 1).'?v='.((int) @filemtime(dol_buildpath('/dolitalk/js/'.$js, 0))).'"></script>';
	}
	print "</body>\n</html>\n";
	$db->close();
	exit;
}

/**
 * Opened in the browser of another application (a QR code scanner on Android: « ; wv) » in its name): its cookies stay
 * there, and it cannot install DoliTalk
 *
 * @return bool
 */
function dolitalkInAppBrowser()
{
	return (bool) preg_match('/Android.*; wv\)/', isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '');
}

$loginUrl = dol_buildpath('/dolitalk/app.php', 1).'?login=1';

if ($dolitalkWelcome) {
	$html = '<h1>DoliTalk</h1><p>'.$langs->trans('DoliTalkWelcomeText').'</p>';
	if (dolitalkInAppBrowser()) {
		$html .= '<p class="dolitalk-shortwarn">'.$langs->trans('DoliTalkInAppBrowser').'</p>';
	}
	$html .= '<p><a class="button" href="'.$loginUrl.'">'.$langs->trans('DoliTalkWelcomeLogin').'</a></p>';
	$html .= '<p class="opacitymedium">'.$langs->trans('DoliTalkWelcomePair', $langs->transnoentitiesnoconv('DoliTalkSettings'), $langs->transnoentitiesnoconv('DoliTalkPhone')).'</p>';
	dolitalkAppShortPage('DoliTalk', $html);
}

// A phone opens the QR code of pairing: it asks, the user accepts on his computer, the phone gets its device
if ($dolitalkPairing) {
	if (!DoliTalkAccess::serving() || !dolitalkDevicesOn()) {
		dolitalkAppShortPage('DoliTalk', '<h1>DoliTalk</h1><p>'.$langs->trans('DoliTalkPairOff').'</p>');
	}
	$msgs = array('ask' => 'DoliTalkPairAsking', 'wait' => 'DoliTalkPairWaiting', 'ok' => 'DoliTalkPairDone', 'refused' => 'DoliTalkPairRefused', 'invalid' => 'DoliTalkPairInvalid', 'expired' => 'DoliTalkPairExpired');
	$data = array('url' => dol_buildpath('/dolitalk/ajax/pair.php', 1), 'pair' => GETPOST('pair', 'aZ09'), 'e' => (string) ((int) $conf->entity));
	foreach ($msgs as $k => $key) {
		$data['msg-'.$k] = $langs->transnoentitiesnoconv($key);
	}
	// Paired in the browser of a scanner, the device would stay there: said before the pairing
	$warn = dolitalkInAppBrowser() ? '<p class="dolitalk-shortwarn">'.$langs->trans('DoliTalkInAppBrowser').'</p>' : '';
	dolitalkAppShortPage($langs->trans('DoliTalkPairTitle'), '<h1>'.$langs->trans('DoliTalkPairTitle').'</h1>'.$warn.'<p class="dolitalk-pairstate">'.$langs->trans('DoliTalkPairAsking').'</p>', 'pair.js', $data);
}

// A trusted device: the door of the brick, or a page saying it is no longer connected
if ($dolitalkDevice) {
	$user = dolitalkDeviceLogin();
	if (!$user) {
		dolitalkAppShortPage('DoliTalk', '<h1>DoliTalk</h1><p>'.$langs->trans('DoliTalkDeviceGone').'</p><p><a class="button" href="'.$loginUrl.'">'.$langs->trans('DoliTalkDeviceLogin').'</a></p>');
	}
}

// The application is the messaging: the threads of the cards are read on their cards
if (!DoliTalkAccess::can($user, 'messaging')) {
	accessforbidden($langs->trans('DoliTalkAppNoRight'));
}
if ((int) DOL_VERSION < 24 && !isModEnabled('backportdolcontext')) {
	accessforbidden($langs->trans('DoliTalkNeedsJsContext'));
}

$head = dolitalkAppHead();

if ($dolitalkDevice) {
	// A trusted device: a head of its own, no code of the other modules runs with its user (audit RLTM-008)
	dolitalkClosedHead('DoliTalk', $head);
} else {
	// Dolibarr prints its own manifest and icon first, and the browser takes the first manifest: the application would
	// be installed as « Dolibarr ». They are taken out of this page only (no hook for it in Dolibarr 18).
	ob_start();
	top_htmlhead($head, 'DoliTalk');
	$htmlhead = (string) ob_get_clean();
	$htmlhead = (string) preg_replace('#<link rel="manifest" href="[^"]*/theme/[^"]*manifest\.json\.php"\s*/?>\s*#', '', $htmlhead);
	$htmlhead = (string) preg_replace('#<link rel="shortcut icon"[^>]*>\s*#', '', $htmlhead);
	print $htmlhead;
}

print '<body class="dolitalk-apppage">'."\n";
print '<noscript>'.$langs->trans('DoliTalkAppNoScript').'</noscript>'."\n";
// The script builds the application in the page, its panel taking the whole window
print ActionsDoliTalk::clientScripts($db, $user, true, $dolitalkDevice ? false : DoliTalkAccess::can($user, 'threads'), array(
	'talk.app' => 1,
	// Opened by a notification on a conversation
	'talk.openConv' => GETPOSTINT('c'),
	// A trusted device: its calls carry the header of DoliTalk instead of a CSRF token
	'talk.device' => $dolitalkDevice ? 1 : 0,
));
if ($dolitalkDevice) {
	// No session: nothing of the other modules is printed for a device. Web Push of the brick through the calls of
	// DoliTalk (its own endpoint needs a session).
	if (dolitalkWebPushActive()) {
		$wvars = array(
			'webpush.key' => DoliRealtimeWebPush::publicKey(),
			'webpush.url' => dol_buildpath('/dolitalk/ajax/talk.php', 1),
			'webpush.prefix' => 'wp',
			'webpush.header' => 'X-Talk-Device',
			'webpush.worker' => dol_buildpath('/dolirealtime/js/webpush-sw.js', 1),
		);
		print '<script nonce="'.getNonce().'">Dolibarr.setContextVars('.json_encode($wvars, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');</script>'."\n";
		print '<script nonce="'.getNonce().'" src="'.dol_buildpath('/dolirealtime/js/webpush.js', 1).'?v='.((int) @filemtime(dol_buildpath('/dolirealtime/js/webpush.js', 0))).'"></script>'."\n";
	}
} else {
	// Scripts of the end of a page (the real time service prints its tool there)
	printCommonFooter('private');
}
print "</body>\n</html>\n";

$db->close();
