-- Import this once via phpMyAdmin (cPanel -> phpMyAdmin -> your database ->
-- Import tab) after creating the database and user. See README.md.

CREATE TABLE IF NOT EXISTS rooms (
  code VARCHAR(4) NOT NULL PRIMARY KEY,
  host_id VARCHAR(40) NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'lobby',
  state JSON NOT NULL,
  created_at BIGINT NOT NULL,
  updated_at BIGINT NOT NULL,
  INDEX idx_updated_at (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
