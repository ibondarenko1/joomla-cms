--
-- Add the storage for the rate limiters
--
CREATE TABLE IF NOT EXISTS "#__rate_limits" (
  "id" character(64) NOT NULL,
  "state" text NOT NULL,
  "expires" bigint NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX "#__rate_limits_idx_expires" ON "#__rate_limits" ("expires");

--
-- Insert the rate limit plugin for logins
--
INSERT INTO "#__extensions" ("package_id", "name", "type", "element", "folder", "client_id", "enabled", "access", "protected", "locked", "manifest_cache", "params", "custom_data", "ordering", "state")
SELECT 0, 'plg_authentication_ratelimit', 'plugin', 'ratelimit', 'authentication', 0, 0, 1, 0, 1, '', '{"account_limit":5,"address_limit":25,"interval":15}', '', 4, 0
WHERE NOT EXISTS (SELECT * FROM "#__extensions" e WHERE e."type" = 'plugin' AND e."element" = 'ratelimit' AND e."folder" = 'authentication' AND e."client_id" = 0);
