DROP TABLE IF EXISTS "#__rate_limits";

CREATE TABLE IF NOT EXISTS "#__rate_limits" (
  "id" character(64) NOT NULL,
  "state" text NOT NULL,
  "expires" bigint NOT NULL,
  PRIMARY KEY ("id")
);

CREATE INDEX "#__rate_limits_idx_expires" ON "#__rate_limits" ("expires");
