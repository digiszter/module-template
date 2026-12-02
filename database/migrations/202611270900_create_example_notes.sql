-- The example_notes module package's first migration: its notes table (1.0.0). Its migrations are its schema: a fresh
-- installation runs them after the core's schema, `php bin/migrate.php apply` the pending ones.

SET NAMES utf8mb4;

CREATE TABLE `example_notes` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_hungarian_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_hungarian_ci;
