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

-- Messages: plain text only (no HTML stored), escaped when shown. date_delete: removed by its author, text emptied.
CREATE TABLE llx_talk_message(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_conversation integer NOT NULL,
	fk_user integer NOT NULL,
	body text,
	fk_reply_to integer DEFAULT NULL,
	datec datetime NOT NULL,
	date_edit datetime DEFAULT NULL,
	date_delete datetime DEFAULT NULL
) ENGINE=innodb;
