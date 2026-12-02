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
 * \file    class/dolitalkattach.class.php
 * \ingroup dolitalk
 * \brief   What is joined to a message: reactions and files (lot T4b)
 */

require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';

/**
 * Reactions: one per user and per message, among six codes (like WhatsApp, no picker: John, 2026-11-30). The same one
 * again removes it, another one replaces it. Stored as a code, never as an emoji (the browser draws it).
 */
class DoliTalkReaction
{
	/** The six reactions offered */
	const CODES = array('like', 'love', 'laugh', 'wow', 'sad', 'thanks');

	/** @var DoliDB */
	protected $db;

	/** @var string Error code: bad_value, not_found, archived, sql */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * React to a message, change or remove his reaction
	 *
	 * @param User   $user           User (who may read the conversation: checked by the caller)
	 * @param object $conversation   Row of the conversation
	 * @param int    $messageId      Message
	 * @param string $code           One of CODES, '' to remove his reaction
	 * @return int                   1, < 0 on error
	 */
	public function react(User $user, $conversation, $messageId, $code)
	{
		$this->error = '';
		if ($code !== '' && !in_array($code, self::CODES, true)) {
			$this->error = 'bad_value';
			return -1;
		}
		if (!empty($conversation->archived)) {
			$this->error = 'archived';
			return -1;
		}
		$p = $this->db->prefix();
		$m = $this->db->getRow("SELECT rowid FROM ".$p."talk_message WHERE rowid = ".((int) $messageId)." AND fk_conversation = ".((int) $conversation->rowid)." AND date_delete IS NULL");
		if (!is_object($m)) {
			$this->error = 'not_found';
			return -1;
		}
		$this->db->begin();
		$ok = $this->db->query("DELETE FROM ".$p."talk_reaction WHERE fk_message = ".((int) $messageId)." AND fk_user = ".((int) $user->id));
		if ($ok && $code !== '') {
			$ok = $this->db->query("INSERT INTO ".$p."talk_reaction (fk_message, fk_user, code, datec) VALUES (".((int) $messageId).", ".((int) $user->id).", '".$this->db->escape($code)."', '".$this->db->idate(dol_now())."')");
		}
		if (!$ok) {
			$this->db->rollback();
			$this->error = 'sql';
			return -1;
		}
		$this->db->commit();

		return 1;
	}

	/**
	 * Reactions of some messages
	 *
	 * @param int[] $messageIds Messages
	 * @return array<int,array<string,int[]>> Message => code => users, in the order of CODES
	 */
	public function forMessages(array $messageIds)
	{
		$ids = array_filter(array_map('intval', $messageIds));
		if (!$ids) {
			return array();
		}
		$rows = $this->db->getRows("SELECT fk_message, fk_user, code FROM ".$this->db->prefix()."talk_reaction WHERE fk_message IN (".implode(',', $ids).") ORDER BY rowid LIMIT 10000");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[(int) $r->fk_message][(string) $r->code][] = (int) $r->fk_user;
		}
		foreach ($out as $mid => $codes) {
			$sorted = array();
			foreach (self::CODES as $c) {
				if (isset($codes[$c])) {
					$sorted[$c] = $codes[$c];
				}
			}
			$out[$mid] = $sorted;
		}

		return $out;
	}

	/**
	 * @param int $messageId Message removed
	 * @return void
	 */
	public function deleteForMessage($messageId)
	{
		$this->db->query("DELETE FROM ".$this->db->prefix()."talk_reaction WHERE fk_message = ".((int) $messageId));
	}
}

/**
 * Files joined to a message, as Dolibarr does for its documents (John, 2026-11-30): size at most of the setup of
 * Dolibarr (MAIN_UPLOAD_DOC, and PHP), its checks of dol_move_uploaded_file() (antivirus when set, « .noexe » added to
 * files with executable content, hooks moveUploadedFile). Images get a thumbnail. Removed with their message.
 *
 * Stored in <documents of the module>/<conversation>/<message>/, never served by document.php: ajax/talk.php checks
 * the conversation first (member, or key and rights of the card), then sends the file. Only images are shown in the
 * page; every other file is downloaded.
 */
class DoliTalkFile
{
	/** Files of one message at most */
	const MAX_FILES = 10;

	/** Side of the thumbnails, in pixels */
	const THUMB = 480;

	/** Image types shown in the page (anything else is downloaded, SVG included) */
	const INLINE_TYPES = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');

	/** @var DoliDB */
	protected $db;

	/** @var string Error code (too_many, too_big, upload_off, upload, ...) or message of Dolibarr */
	public $error = '';

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @return int Size of a file at most, in Kb (setup of Dolibarr and of PHP); 0: sending files is off
	 */
	public static function maxKb()
	{
		$sizes = getMaxFileSizeArray();

		return max(0, (int) $sizes['maxmin']);
	}

	/**
	 * @return string Directory of the documents of the module, for the current entity
	 */
	public static function root()
	{
		global $conf;

		if (!empty($conf->dolitalk->multidir_output[$conf->entity])) {
			return $conf->dolitalk->multidir_output[$conf->entity];
		}
		if (!empty($conf->dolitalk->dir_output)) {
			return $conf->dolitalk->dir_output;
		}

		return DOL_DATA_ROOT.((int) $conf->entity > 1 ? '/'.((int) $conf->entity) : '').'/dolitalk';
	}

	/**
	 * @param int $conversationId Conversation
	 * @param int $messageId      Message
	 * @return string             Directory of the files of a message
	 */
	public static function dir($conversationId, $messageId)
	{
		return self::root().'/'.((int) $conversationId).'/'.((int) $messageId);
	}

	/**
	 * Files sent with a message, from $_FILES[name] (one or several), checked before anything is written
	 *
	 * @param array<string,mixed>|null $upload Entry of $_FILES
	 * @return array<int,array{name:string,tmp:string,size:int,error:int}>|null Null on error ($this->error)
	 */
	public function received($upload)
	{
		$this->error = '';
		if (empty($upload) || !isset($upload['name'])) {
			return array();
		}
		$list = array();
		$names = (array) $upload['name'];
		foreach ($names as $i => $name) {
			$list[] = array(
				'name' => (string) $name,
				'tmp' => (string) ((array) $upload['tmp_name'])[$i],
				'size' => (int) ((array) $upload['size'])[$i],
				'error' => (int) ((array) $upload['error'])[$i],
			);
		}
		$list = array_values(array_filter($list, function ($f) {
			return $f['name'] !== '' || $f['error'] !== UPLOAD_ERR_NO_FILE;
		}));
		if (!$list) {
			return array();
		}
		$max = self::maxKb();
		if ($max <= 0) {
			$this->error = 'upload_off';
			return null;
		}
		if (count($list) > self::MAX_FILES) {
			$this->error = 'too_many';
			return null;
		}
		foreach ($list as $f) {
			if (in_array($f['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true) || $f['size'] > $max * 1024) {
				$this->error = 'too_big';
				return null;
			}
			if ($f['error'] !== UPLOAD_ERR_OK) {
				$this->error = 'upload';
				return null;
			}
		}

		return $list;
	}

	/**
	 * Store the files of a message (after its row is written)
	 *
	 * @param User                                                         $user           Author
	 * @param int                                                          $conversationId Conversation
	 * @param int                                                          $messageId      Message
	 * @param array<int,array{name:string,tmp:string,size:int,error:int}> $files          Files of received()
	 * @return int                                                                         Files stored, < 0 on error (nothing kept)
	 */
	public function store(User $user, $conversationId, $messageId, array $files)
	{
		global $conf;

		$this->error = '';
		$dir = self::dir($conversationId, $messageId);
		if (dol_mkdir($dir) < 0) {
			$this->error = 'ErrorFailedToCreateDir';
			return -1;
		}
		$taken = array();
		foreach ($files as $f) {
			// No emoji in the name: it is a path on the disk and a utf8 column
			$name = dol_sanitizeFileName((string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', basename($f['name'])));
			if ($name === '' || $name[0] === '.') {
				$name = 'file'.$name;
			}
			// Two files of the same name in one message: the second one gets a number
			$base = $name;
			$n = 1;
			while (isset($taken[strtolower($name)])) {
				$dot = strrpos($base, '.');
				$name = $dot ? substr($base, 0, $dot).'-'.(++$n).substr($base, $dot) : $base.'-'.(++$n);
			}
			$taken[strtolower($name)] = 1;
			$dest = $dir.'/'.$name;
			$res = dol_move_uploaded_file($f['tmp'], $dest, 0, 0, $f['error'], 0, 'files', $dir);
			if (!is_numeric($res) || (int) $res <= 0) {
				$this->error = is_numeric($res) ? 'upload' : (string) $res;
				dol_delete_dir_recursive($dir);
				return -1;
			}
			// Dolibarr may have added « .noexe » to a file with executable content
			if (!file_exists($dest) && file_exists($dest.'.noexe')) {
				$name .= '.noexe';
				$dest .= '.noexe';
			}
			$mime = (string) dol_mimetype($name);
			$image = in_array($mime, self::INLINE_TYPES, true) && image_format_supported($name) > 0;
			if ($image) {
				vignette($dest, self::THUMB, self::THUMB, '_small', 70, 'thumbs');
			}
			$sql = "INSERT INTO ".$this->db->prefix()."talk_file (fk_conversation, fk_message, fk_user, filename, mimetype, filesize, is_image, datec) VALUES ("
				.((int) $conversationId).", ".((int) $messageId).", ".((int) $user->id).", '".$this->db->escape($name)."', '".$this->db->escape($mime)."', ".((int) dol_filesize($dest)).", ".($image ? 1 : 0).", '".$this->db->idate(dol_now())."')";
			if (!$this->db->query($sql)) {
				$this->error = 'sql';
				dol_delete_dir_recursive($dir);
				return -1;
			}
		}

		return count($files);
	}

	/**
	 * Files of some messages
	 *
	 * @param int[] $messageIds Messages
	 * @return array<int,array<int,array{id:int,name:string,size:int,mime:string,image:bool}>> Message => files
	 */
	public function forMessages(array $messageIds)
	{
		$ids = array_filter(array_map('intval', $messageIds));
		if (!$ids) {
			return array();
		}
		$rows = $this->db->getRows("SELECT rowid, fk_message, filename, mimetype, filesize, is_image FROM ".$this->db->prefix()."talk_file WHERE fk_message IN (".implode(',', $ids).") ORDER BY rowid LIMIT 5000");
		$out = array();
		foreach (is_array($rows) ? $rows : array() as $r) {
			$out[(int) $r->fk_message][] = array('id' => (int) $r->rowid, 'name' => (string) $r->filename, 'size' => (int) $r->filesize, 'mime' => (string) $r->mimetype, 'image' => (int) $r->is_image > 0);
		}

		return $out;
	}

	/** Files of a conversation by page (list « All the files », 0.21.0) */
	const PAGE = 30;

	/**
	 * Files of a conversation, the most recent first, those of the removed messages left out (0.21.0)
	 *
	 * @param int $conversationId Conversation (its access checked by the caller)
	 * @param int $before         Files before this one (0: from the most recent)
	 * @return array{total:int,files:array<int,array{id:int,name:string,size:int,mime:string,image:bool,m:int,u:int,at:int}>,more:bool}
	 */
	public function forConversation($conversationId, $before = 0)
	{
		$p = $this->db->prefix();
		$where = " FROM ".$p."talk_file as f INNER JOIN ".$p."talk_message as msg ON msg.rowid = f.fk_message AND msg.date_delete IS NULL"
			." WHERE f.fk_conversation = ".((int) $conversationId);
		$count = $this->db->getRow("SELECT COUNT(f.rowid) AS n".$where);
		$rows = $this->db->getRows("SELECT f.rowid, f.fk_message, f.fk_user, f.filename, f.mimetype, f.filesize, f.is_image, f.datec".$where
			.((int) $before > 0 ? " AND f.rowid < ".((int) $before) : '')." ORDER BY f.rowid DESC LIMIT ".(self::PAGE + 1));
		$rows = is_array($rows) ? $rows : array();
		$files = array();
		foreach (array_slice($rows, 0, self::PAGE) as $r) {
			$files[] = array('id' => (int) $r->rowid, 'name' => (string) $r->filename, 'size' => (int) $r->filesize, 'mime' => (string) $r->mimetype, 'image' => (int) $r->is_image > 0,
				'm' => (int) $r->fk_message, 'u' => (int) $r->fk_user, 'at' => (int) $this->db->jdate($r->datec));
		}

		return array('total' => is_object($count) ? (int) $count->n : 0, 'files' => $files, 'more' => count($rows) > self::PAGE);
	}

	/**
	 * A file of a conversation
	 *
	 * @param int $conversationId Conversation
	 * @param int $fileId         File
	 * @return object|null        Row, with the path of the file (path) and of its thumbnail (thumb)
	 */
	public function fetchFile($conversationId, $fileId)
	{
		$row = $this->db->getRow("SELECT f.rowid, f.fk_conversation, f.fk_message, f.filename, f.mimetype, f.filesize, f.is_image FROM ".$this->db->prefix()."talk_file as f"
			." INNER JOIN ".$this->db->prefix()."talk_message as m ON m.rowid = f.fk_message AND m.date_delete IS NULL"
			." WHERE f.rowid = ".((int) $fileId)." AND f.fk_conversation = ".((int) $conversationId));
		if (!is_object($row)) {
			return null;
		}
		$dir = self::dir((int) $row->fk_conversation, (int) $row->fk_message);
		$row->path = $dir.'/'.$row->filename;
		$dot = strrpos($row->filename, '.');
		$row->thumb = $dir.'/thumbs/'.($dot ? substr($row->filename, 0, $dot).'_small'.substr($row->filename, $dot) : $row->filename.'_small');

		return $row;
	}

	/**
	 * Remove the files of a message (message removed)
	 *
	 * @param int $conversationId Conversation
	 * @param int $messageId      Message
	 * @return void
	 */
	public function deleteForMessage($conversationId, $messageId)
	{
		$this->db->query("DELETE FROM ".$this->db->prefix()."talk_file WHERE fk_message = ".((int) $messageId)." AND fk_conversation = ".((int) $conversationId));
		$dir = self::dir($conversationId, $messageId);
		if (is_dir($dir)) {
			dol_delete_dir_recursive($dir);
		}
		// The directory of the conversation goes when its last message with files goes
		$parent = dirname($dir);
		if (is_dir($parent) && count((array) scandir($parent)) <= 2) {
			@rmdir($parent);
		}
	}
}
