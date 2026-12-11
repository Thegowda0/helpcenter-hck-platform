CREATE TABLE IF NOT EXISTS live_records (
  record_type TEXT NOT NULL,
  record_id TEXT NOT NULL,
  parent_id TEXT NOT NULL DEFAULT '',
  sort_order INTEGER NOT NULL DEFAULT 0,
  revision INTEGER NOT NULL DEFAULT 0,
  updated_at TEXT NOT NULL DEFAULT '',
  deleted_at TEXT,
  payload_json TEXT NOT NULL,
  checksum_sha256 TEXT NOT NULL,
  synced_at TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')),
  PRIMARY KEY (record_type, record_id)
);
CREATE INDEX IF NOT EXISTS idx_live_records_parent_order
  ON live_records(record_type, parent_id, sort_order, record_id);
CREATE INDEX IF NOT EXISTS idx_live_records_updated
  ON live_records(record_type, updated_at);
CREATE INDEX IF NOT EXISTS idx_live_records_revision
  ON live_records(record_type, revision);
