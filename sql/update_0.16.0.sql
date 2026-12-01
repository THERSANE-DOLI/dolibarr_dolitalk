-- DoliTalk 0.16.0 (audit DTALK-002): last opening of the card of a thread with a valid key. Run at each activation:
-- the error of a column that exists already is ignored. The followers from before this version get the delay once
-- (date_join before the version), never the ones added later by a mention.
ALTER TABLE llx_talk_member ADD COLUMN date_proof datetime DEFAULT NULL;
UPDATE llx_talk_member SET date_proof = NOW() WHERE date_proof IS NULL AND date_join < '2026-12-02 00:00:00' AND fk_conversation IN (SELECT rowid FROM llx_talk_conversation WHERE type = 'object');
