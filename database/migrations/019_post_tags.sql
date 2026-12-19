CREATE TABLE IF NOT EXISTS content_tags (
 content_id BIGINT UNSIGNED NOT NULL, tag_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (content_id,tag_id), FOREIGN KEY (content_id) REFERENCES content(id),
 FOREIGN KEY (tag_id) REFERENCES categories(id)
);
