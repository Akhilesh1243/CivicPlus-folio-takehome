ALTER TABLE documents ADD COLUMN slug TEXT DEFAULT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_documents_slug ON documents (slug) WHERE slug IS NOT NULL;
-- Short, memorable, URL-safe identifier (e.g. "welcome-packet-3kf")
-- Complements the integer primary key; does not replace it
-- UNIQUE enforced via index (SQLite does not allow UNIQUE in ADD COLUMN)
