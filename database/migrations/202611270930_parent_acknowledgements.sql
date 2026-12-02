-- 1.1.0: notes meant for the parents, the note keepers (the role of the Visszaigazolások screen) and the parents'
-- acknowledgements. Purely additive: an installation of 1.0.0 keeps its notes.

SET NAMES utf8mb4;

ALTER TABLE `example_notes` ADD COLUMN `for_parents` tinyint(1) NOT NULL DEFAULT '0' AFTER `title`;

CREATE TABLE `example_notes_keepers` (
  `account_id` int NOT NULL,
  PRIMARY KEY (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_hungarian_ci;

CREATE TABLE `example_notes_acks` (
  `note_id` int NOT NULL,
  `parent_id` int NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`note_id`, `parent_id`),
  KEY `parent_id` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_hungarian_ci;
