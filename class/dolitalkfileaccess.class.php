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
 * \file    class/dolitalkfileaccess.class.php
 * \ingroup dolitalk
 * \brief   Read-only access to one file of a conversation, for the viewers of other modules (hook dolitalkFileViewers)
 */

require_once __DIR__.'/dolitalkaccess.class.php';
require_once __DIR__.'/dolitalkconversation.class.php';
require_once __DIR__.'/dolitalkattach.class.php';

/**
 * One file of a conversation, with the same checks as ajax/talk.php (action=file) on every load: direct conversation
 * or group of which the user is a member who did not leave, or thread of a card with its key and the object readable.
 * Nothing is ever written: a file sent in a conversation is not changed.
 */
class DoliTalkFileAccess
{
	/** @var DoliDB */
	protected $db;

	/** @var string Error code: not_found, forbidden, expired, object */
	public $error = '';

	/** @var object|null Row of the file (DoliTalkFile::fetchFile) */
	protected $file = null;

	/** @var array{element:string,id:int,key:string,c:int,file:int} */
	protected $params = array('element' => '', 'id' => 0, 'key' => '', 'c' => 0, 'file' => 0);

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Parameters identifying a file, with their GETPOST() type
	 *
	 * @return array<string,string>
	 */
	public static function requestParams()
	{
		return array('element' => 'aZ09', 'id' => 'int', 'key' => 'alphanohtml', 'c' => 'int', 'file' => 'int');
	}

	/**
	 * Find the file and check that the user may read it now
	 *
	 * @param User                $fuser  User asking for the file
	 * @param array<string,mixed> $params element, id, key (thread of a card) or c (conversation), and file
	 * @return int                        1 if the file may be read, 0 if not found, -1 if forbidden
	 */
	public function load(User $fuser, array $params)
	{
		$this->error = '';
		$this->file = null;
		$this->params = array(
			'element' => isset($params['element']) ? (string) $params['element'] : '',
			'id' => isset($params['id']) ? (int) $params['id'] : 0,
			'key' => isset($params['key']) ? (string) $params['key'] : '',
			'c' => isset($params['c']) ? (int) $params['c'] : 0,
			'file' => isset($params['file']) ? (int) $params['file'] : 0,
		);
		if (!DoliTalkAccess::can($fuser, 'messaging') && !DoliTalkAccess::can($fuser, 'threads')) {
			$this->error = 'forbidden';
			return -1;
		}
		$conv = new DoliTalkConversation($this->db);
		if ($this->params['element'] !== '') {
			$denied = DoliTalkAccess::threadDenied($fuser, $this->params['element'], $this->params['id'], $this->params['key']);
			if ($denied !== '') {
				$this->error = $denied;
				return -1;
			}
			$conversation = $conv->findThread($this->params['element'], $this->params['id']);
		} else {
			$conversation = $conv->forUser($fuser, $this->params['c']);
			if (!$conversation) {
				$this->error = 'forbidden';
				return -1;
			}
		}
		$file = $conversation ? (new DoliTalkFile($this->db))->fetchFile((int) $conversation->rowid, $this->params['file']) : null;
		if (!$file || !is_file($file->path)) {
			$this->error = 'not_found';
			return 0;
		}
		$this->file = $file;

		return 1;
	}

	/**
	 * @return string Name of the file as sent (no directory)
	 */
	public function getFileName()
	{
		return $this->file ? (string) $this->file->filename : '';
	}

	/**
	 * @return string Lower case extension
	 */
	public function getExtension()
	{
		$pos = strrpos($this->getFileName(), '.');

		return $pos === false ? '' : strtolower(substr($this->getFileName(), $pos + 1));
	}

	/**
	 * @return int Size in bytes
	 */
	public function getSize()
	{
		return $this->file ? (int) filesize($this->file->path) : 0;
	}

	/**
	 * @return string Content of the file
	 */
	public function getContent()
	{
		return $this->file ? (string) file_get_contents($this->file->path) : '';
	}

	/**
	 * @return int Last change of the file (timestamp)
	 */
	public function getModifiedTime()
	{
		return $this->file ? (int) filemtime($this->file->path) : 0;
	}

	/**
	 * @return array<string,string|int> Parameters of load() for this file (the empty ones left out)
	 */
	public function getParams()
	{
		return $this->params['element'] !== ''
			? array('element' => $this->params['element'], 'id' => $this->params['id'], 'key' => $this->params['key'], 'file' => $this->params['file'])
			: array('c' => $this->params['c'], 'file' => $this->params['file']);
	}

	/**
	 * @return string Relative address of the download by DoliTalk (checked again there)
	 */
	public function getDownloadUrl()
	{
		if (!$this->file) {
			return '';
		}

		return dol_buildpath('/dolitalk/ajax/talk.php', 1).'?'.http_build_query(array('action' => 'file') + $this->getParams(), '', '&', PHP_QUERY_RFC3986);
	}
}
