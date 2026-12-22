DROP TABLE IF EXISTS "#__rate_limit";
CREATE TABLE IF NOT EXISTS "#__rate_limit" (
  bucket_id CHAR(64) NOT NULL PRIMARY KEY,
  stamps TEXT NOT NULL,
  expires_at BIGINT NOT NULL
);
CREATE INDEX IF NOT EXISTS "#__rate_limit_expiry" ON "#__rate_limit" (expires_at);
