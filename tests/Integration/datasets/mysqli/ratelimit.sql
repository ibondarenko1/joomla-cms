DROP TABLE IF EXISTS `#__rate_limit`;
CREATE TABLE IF NOT EXISTS `#__rate_limit` (
  bucket_id CHAR(64) NOT NULL PRIMARY KEY,
  stamps TEXT NOT NULL,
  expires_at BIGINT NOT NULL,
  KEY idx_rate_limit_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
