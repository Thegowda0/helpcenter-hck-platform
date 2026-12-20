CREATE TABLE IF NOT EXISTS live_record_tombstones (
  record_type TEXT NOT NULL,
  record_id TEXT NOT NULL,
  revision INTEGER NOT NULL,
  deleted_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')),
  PRIMARY KEY (record_type, record_id)
);
CREATE INDEX IF NOT EXISTS idx_live_record_tombstones_revision
  ON live_record_tombstones(record_type, revision);
