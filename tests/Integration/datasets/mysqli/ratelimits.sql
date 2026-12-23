DROP TABLE IF EXISTS `#__rate_limits`;

CREATE TABLE IF NOT EXISTS `#__rate_limits` (
  `id` char(64) NOT NULL COMMENT 'Hash of the action and the source',
  `state` text NOT NULL COMMENT 'State of the Symfony limiter',
  `expires` int unsigned NOT NULL COMMENT 'Unix time',
  PRIMARY KEY (`id`),
  KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
