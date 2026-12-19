CREATE TABLE IF NOT EXISTS legacy_comments (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 wp_comment_id BIGINT UNSIGNED NOT NULL UNIQUE,
 wp_post_id BIGINT UNSIGNED NOT NULL,
 comment_type VARCHAR(40) NOT NULL,
 original_status VARCHAR(30) NOT NULL,
 author_name VARCHAR(190) NOT NULL DEFAULT '',
 author_email VARCHAR(254) NOT NULL DEFAULT '',
 body LONGTEXT NOT NULL,
 created_at DATETIME NOT NULL,
 INDEX (comment_type,original_status,created_at)
);
