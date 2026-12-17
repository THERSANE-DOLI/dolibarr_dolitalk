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

-- Presence and status chosen by a user, per entity. Only the last activity is kept (no history).
-- status: '' automatic, away, busy, invisible (chosen); status_until: the chosen status ends then (NULL: until changed).
-- last_seen: a tab of Dolibarr or the app is open; last_active: the user moved the mouse or typed.
-- last_active_pc: the same on a computer only (not on a phone): it holds the notifications of the system back.
CREATE TABLE llx_talk_presence(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_user integer NOT NULL,
	status varchar(16) DEFAULT '' NOT NULL,
	status_until datetime DEFAULT NULL,
	message varchar(255) DEFAULT NULL,
	message_until datetime DEFAULT NULL,
	last_seen datetime DEFAULT NULL,
	last_active datetime DEFAULT NULL,
	last_active_pc datetime DEFAULT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
