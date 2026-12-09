ALTER TABLE categories ADD COLUMN updated_at DATETIME;

UPDATE categories
SET updated_at = CURRENT_TIMESTAMP
WHERE updated_at IS NULL;
