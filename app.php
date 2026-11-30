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

$langs->loadLangs(array('dolitalk@dolitalk'));

// The application is the messaging: the threads of the cards are read on their cards
if (!DoliTalkAccess::can($user, 'messaging')) {
	accessforbidden($langs->trans('DoliTalkAppNoRight'));
}
if ((int) DOL_VERSION < 24 && !isModEnabled('backportdolcontext')) {
	accessforbidden($langs->trans('DoliTalkNeedsJsContext'));
}

$base = dol_buildpath('/dolitalk/', 1);
// Manifest of DoliTalk (its own name, icon and scope: never the one of Dolibarr), icons for the phones
$head = '<link rel="manifest" href="'.$base.'manifest.json">'."\n"
	.'<meta name="theme-color" content="#263c5c">'."\n"
	.'<meta name="mobile-web-app-capable" content="yes">'."\n"
	.'<meta name="apple-mobile-web-app-capable" content="yes">'."\n"
	.'<meta name="apple-mobile-web-app-title" content="DoliTalk">'."\n"
	.'<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">'."\n"
	.'<link rel="apple-touch-icon" href="'.$base.'img/app-180.png">'."\n"
	.'<link rel="icon" type="image/png" sizes="192x192" href="'.$base.'img/app-192.png">'."\n";

// Dolibarr prints its own manifest and icon first, and the browser takes the first manifest: the application would be
// installed as « Dolibarr ». They are taken out of this page only (no hook for it in Dolibarr 18).
ob_start();
top_htmlhead($head, 'DoliTalk');
$htmlhead = (string) ob_get_clean();
$htmlhead = (string) preg_replace('#<link rel="manifest" href="[^"]*/theme/[^"]*manifest\.json\.php"\s*/?>\s*#', '', $htmlhead);
$htmlhead = (string) preg_replace('#<link rel="shortcut icon"[^>]*>\s*#', '', $htmlhead);
print $htmlhead;

print '<body class="dolitalk-apppage">'."\n";
print '<noscript>'.$langs->trans('DoliTalkAppNoScript').'</noscript>'."\n";
// The script builds the application in the page, its panel taking the whole window
print ActionsDoliTalk::clientScripts($db, $user, true, DoliTalkAccess::can($user, 'threads'), array(
	'talk.app' => 1,
	// Opened by a notification on a conversation
	'talk.openConv' => GETPOSTINT('c'),
));
// Scripts of the end of a page (the real time service prints its tool there)
printCommonFooter('private');
print "</body>\n</html>\n";

$db->close();
