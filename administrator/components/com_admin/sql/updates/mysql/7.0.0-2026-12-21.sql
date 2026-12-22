CREATE TABLE IF NOT EXISTS `#__rate_limit` (
  bucket_id CHAR(64) NOT NULL PRIMARY KEY,
  stamps TEXT NOT NULL,
  expires_at BIGINT NOT NULL,
  KEY idx_rate_limit_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `#__extensions` (`package_id`, `name`, `type`, `element`, `folder`, `client_id`, `enabled`, `access`, `protected`, `locked`, `manifest_cache`, `params`, `custom_data`, `ordering`, `state`)
SELECT 0, 'plg_system_contactquota', 'plugin', 'contactquota', 'system', 0, 0, 1, 0, 1, '', '{}', '', 0, 0
WHERE NOT EXISTS (SELECT 1 FROM `#__extensions` WHERE `type` = 'plugin' AND `element` = 'contactquota' AND `folder` = 'system' AND `client_id` = 0);
