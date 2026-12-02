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
 * \file    class/dolitalkprefs.class.php
 * \ingroup dolitalk
 * \brief   Preferences of a user (place of the bubble, sounds) and defaults of the administrator
 */

/**
 * Preferences of a user, stored as user parameters so that they follow him on every computer:
 * - TALK_BUBBLE: place of the bubble he chose: corner (v top|bottom, h left|right), distance to both edges of the
 *   corner, folded on the edge. Missing: the place set by the administrator.
 * - TALK_SOUNDS: sounds on or off, volume of each sound (0 to 100, 0 = silent).
 * - TALK_PANEL: place of the open panel when he moved it (corner and distances, like the bubble; missing: beside the
 *   bubble) and its size when he changed it (width, height; missing: the default size).
 * - TALK_PREVIEW: preview of a new message beside its portrait (all, direct: direct conversations and mentions, never)
 *   and the conversations without preview. Missing: the choice of the administrator (TALK_PREVIEW_DEFAULT).
 * - TALK_INBOX: DoliTalk in the application of the module Inbox (0.18.0): shown there (on) and the number of unread
 *   messages on its icon (count, else a dot). Missing: both on.
 *
 * Settings of the administrator (whole instance): TALK_BUBBLE_X and TALK_BUBBLE_Y, distance of the bubble to the
 * bottom left corner; TALK_BUBBLE_MOVE, the users may move it (on by default); TALK_PREVIEW_DEFAULT, preview of the
 * messages of the users who did not choose.
 */
class DoliTalkPrefs
{
	/** Sounds and their volume by default */
	// mention: « @you » in a group or a thread, in place of the sound of the group (lot T4a)
	// call: ring of a call (lot T8)
	const SOUNDS = array('direct' => 70, 'group' => 50, 'mention' => 80, 'call' => 80);

	/** Names of the preferences => user parameter */
	const PARAMS = array('bubble' => 'TALK_BUBBLE', 'sounds' => 'TALK_SOUNDS', 'panel' => 'TALK_PANEL', 'preview' => 'TALK_PREVIEW', 'emoji' => 'TALK_EMOJI', 'inbox' => 'TALK_INBOX');

	/** Previews of the messages beside the portraits: every conversation, direct ones and mentions, none */
	const PREVIEW_MODES = array('all', 'direct', 'never');

	/** Conversations without preview, at most */
	const PREVIEW_OFF_MAX = 300;

	/** @var int Emojis kept as the recent ones of the picker */
	const EMOJI_RECENT_MAX = 24;

	/**
	 * @return string Preview of the messages chosen by the administrator for everyone (TALK_PREVIEW_DEFAULT, direct)
	 */
	public static function previewDefault()
	{
		$mode = getDolGlobalString('TALK_PREVIEW_DEFAULT', 'direct');

		return in_array($mode, self::PREVIEW_MODES, true) ? $mode : 'direct';
	}

	/**
	 * @return bool The users may move the bubble (TALK_BUBBLE_MOVE, on by default)
	 */
	public static function canMove()
	{
		return getDolGlobalInt('TALK_BUBBLE_MOVE', 1) > 0;
	}

	/**
	 * @return array{v:string,h:string,x:int,y:int} Place set by the administrator
	 */
	public static function adminPlace()
	{
		return array('v' => 'bottom', 'h' => 'left', 'x' => min(2000, max(0, getDolGlobalInt('TALK_BUBBLE_X', 20))), 'y' => min(2000, max(0, getDolGlobalInt('TALK_BUBBLE_Y', 20))));
	}

	/**
	 * Check a preference sent by the browser
	 *
	 * @param string $name  bubble, sounds, panel, preview, emoji or inbox
	 * @param string $json  Value as JSON ('' to go back to the default)
	 * @return string|null  Value cleaned, as JSON ('' for the default), null when refused
	 */
	public static function check($name, $json)
	{
		if (!isset(self::PARAMS[$name])) {
			return null;
		}
		if ($json === '') {
			return '';
		}
		// The list of the conversations without preview is the only long one
		if (strlen($json) > ($name === 'preview' || $name === 'emoji' ? 4000 : 500)) {
			return null;
		}
		$v = json_decode($json, true);
		if (!is_array($v)) {
			return null;
		}
		if ($name === 'panel') {
			// Place (detached from the bubble) and size, each one optional
			$out = array();
			if (isset($v['v']) || isset($v['h'])) {
				if (!in_array($v['v'] ?? '', array('top', 'bottom'), true) || !in_array($v['h'] ?? '', array('left', 'right'), true)) {
					return null;
				}
				$out = array('v' => $v['v'], 'h' => $v['h'], 'x' => min(5000, max(0, (int) ($v['x'] ?? 0))), 'y' => min(5000, max(0, (int) ($v['y'] ?? 0))));
			}
			if (isset($v['width'])) {
				$out['width'] = min(4000, max(320, (int) $v['width']));
			}
			if (isset($v['height'])) {
				$out['height'] = min(3000, max(360, (int) $v['height']));
			}
			if (!$out) {
				return '';
			}
		} elseif ($name === 'preview') {
			if (!in_array($v['mode'] ?? '', self::PREVIEW_MODES, true)) {
				return null;
			}
			$off = array();
			foreach ((isset($v['off']) && is_array($v['off']) ? $v['off'] : array()) as $id) {
				if ((int) $id > 0) {
					$off[(int) $id] = (int) $id;
				}
			}
			$out = array('mode' => $v['mode'], 'off' => array_slice(array_values($off), -self::PREVIEW_OFF_MAX));
		} elseif ($name === 'emoji') {
			// smileys: typed smileys turned into emojis; recent: the last ones chosen, kept as \u escapes in the JSON
			$recent = array();
			foreach ((isset($v['recent']) && is_array($v['recent']) ? $v['recent'] : array()) as $e) {
				// An emoji only: a few characters, no letter, no space, no markup
				if (is_string($e) && $e !== '' && strlen($e) <= 32 && !preg_match('/[a-zA-Z\s<>&"\'\\\\]/', $e) && preg_match('//u', $e) && !in_array($e, $recent, true)) {
					$recent[] = $e;
				}
			}
			$out = array('smileys' => isset($v['smileys']) && empty($v['smileys']) ? 0 : 1, 'recent' => array_slice($recent, 0, self::EMOJI_RECENT_MAX));
		} elseif ($name === 'inbox') {
			$out = array('on' => isset($v['on']) && empty($v['on']) ? 0 : 1, 'count' => isset($v['count']) && empty($v['count']) ? 0 : 1);
		} elseif ($name === 'bubble') {
			if (!in_array($v['v'] ?? '', array('top', 'bottom'), true) || !in_array($v['h'] ?? '', array('left', 'right'), true)) {
				return null;
			}
			$out = array('v' => $v['v'], 'h' => $v['h'], 'x' => min(5000, max(0, (int) ($v['x'] ?? 0))), 'y' => min(5000, max(0, (int) ($v['y'] ?? 0))), 'fold' => empty($v['fold']) ? 0 : 1);
		} else {
			// notify: notifications of the browser, asked by the user himself (off by default, lot T5)
			$out = array('on' => empty($v['on']) ? 0 : 1, 'notify' => empty($v['notify']) ? 0 : 1);
			foreach (self::SOUNDS as $sound => $default) {
				$out[$sound] = min(100, max(0, isset($v[$sound]) ? (int) $v[$sound] : $default));
			}
		}

		return (string) json_encode($out);
	}

	/**
	 * Save a preference of a user (checked by check())
	 *
	 * @param DoliDB $db    Database handler
	 * @param User   $user  User
	 * @param string $name  bubble, sounds or panel
	 * @param string $value Value from check()
	 * @return int          > 0 if OK, < 0 on error
	 */
	public static function save($db, User $user, $name, $value)
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';

		return dol_set_user_param($db, $conf, $user, array(self::PARAMS[$name] => $value));
	}

	/**
	 * Preferences of a user, with the defaults
	 *
	 * @param User $user User
	 * @return array{bubble:array<string,mixed>|null,sounds:array<string,int>,panel:array<string,mixed>|null,preview:array{mode:string,off:int[]},emoji:array{smileys:int,recent:string[]},inbox:array{on:int,count:int}}
	 */
	public static function read(User $user)
	{
		$bubble = null;
		$raw = isset($user->conf->TALK_BUBBLE) ? (string) $user->conf->TALK_BUBBLE : '';
		if ($raw !== '') {
			$clean = self::check('bubble', $raw);
			$bubble = $clean ? json_decode($clean, true) : null;
			// Moving forbidden by the administrator: his place, folding stays a choice of the user
			if ($bubble && !self::canMove()) {
				$bubble = self::adminPlace() + array('fold' => $bubble['fold']);
			}
		}
		$sounds = array('on' => 1, 'notify' => 0) + self::SOUNDS;
		$raw = isset($user->conf->TALK_SOUNDS) ? (string) $user->conf->TALK_SOUNDS : '';
		if ($raw !== '') {
			$clean = self::check('sounds', $raw);
			$sounds = $clean ? json_decode($clean, true) : $sounds;
		}

		$panel = null;
		$raw = isset($user->conf->TALK_PANEL) ? (string) $user->conf->TALK_PANEL : '';
		if ($raw !== '') {
			$clean = self::check('panel', $raw);
			$panel = $clean ? json_decode($clean, true) : null;
		}

		$preview = array('mode' => self::previewDefault(), 'off' => array());
		$raw = isset($user->conf->TALK_PREVIEW) ? (string) $user->conf->TALK_PREVIEW : '';
		if ($raw !== '') {
			$clean = self::check('preview', $raw);
			$preview = $clean ? json_decode($clean, true) : $preview;
		}

		$emoji = array('smileys' => 1, 'recent' => array());
		$raw = isset($user->conf->TALK_EMOJI) ? (string) $user->conf->TALK_EMOJI : '';
		if ($raw !== '') {
			$clean = self::check('emoji', $raw);
			$emoji = $clean ? json_decode($clean, true) : $emoji;
		}

		$inbox = array('on' => 1, 'count' => 1);
		$raw = isset($user->conf->TALK_INBOX) ? (string) $user->conf->TALK_INBOX : '';
		if ($raw !== '') {
			$clean = self::check('inbox', $raw);
			$inbox = $clean ? json_decode($clean, true) : $inbox;
		}

		return array('bubble' => $bubble, 'sounds' => $sounds, 'panel' => $panel, 'preview' => $preview, 'emoji' => $emoji, 'inbox' => $inbox);
	}
}
