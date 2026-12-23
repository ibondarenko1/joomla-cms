--
-- Add the storage for the rate limiters
--
CREATE TABLE IF NOT EXISTS `#__rate_limits` (
  `id` char(64) NOT NULL COMMENT 'Hash of the action and the source',
  `state` text NOT NULL COMMENT 'State of the Symfony limiter',
  `expires` int unsigned NOT NULL COMMENT 'Unix time',
  PRIMARY KEY (`id`),
  KEY `idx_expires` (`expires`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

--
-- Insert the rate limit plugin for logins
--
INSERT INTO `#__extensions` (`package_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `protected`, `locked`, `manifest_cache`, `params`, `custom_data`, `ordering`, `state`)
SELECT 0, 'plg_authentication_ratelimit', 'plugin', 'ratelimit', 'authentication', 0, 0, 1, 0, 1, '', '{"account_limit":5,"address_limit":25,"interval":15}', '', 4, 0
WHERE NOT EXISTS (SELECT * FROM `#__extensions` e WHERE e.`type` = 'plugin' AND e.`element` = 'ratelimit' AND e.`folder` = 'authentication' AND e.`client_id` = 0);
