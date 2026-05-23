ALTER TABLE documents ADD COLUMN publish_at TEXT DEFAULT NULL;
-- NULL means published immediately (backward-compatible default)
