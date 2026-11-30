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

-- Reactions to the messages (lot T4b): one per user and per message, a code among six (never the emoji itself:
-- like, love, laugh, wow, sad, thanks)
CREATE TABLE llx_talk_reaction(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_message integer NOT NULL,
	fk_user integer NOT NULL,
	code varchar(16) NOT NULL,
	datec datetime NOT NULL
) ENGINE=innodb;
