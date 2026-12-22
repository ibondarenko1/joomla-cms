CREATE TABLE IF NOT EXISTS "#__rate_limit" (
  bucket_id CHAR(64) NOT NULL PRIMARY KEY,
  stamps TEXT NOT NULL,
  expires_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS "#__rate_limit_expiry" ON "#__rate_limit" (expires_at);

INSERT INTO "#__extensions" ("package_id", "name", "type", "element", "folder", "client_id", "enabled", "access", "protected", "locked", "manifest_cache", "params", "custom_data", "ordering", "state")
SELECT 0, 'plg_system_contactquota', 'plugin', 'contactquota', 'system', 0, 0, 1, 0, 1, '', '{}', '', 0, 0
WHERE NOT EXISTS (SELECT 1 FROM "#__extensions" WHERE "type" = 'plugin' AND "element" = 'contactquota' AND "folder" = 'system' AND "client_id" = 0);
