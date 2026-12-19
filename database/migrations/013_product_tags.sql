CREATE TABLE IF NOT EXISTS product_tags (
 product_id BIGINT UNSIGNED NOT NULL,
 tag_id BIGINT UNSIGNED NOT NULL,
 PRIMARY KEY (product_id,tag_id),
 FOREIGN KEY (product_id) REFERENCES products(id),
 FOREIGN KEY (tag_id) REFERENCES categories(id)
);
