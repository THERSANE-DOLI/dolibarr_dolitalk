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
 * \file    admin/setup.php
 * \ingroup dolitalk
 * \brief   Setup page of DoliTalk
 */

// The version check asked by the browser (TechSane version block): the token of the page stays as it is
if (isset($_GET['action']) && $_GET['action'] === 'versioncheck' && !defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
// Load Dolibarr environment
$res = 0;
// Try main.inc.php into web root known defined into CONTEXT_DOCUMENT_ROOT (not always defined)
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Try main.inc.php into web root detected using web root calculated from SCRIPT_FILENAME
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
// Try main.inc.php using relative path
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Translate $langs
 * @var User $user
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
require_once __DIR__.'/../lib/dolitalk.lib.php';
require_once __DIR__.'/../class/dolitalkaccess.class.php';
require_once __DIR__.'/../class/dolitalkprefs.class.php';
require_once __DIR__.'/../class/dolitalkpresence.class.php';
require_once __DIR__.'/../class/dolitalkretention.class.php';
require_once __DIR__.'/../class/dolitalkcall.class.php';
require_once __DIR__.'/../core/modules/modDoliTalk.class.php';
require_once __DIR__.'/../class/dolitalkversioninfo.class.php';

$langs->loadLangs(array('admin', 'dolitalk@dolitalk'));

$hookmanager->initHooks(array('dolitalksetup', 'globalsetup'));

$action = GETPOST('action', 'aZ09');

if (empty($user->admin)) {
	accessforbidden();
}

if ($action == 'versioncheck') {
	DoliTalkVersionInfo::ajax($db, $langs, (new modDoliTalk($db))->version);
	exit;
}

$formSetup = new FormSetup($db);
// Settings of the whole instance
$formSetup->entity = 0;

// A choice, not the switch of Dolibarr: the switch removes the constant when off, and missing means on
$item = $formSetup->newItem('TALK_THREADS')->setAsSelect(array('1' => $langs->trans('Yes'), '0' => $langs->trans('No')));
$item->nameText = $langs->trans('DoliTalkSetupThreads');
$item->helpText = $langs->trans('DoliTalkSetupThreadsHelp');
$item->defaultFieldValue = '1';
$item = $formSetup->newItem('TALK_SEND_PER_MINUTE');
$item->nameText = $langs->trans('DoliTalkSetupSendPerMinute');
$item->helpText = $langs->trans('DoliTalkSetupSendPerMinuteHelp');
$item->fieldAttr = array('type' => 'number', 'min' => 1, 'max' => 600, 'class' => 'flat width75');
$item->defaultFieldValue = '20';
$item = $formSetup->newItem('TALK_PRESENCE')->setAsSelect(array('1' => $langs->trans('Yes'), '0' => $langs->trans('No')));
$item->nameText = $langs->trans('DoliTalkSetupPresence');
$item->helpText = $langs->trans('DoliTalkSetupPresenceHelp');
$item->defaultFieldValue = '1';
// How long messages are kept: two durations (lot T5)
$keep = array();
foreach (DoliTalkRetention::CHOICES as $days) {
	$keep[(string) $days] = $days ? $langs->trans('DoliTalkKeepDays'.$days) : $langs->trans('DoliTalkKeepForever');
}
$item = $formSetup->newItem('TALK_RETENTION_DAYS')->setAsSelect($keep);
$item->nameText = $langs->trans('DoliTalkSetupRetention');
$item->helpText = $langs->trans('DoliTalkSetupRetentionHelp');
$item->defaultFieldValue = '365';
$item = $formSetup->newItem('TALK_RETENTION_THREADS_DAYS')->setAsSelect($keep);
$item->nameText = $langs->trans('DoliTalkSetupRetentionThreads');
$item->helpText = $langs->trans('DoliTalkSetupRetentionThreadsHelp');
$item->defaultFieldValue = '0';
// Calls by a video service plugged in (lot T8): none by default
$services = array('' => $langs->trans('DoliTalkCallNone'));
foreach (DoliTalkCall::providers() as $code => $prov) {
	$services[$code] = $prov->label();
}
$item = $formSetup->newItem('TALK_CALL_PROVIDER')->setAsSelect($services);
$item->nameText = $langs->trans('DoliTalkSetupCallProvider');
$item->helpText = $langs->trans('DoliTalkSetupCallProviderHelp');
$item->defaultFieldValue = '';
$item = $formSetup->newItem('TALK_JITSI_URL');
$item->nameText = $langs->trans('DoliTalkSetupJitsiUrl');
$item->helpText = $langs->trans('DoliTalkSetupJitsiUrlHelp');
$item->fieldAttr = array('placeholder' => 'https://meet.example.com', 'class' => 'flat minwidth300');
$item = $formSetup->newItem('TALK_JITSI_APPID');
$item->nameText = $langs->trans('DoliTalkSetupJitsiAppId');
$item->helpText = $langs->trans('DoliTalkSetupJitsiAppIdHelp');
$item = $formSetup->newItem('TALK_JITSI_SECRET');
$item->nameText = $langs->trans('DoliTalkSetupJitsiSecret');
$item->helpText = $langs->trans('DoliTalkSetupJitsiSecretHelp');
$item->fieldAttr = array('type' => 'password', 'autocomplete' => 'new-password', 'class' => 'flat minwidth200');

// Installable application (lot T6a, Q25): the QR code to put it on a phone
$item = $formSetup->newItem('TALK_QR_INSTALL')->setAsSelect(array('1' => $langs->trans('Yes'), '0' => $langs->trans('No')));
$item->nameText = $langs->trans('DoliTalkSetupQrInstall');
$item->helpText = $langs->trans('DoliTalkSetupQrInstallHelp');
$item->defaultFieldValue = '1';
$item = $formSetup->newItem('TALK_BUBBLE_X');
$item->nameText = $langs->trans('DoliTalkSetupBubbleX');
$item->helpText = $langs->trans('DoliTalkSetupBubbleXHelp');
$item->fieldAttr = array('type' => 'number', 'min' => 0, 'max' => 2000, 'class' => 'flat width75');
$item->defaultFieldValue = '20';
$item = $formSetup->newItem('TALK_BUBBLE_Y');
$item->nameText = $langs->trans('DoliTalkSetupBubbleY');
$item->helpText = $langs->trans('DoliTalkSetupBubbleYHelp');
$item->fieldAttr = array('type' => 'number', 'min' => 0, 'max' => 2000, 'class' => 'flat width75');
$item->defaultFieldValue = '20';
$item = $formSetup->newItem('TALK_BUBBLE_MOVE')->setAsSelect(array('1' => $langs->trans('Yes'), '0' => $langs->trans('No')));
$item->nameText = $langs->trans('DoliTalkSetupBubbleMove');
$item->helpText = $langs->trans('DoliTalkSetupBubbleMoveHelp');
$item->defaultFieldValue = '1';
// Preview of a new message beside its portrait: the choice of the users who did not choose
$item = $formSetup->newItem('TALK_PREVIEW_DEFAULT')->setAsSelect(array('all' => $langs->trans('DoliTalkPreviewAll'), 'direct' => $langs->trans('DoliTalkPreviewDirect'), 'never' => $langs->trans('DoliTalkPreviewNever')));
$item->nameText = $langs->trans('DoliTalkSetupPreviewDefault');
$item->helpText = $langs->trans('DoliTalkSetupPreviewDefaultHelp');
$item->defaultFieldValue = 'direct';


/*
 * Actions
 */

// The generic save writes every field as posted: the secret of Jitsi is put back below (encrypted, or kept)
$savedJitsiSecret = getDolGlobalString('TALK_JITSI_SECRET');
include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';

if ($action == 'update') {
	dolibarr_set_const($db, 'TALK_THREADS', GETPOSTINT('TALK_THREADS') ? '1' : '0', 'chaine', 0, '', 0);
	$n = GETPOSTINT('TALK_SEND_PER_MINUTE');
	dolibarr_set_const($db, 'TALK_SEND_PER_MINUTE', (string) min(600, max(1, $n ?: 20)), 'chaine', 0, '', 0);
	foreach (array('TALK_BUBBLE_X', 'TALK_BUBBLE_Y') as $k) {
		// Left empty: the default
		dolibarr_set_const($db, $k, (string) (GETPOST($k, 'alphanohtml') === '' ? 20 : min(2000, max(0, GETPOSTINT($k)))), 'chaine', 0, '', 0);
	}
	dolibarr_set_const($db, 'TALK_BUBBLE_MOVE', GETPOSTINT('TALK_BUBBLE_MOVE') ? '1' : '0', 'chaine', 0, '', 0);
	$mode = GETPOST('TALK_PREVIEW_DEFAULT', 'aZ09');
	dolibarr_set_const($db, 'TALK_PREVIEW_DEFAULT', in_array($mode, DoliTalkPrefs::PREVIEW_MODES, true) ? $mode : 'direct', 'chaine', 0, '', 0);
	dolibarr_set_const($db, 'TALK_PRESENCE', GETPOSTINT('TALK_PRESENCE') ? '1' : '0', 'chaine', 0, '', 0);
	dolibarr_set_const($db, 'TALK_QR_INSTALL', GETPOSTINT('TALK_QR_INSTALL') ? '1' : '0', 'chaine', 0, '', 0);
	// Calls: a known service, an https address; the secret kept encrypted, an empty field keeps it
	$service = GETPOST('TALK_CALL_PROVIDER', 'aZ09');
	dolibarr_set_const($db, 'TALK_CALL_PROVIDER', array_key_exists($service, DoliTalkCall::providers()) ? $service : '', 'chaine', 0, '', 0);
	$jitsi = rtrim(trim(GETPOST('TALK_JITSI_URL', 'alphanohtml')), '/');
	if ($jitsi !== '' && !preg_match('#^https://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$#i', $jitsi)) {
		setEventMessages($langs->trans('DoliTalkSetupJitsiUrlBad'), null, 'errors');
		$jitsi = getDolGlobalString('TALK_JITSI_URL');
	}
	dolibarr_set_const($db, 'TALK_JITSI_URL', $jitsi, 'chaine', 0, '', 0);
	dolibarr_set_const($db, 'TALK_JITSI_APPID', trim(GETPOST('TALK_JITSI_APPID', 'alphanohtml')), 'chaine', 0, '', 0);
	$secret = (string) GETPOST('TALK_JITSI_SECRET', 'none');
	if (GETPOST('TALK_JITSI_APPID', 'alphanohtml') === '') {
		// No application id any more: the secret goes with it
		dolibarr_del_const($db, 'TALK_JITSI_SECRET', 0);
	} elseif ($secret !== '') {
		dolibarr_set_const($db, 'TALK_JITSI_SECRET', dolEncrypt($secret), 'chaine', 0, '', 0);
	} elseif ($savedJitsiSecret !== '') {
		dolibarr_set_const($db, 'TALK_JITSI_SECRET', $savedJitsiSecret, 'chaine', 0, '', 0);
	} else {
		dolibarr_del_const($db, 'TALK_JITSI_SECRET', 0);
	}
	foreach (array('TALK_RETENTION_DAYS', 'TALK_RETENTION_THREADS_DAYS') as $k) {
		$days = GETPOSTINT($k);
		dolibarr_set_const($db, $k, (string) (in_array($days, DoliTalkRetention::CHOICES, true) ? $days : 0), 'chaine', 0, '', 0);
	}
}
// On by default: shown as such until the administrator changes it
$formSetup->items['TALK_THREADS']->fieldValue = DoliTalkAccess::threadsOn() ? '1' : '0';
$formSetup->items['TALK_SEND_PER_MINUTE']->fieldValue = (string) max(1, getDolGlobalInt('TALK_SEND_PER_MINUTE', 20));
$place = DoliTalkPrefs::adminPlace();
$formSetup->items['TALK_BUBBLE_X']->fieldValue = (string) $place['x'];
$formSetup->items['TALK_BUBBLE_Y']->fieldValue = (string) $place['y'];
$formSetup->items['TALK_BUBBLE_MOVE']->fieldValue = DoliTalkPrefs::canMove() ? '1' : '0';
$formSetup->items['TALK_PREVIEW_DEFAULT']->fieldValue = DoliTalkPrefs::previewDefault();
$formSetup->items['TALK_PRESENCE']->fieldValue = DoliTalkPresence::shown() ? '1' : '0';
$formSetup->items['TALK_CALL_PROVIDER']->fieldValue = getDolGlobalString('TALK_CALL_PROVIDER');
$formSetup->items['TALK_JITSI_URL']->fieldValue = getDolGlobalString('TALK_JITSI_URL');
$formSetup->items['TALK_JITSI_APPID']->fieldValue = getDolGlobalString('TALK_JITSI_APPID');
// Never shown again: what is set is only told
$formSetup->items['TALK_JITSI_SECRET']->fieldValue = '';
$formSetup->items['TALK_JITSI_SECRET']->fieldOutputOverride = getDolGlobalString('TALK_JITSI_SECRET') !== '' ? $langs->trans('DoliTalkSetupSecretKept') : '';
$formSetup->items['TALK_QR_INSTALL']->fieldValue = getDolGlobalInt('TALK_QR_INSTALL', 1) > 0 ? '1' : '0';
$formSetup->items['TALK_RETENTION_DAYS']->fieldValue = (string) DoliTalkRetention::days(false);
$formSetup->items['TALK_RETENTION_THREADS_DAYS']->fieldValue = (string) DoliTalkRetention::days(true);


/*
 * View
 */

$title = $langs->trans('DoliTalkSetup');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-dolitalk page-admin');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($title, $linkback, 'title_setup');

$head = dolitalkAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $title, -1, 'fa-comments_fas_#2a9d8f');

print DoliTalkVersionInfo::blockHtml($db, $langs, 'DoliTalk', (new modDoliTalk($db))->version, $_SERVER['PHP_SELF'].'?action=versioncheck&token='.newToken());

$blocker = modDoliTalk::activationBlocker();
if ($blocker !== '') {
	print '<div class="'.($blocker === 'DoliTalkCoreModuleActive' ? 'info' : 'error').'">'.$langs->trans($blocker).'</div>';
}

print '<span class="opacitymedium">'.$langs->trans('DoliTalkSetupIntro').'</span><br><br>';

if ($action == 'edit') {
	print $formSetup->generateOutput(true);
} else {
	print $formSetup->generateOutput();
	print '<div class="tabsAction"><a class="butAction" href="'.$_SERVER['PHP_SELF'].'?action=edit&token='.newToken().'">'.$langs->trans('Modify').'</a></div>';
}

print load_fiche_titre($langs->trans('DoliTalkSetupRealtime'), '', '');
print '<div class="'.(dolitalkRealtimeActive() ? 'ok' : 'opacitymedium').'">'.$langs->trans(dolitalkRealtimeActive() ? 'DoliTalkSetupRealtimeOn' : 'DoliTalkSetupRealtimeOff').'</div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
