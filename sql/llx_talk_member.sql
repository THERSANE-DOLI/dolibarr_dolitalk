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

-- Members of a conversation. For the thread of a card, a row is made at the first action of the user (write, read,
-- follow, mention): read state and notifications. date_left: he left, never added back by a synchronisation.
-- date_proof: last opening of the card with a valid key (objects out of the common list keep their thread 7 days).
CREATE TABLE llx_talk_member(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	fk_conversation integer NOT NULL,
	fk_user integer NOT NULL,
	role varchar(16) DEFAULT 'member' NOT NULL,
	source varchar(16) DEFAULT 'manual' NOT NULL,
	date_join datetime NOT NULL,
	date_left datetime DEFAULT NULL,
	left_reason varchar(16) DEFAULT NULL,
	fk_last_read integer DEFAULT 0 NOT NULL,
	muted smallint DEFAULT 0 NOT NULL,
	following smallint DEFAULT 0 NOT NULL,
	date_proof datetime DEFAULT NULL
) ENGINE=innodb;
