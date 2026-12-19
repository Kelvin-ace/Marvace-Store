CREATE TABLE IF NOT EXISTS login_attempts (
 bucket_hash CHAR(64) PRIMARY KEY,
 failed_count INT UNSIGNED NOT NULL DEFAULT 0,
 blocked_until DATETIME NULL,
 last_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX (last_attempt_at)
);
