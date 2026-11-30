-- Сессии в базе данных (для бессерверного хостинга Vercel)
CREATE TABLE IF NOT EXISTS tu_sessions (
  id VARCHAR(128) PRIMARY KEY,
  data MEDIUMTEXT NOT NULL,
  updated_at INT UNSIGNED NOT NULL,
  KEY idx_sess_upd (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
