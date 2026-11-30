-- Copyright (C) 2026	John BOTELLA
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- Files joined to the messages (lot T4b), stored in the directory of documents of the module:
-- <conversation>/<message>/<file name>, served by ajax/talk.php after the checks of the conversation
CREATE TABLE llx_talk_file(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_conversation integer NOT NULL,
	fk_message integer NOT NULL,
	fk_user integer NOT NULL,
	filename varchar(255) NOT NULL,
	mimetype varchar(128) DEFAULT NULL,
	filesize integer DEFAULT 0 NOT NULL,
	is_image smallint DEFAULT 0 NOT NULL,
	datec datetime NOT NULL
) ENGINE=innodb;
