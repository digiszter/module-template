-- 1.2.0: the notes of the integration function example_notes.note_feed keep their external key
-- (<instance>:<the outside system's id>): a message seen again is a duplicate. Purely additive: the own notes have none.

SET NAMES utf8mb4;

ALTER TABLE `example_notes`
  ADD COLUMN `external_key` varchar(170) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL AFTER `for_parents`,
  ADD UNIQUE KEY `external_key` (`external_key`);
